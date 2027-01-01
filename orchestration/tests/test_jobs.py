from __future__ import annotations

import asyncio
import contextlib
import dataclasses
import os
import re
import sys
import uuid
from datetime import date, datetime, time, timedelta
from pathlib import Path
from zoneinfo import ZoneInfo

import pytest
import sentry_sdk
from temporalio import activity
from temporalio.client import Schedule, ScheduleOverlapPolicy, WorkflowFailureError
from temporalio.exceptions import ApplicationError
from temporalio.client import WorkflowHistory
from temporalio.testing import ActivityEnvironment
from temporalio.worker import Replayer, UnsandboxedWorkflowRunner, Worker

from voltikka_orchestration import jobs, s_forecast, sentry
from voltikka_orchestration.activities import Activities, CommandRequest, CommandResult, IssueReport
from voltikka_orchestration.jobs import (
    ArtisanJob,
    ArtisanJobInput,
    ContractImport,
    EexFutures,
    ImportReplay,
    ImportReplayInput,
    MorningChain,
    MorningInput,
    Step,
)
from voltikka_orchestration.schedules import GROUPS, parse_args, schedules, select
from voltikka_orchestration.settings import Settings
from voltikka_orchestration.staged import RETENTION_DAYS, STORE_SCHEDULE_TO_CLOSE, payload_expired
from voltikka_orchestration.worker import GRACEFUL_SHUTDOWN
from voltikka_orchestration.worker import WORKFLOWS as PRODUCTION_WORKFLOWS

QUEUE = "jobs-test-queue"
HELSINKI = ZoneInfo("Europe/Helsinki")
WORKFLOWS = [ArtisanJob, MorningChain, EexFutures, ContractImport, ImportReplay]
RETAIL = "retail-premiums:collect --scheduled"
FORECAST = "forecasting:run-fixed-contracts --scheduled"
# No date directory, so never expired: the session's time-skipping clock jumps by decades, and a store
# never starts on a payload that cleanup could delete during it (staged.payload_expired; own tests).
PAYLOAD_PATH = "/app/storage/app/import-payloads/test/run-1.ndjson.gz"
SHA256 = "ab" * 32
STORE_ARGS = f"--from-payload={PAYLOAD_PATH} --payload-sha256={SHA256}"


def fetch(command: str) -> str:
    return f"{command} --fetch-only"


def store(command: str) -> str:
    return f"{command} {STORE_ARGS}"


def fetched(path: str = PAYLOAD_PATH) -> dict:
    """The last stdout line of `--fetch-only` (StagedImport), with more facts than the reference."""
    return {"status": "fetched", "step": "fetch", "payload": {
        "path": path, "sha256": SHA256, "size": 1234, "fetched_at": "2026-11-19T08:20:01Z", "source": "test",
        "run_id": "run-1", "requests": 3, "failed_units": 0, "complete": True}}


class FakeArtisan:
    """Simulates the commands and the checkpoints that they write. Consumer behaviour per command:
    ("ready_after", n) completes the scheduled scope on tick n; ("never",) keeps waiting;
    ("fail",) stores a failed claim on the first tick; ("manual_ready",) starts as a manual-subset
    `ready` row that is not the scheduled scope; ("late",) completes only after noon. Like
    MorningConsumerExecution, a tick at or after 12:00 reserves the deadline alert of an incomplete
    consumer."""

    def __init__(self, *, failing=(), retail=("ready_after", 2), forecast=("ready_after", 1),
                 completion_ticks=2, consumer_seconds=0.0, import_state="pending_completion", readiness_failures=0,
                 fetch_result=None, lost_once=(), fail_first=None, errors=None):
        self.calls: list[tuple[str, str]] = []
        # (command line, full scheduled instant): intervals that cross midnight stay correct.
        self.instants: list[tuple[str, datetime]] = []
        # Command line -> number of its first runs that fail (CommandFailed).
        self.fail_first = dict(fail_first or {})
        # (command line, its attempt number) -> closed error key of a failure (CommandFailed), or None.
        self.errors = errors or (lambda name, attempt: None)
        self.requests: list[CommandRequest] = []
        self.schedule_to_close: dict[str, timedelta | None] = {}
        # The `--fetch-only` result line (default: a valid reference); a fetch writes `running` (S11).
        self.fetch_result = fetch_result or fetched()
        # Commands whose first attempt is lost (a retryable activity failure, not a command failure).
        self.lost_once = set(lost_once)
        self.attempts: dict[str, int] = {}
        self.reports: list[IssueReport] = []
        self.failing = set(failing)
        self.checkpoints: dict[str, str | None] = {
            "eex_futures": None, "contract_import": None, "morning_retail": None, "morning_forecast": None,
        }
        self.complete = {"morning_retail": False, "morning_forecast": False}
        self.alerted = {"morning_retail": False, "morning_forecast": False}
        self.behaviour = {RETAIL: ("morning_retail", retail), FORECAST: ("morning_forecast", forecast)}
        self.ticks = {RETAIL: 0, FORECAST: 0}
        self.completion_ticks = completion_ticks
        self.import_state = import_state
        self.readiness_failures = readiness_failures
        self.consumer_seconds = consumer_seconds
        self.active_consumers = 0
        self.max_active_consumers = 0
        for key, rule in self.behaviour.values():
            if rule[0] == "manual_ready":
                self.checkpoints[key] = "ready"

    @activity.defn(name="run_command")
    async def run_command(self, request: CommandRequest) -> CommandResult:
        name = " ".join(request.args)
        if request.args[0] == "orchestration:readiness":
            if self.readiness_failures:
                self.readiness_failures -= 1
                raise ApplicationError("orchestration:readiness exited 1 (database)", "database", type="CommandFailed")
            return CommandResult(0, {"date": "x", "checkpoints": dict(self.checkpoints),
                                     "scheduled_complete": dict(self.complete),
                                     "deadline_alerted": dict(self.alerted)}, 0.1)
        at = activity.info().current_attempt_scheduled_time.astimezone(HELSINKI).strftime("%H:%M")
        self.calls.append((name, at))
        self.instants.append((name, activity.info().current_attempt_scheduled_time))
        self.requests.append(request)
        self.schedule_to_close[name] = activity.info().schedule_to_close_timeout
        self.attempts[name] = self.attempts.get(name, 0) + 1
        if key := self.errors(name, self.attempts[name]):
            raise ApplicationError(f"{name} exited 1 ({key})", key, type="CommandFailed")
        if self.fail_first.get(name):
            self.fail_first[name] -= 1
            raise ApplicationError(f"{name} exited 1 (boom)", "boom", type="CommandFailed")
        if name in self.failing:
            # Retryable by itself: only the workflow retry policy may stop the retry.
            raise ApplicationError(f"{name} exited 1 (boom)", "boom", type="CommandFailed")
        if name in self.lost_once:
            self.lost_once.discard(name)
            raise ApplicationError(f"{name} attempt lost", type="WorkerShutdown")
        command = request.args[0]
        if "--fetch-only" in request.args:
            if command in ("futures:fetch-eex", "contracts:fetch"):
                self.checkpoints["eex_futures" if command == "futures:fetch-eex" else "contract_import"] = "running"
            return CommandResult(0, self.fetch_result, 0.1)
        if command == "futures:fetch-eex":
            self.checkpoints["eex_futures"] = "ready"
        elif command == "contracts:fetch" and not any(arg.startswith("--postcodes") for arg in request.args):
            # A scoped import (--postcodes) never writes the global import checkpoint.
            self.checkpoints["contract_import"] = self.import_state
        elif command == "contracts:complete-import":
            self.completion_ticks -= 1
            if self.completion_ticks <= 0:
                self.checkpoints["contract_import"] = "ready"
        elif name in self.behaviour:
            await self._consumer(name, at)
        if any(arg.startswith("--from-payload=") for arg in request.args):
            return CommandResult(0, {"status": "stored", "step": "store", "counts": {"rows": 7}}, 0.1)
        return CommandResult(0, None, 0.1)

    async def _consumer(self, name: str, at: str) -> None:
        key, rule = self.behaviour[name]
        self.ticks[name] += 1
        if at >= "12:00" and not self.complete[key]:
            self.alerted[key] = True
            if rule[0] == "late":  # a writer that was admitted before noon finishes late
                self.checkpoints[key], self.complete[key] = "ready", True
            return
        self.active_consumers += 1
        self.max_active_consumers = max(self.max_active_consumers, self.active_consumers)
        try:
            if self.consumer_seconds:
                await asyncio.sleep(self.consumer_seconds)
            if rule[0] == "ready_after" and self.ticks[name] >= rule[1]:
                self.checkpoints[key], self.complete[key] = "ready", True
            elif rule[0] == "manual_ready":
                self.checkpoints[key], self.complete[key] = "ready", True  # the full scheduled run
            elif rule[0] == "fail" and self.checkpoints[key] is None:
                self.checkpoints[key] = "failed"
        finally:
            self.active_consumers -= 1

    @activity.defn(name="report_issue")
    async def report_issue(self, report: IssueReport) -> None:
        self.reports.append(report)

    def names(self) -> list[str]:
        return [name for name, _ in self.calls]

    def times(self, name: str) -> list[str]:
        return [at for call, at in self.calls if call == name]


async def execute(env, fake: FakeArtisan, workflow_run, params, **worker_options):
    async with Worker(
        env.client, task_queue=QUEUE, workflows=WORKFLOWS,
        activities=[fake.run_command, fake.report_issue],
        workflow_failure_exception_types=[Exception], **worker_options,
    ):
        return await env.client.execute_workflow(
            workflow_run, params, id=f"jobs-test-{uuid.uuid4()}", task_queue=QUEUE
        )


async def tomorrow(env) -> str:
    now = await env.get_current_time()
    return (now.astimezone(HELSINKI).date() + timedelta(days=1)).isoformat()


# ArtisanJob


async def test_artisan_job_runs_steps_in_order(env):
    fake = FakeArtisan()
    params = ArtisanJobInput("backup-nightly", [Step(["backup:run", "--only-db"]), Step(["backup:clean"], always=True)])

    result = await execute(env, fake, ArtisanJob.run, params)

    assert fake.names() == ["backup:run --only-db", "backup:clean"]
    assert [o.status for o in result.outcomes] == ["succeeded", "succeeded"]
    assert fake.reports == []


async def test_failed_step_is_not_retried_skips_later_steps_but_runs_always_steps(env):
    fake = FakeArtisan(failing={"backup:run --only-db"})
    params = ArtisanJobInput("backup-nightly", [
        Step(["backup:run", "--only-db"]),
        Step(["backup:verify"]),
        Step(["backup:monitor"], always=True),
    ])

    with pytest.raises(WorkflowFailureError) as failure:
        await execute(env, fake, ArtisanJob.run, params)

    assert failure.value.cause.type == "ReportedFailure"
    assert fake.attempts["backup:run --only-db"] == 1
    assert fake.names() == ["backup:run --only-db", "backup:monitor"]
    assert [(r.workflow, r.reason, r.facts["error"]) for r in fake.reports] == [("backup-nightly", "command_failed", "boom")]


async def test_a_self_reported_command_failure_gets_no_second_issue(env):
    fake = FakeArtisan(failing={"spot:fetch"})
    params = ArtisanJobInput("spot-hourly", [
        Step(["spot:fetch"], self_reports=True),
        Step(["social:publish-daily-spot"], always=True, max_attempts=1),
    ])

    with pytest.raises(WorkflowFailureError):
        await execute(env, fake, ArtisanJob.run, params)

    assert fake.names() == ["spot:fetch", "social:publish-daily-spot"]
    assert fake.reports == []


async def test_a_lost_self_reporting_attempt_is_reported_by_the_workflow(env):
    """A timeout or exhausted lost attempt never reached the command's own reporter."""

    class Lost(FakeArtisan):
        @activity.defn(name="run_command")
        async def run_command(self, request: CommandRequest) -> CommandResult:
            raise ApplicationError("heartbeat timeout", type="ActivityTimeout", non_retryable=True)

    fake = Lost()
    with pytest.raises(WorkflowFailureError):
        await execute(env, fake, ArtisanJob.run, ArtisanJobInput("eex", [Step(["futures:fetch-eex"], self_reports=True)]))

    assert [(r.reason, r.facts["command"]) for r in fake.reports] == [("command_failed", "futures:fetch-eex")]


# MorningChain


async def test_consumers_start_together_when_both_producers_have_ended(env):
    fake = FakeArtisan()

    result = await execute(env, fake, MorningChain.run, MorningInput(await tomorrow(env)))

    assert (result.eex, result.contracts) == ("succeeded", "succeeded")
    assert result.consumers == {"morning_retail": "complete", "morning_forecast": "complete"}
    assert fake.names()[:2] == [fetch("futures:fetch-eex"), store("futures:fetch-eex")]  # starts with the workflow (Schedule 04:00)
    assert fake.times(fetch("contracts:fetch --skip-logos")) == ["06:00"]
    assert fake.times(store("contracts:fetch --skip-logos")) == ["06:00"]
    assert fake.times("contracts:complete-import") == ["06:01", "06:02"]
    names = fake.names()
    assert names.index("forecasting:evaluate-fixed-contracts") > names.index("contracts:complete-import")
    # Event chaining: no 07:15/07:30 start, both lanes at the same instant.
    assert fake.times(RETAIL) == ["06:02", "06:07"]
    assert fake.times(FORECAST) == ["06:02"]
    assert fake.reports == []


async def test_a_slow_consumer_does_not_delay_the_other(env):
    fake = FakeArtisan(retail=("ready_after", 1), consumer_seconds=0.5)

    await execute(env, fake, MorningChain.run, MorningInput(await tomorrow(env)))

    assert fake.max_active_consumers == 2


async def test_a_manual_subset_ready_row_is_not_the_scheduled_scope(env):
    fake = FakeArtisan(retail=("manual_ready",))

    result = await execute(env, fake, MorningChain.run, MorningInput(await tomorrow(env)))

    assert fake.times(RETAIL) == ["06:02"]
    assert result.consumers["morning_retail"] == "complete"


async def test_a_failed_claim_gets_only_the_noon_tick_and_the_morning_fails_with_one_issue(env):
    fake = FakeArtisan(forecast=("fail",))

    with pytest.raises(WorkflowFailureError) as failure:
        await execute(env, fake, MorningChain.run, MorningInput(await tomorrow(env)))

    assert failure.value.cause.type == "ReportedFailure"
    forecast = fake.times(FORECAST)
    assert forecast[0] == "06:02" and forecast[1:] and set(forecast[1:]) == {"12:00"}
    assert fake.times(RETAIL) == ["06:02", "06:07"]
    assert [(r.workflow, r.reason) for r in fake.reports] == [("MorningChain", "morning_incomplete")]
    assert fake.reports[0].facts["consumers"] == {"morning_retail": "complete", "morning_forecast": "failed"}


async def test_failed_eex_leaves_consumers_waiting_until_one_noon_tick(env):
    fake = FakeArtisan(failing={fetch("futures:fetch-eex")}, retail=("never",), forecast=("never",))

    with pytest.raises(WorkflowFailureError):
        await execute(env, fake, MorningChain.run, MorningInput(await tomorrow(env)))

    assert fake.attempts[fetch("futures:fetch-eex")] == 1
    assert store("futures:fetch-eex") not in fake.names()
    retail = fake.times(RETAIL)
    assert retail[0] == "06:02" and retail[-1] == "12:00"
    assert all(at <= "12:00" for at in retail)
    # futures:fetch-eex reports its own failure; the workflow adds only the morning outcome.
    assert [r.reason for r in fake.reports] == ["morning_incomplete"]
    assert fake.reports[0].facts["eex"] == "failed"


async def test_the_noon_tick_does_not_wait_for_a_producer_that_still_runs(env, monkeypatch):
    # Deadline before the 06:00 import start: the contract child is still waiting at the deadline.
    monkeypatch.setattr(jobs, "CONSUMER_DEADLINE", time(5, 0))
    fake = FakeArtisan(retail=("never",), forecast=("never",))

    with pytest.raises(WorkflowFailureError):
        await execute(env, fake, MorningChain.run, MorningInput(await tomorrow(env)),
                      workflow_runner=UnsandboxedWorkflowRunner())

    assert set(fake.times(RETAIL)) == {"05:00"}
    assert set(fake.times(FORECAST)) == {"05:00"}
    assert fake.names().index(RETAIL) < fake.names().index(fetch("contracts:fetch --skip-logos"))


async def test_a_scheduled_run_that_finishes_after_noon_is_a_late_morning(env):
    fake = FakeArtisan(forecast=("late",), retail=("ready_after", 1))

    with pytest.raises(WorkflowFailureError):
        await execute(env, fake, MorningChain.run, MorningInput(await tomorrow(env)))

    assert fake.complete["morning_forecast"] and fake.alerted["morning_forecast"]
    assert [r.reason for r in fake.reports] == ["morning_incomplete"]
    assert fake.reports[0].facts["consumers"] == {"morning_retail": "complete",
                                                  "morning_forecast": "complete_after_deadline"}


async def test_a_short_readiness_outage_does_not_end_the_morning(env):
    """Readiness only reads, so a failed read repeats; a few failed reads in a row (a database
    break) must not end the chain."""
    fake = FakeArtisan(readiness_failures=8)

    result = await execute(env, fake, MorningChain.run, MorningInput(await tomorrow(env)))

    assert (result.eex, result.contracts) == ("succeeded", "succeeded")
    assert result.consumers == {"morning_retail": "complete", "morning_forecast": "complete"}
    assert fake.readiness_failures == 0 and fake.reports == []


async def test_a_morning_for_a_past_date_is_refused_before_any_command(env):
    now = await env.get_current_time()
    yesterday = (now.astimezone(HELSINKI).date() - timedelta(days=1)).isoformat()
    fake = FakeArtisan()

    with pytest.raises(WorkflowFailureError) as failure:
        await execute(env, fake, MorningChain.run, MorningInput(yesterday))

    assert "the date has passed" in str(failure.value.cause)
    assert fake.calls == [] and fake.reports == []


async def test_a_scheduled_morning_keeps_the_date_it_started_on_after_a_worker_outage(env):
    """The run is recorded as started now, but its first workflow task runs on the next date (a
    start delay stands in for a worker outage: the test server does not skip time while a task waits)."""
    fake = FakeArtisan()
    async with Worker(env.client, task_queue=QUEUE, workflows=WORKFLOWS,
                      activities=[fake.run_command, fake.report_issue],
                      workflow_failure_exception_types=[Exception]):
        handle = await env.client.start_workflow(MorningChain.run, MorningInput(), id=f"jobs-test-{uuid.uuid4()}",
                                                 task_queue=QUEUE, start_delay=timedelta(days=1))
        with pytest.raises(WorkflowFailureError) as failure:
            await handle.result()

    assert "the date has passed" in str(failure.value.cause)
    assert fake.calls == []


@pytest.mark.parametrize("state, reports", [("incomplete", []), (None, ["import_not_ready"])])
async def test_an_import_that_exits_0_without_a_ready_checkpoint_fails(env, state, reports):
    """A partial acquisition exits 0 with `incomplete` (contracts:fetch sent its own Issue)."""
    fake = FakeArtisan(import_state=state)

    with pytest.raises(WorkflowFailureError) as failure:
        await execute(env, fake, ContractImport.run, MorningInput(await tomorrow(env)))

    assert failure.value.cause.type == "ReportedFailure"
    assert f"import_{state or 'missing'}" in str(failure.value.cause)
    assert "contracts:complete-import" not in fake.names()
    assert fake.names()[-1] == "forecasting:evaluate-fixed-contracts"
    assert [r.reason for r in fake.reports] == reports


# Staged imports (fetch, then store from the payload file; tasks/staged-api-imports/)


async def test_a_staged_step_runs_fetch_then_store_and_passes_only_the_reference(env):
    fake = FakeArtisan()
    params = ArtisanJobInput("fingrid-fetch", [Step(["fingrid:fetch", "--days=3"], 60, staged=True)])

    result = await execute(env, fake, ArtisanJob.run, params)

    fetch_request, store_request = fake.requests
    assert fetch_request.args == ["fingrid:fetch", "--days=3", "--fetch-only"]
    # Only path and SHA-256 reach the store; the same data args, so the store matches the header.
    assert store_request.args == ["fingrid:fetch", "--days=3", f"--from-payload={PAYLOAD_PATH}",
                                  f"--payload-sha256={SHA256}"]
    # A scheduled store skips a superseded payload (the activity appends the option).
    assert (fetch_request.skip_superseded, store_request.skip_superseded) == (False, True)
    assert (fetch_request.interruptible, store_request.interruptible) == (True, False)
    # One outcome per step: the store's result line.
    assert [(o.command, o.status, o.result) for o in result.outcomes] == [
        ("fingrid:fetch", "succeeded", {"status": "stored", "step": "store", "counts": {"rows": 7}})]
    assert fake.reports == []


async def test_a_scheduled_store_of_a_superseded_payload_is_skipped_without_an_issue(env):
    """A collector and an S gate fetched the same data in the same minute (2026-11-26, 2026-11-28): the
    older payload's store prints `skipped` (exit 0) because the job sets CommandRequest.skip_superseded."""
    class Superseded(FakeArtisan):
        @activity.defn(name="run_command")
        async def run_command(self, request: CommandRequest) -> CommandResult:
            if request.skip_superseded:
                self.requests.append(request)
                return CommandResult(0, {"status": "skipped", "step": "store", "reason": "superseded"}, 0.1)
            return await super().run_command(request)

    fake = Superseded()
    params = ArtisanJobInput("weather-fetch-ecmwf-00z", [Step(["weather:fetch", "--only=ecmwf_00z"], staged=True)])

    result = await execute(env, fake, ArtisanJob.run, params)

    assert [(o.status, o.result["status"]) for o in result.outcomes] == [("succeeded", "skipped")]
    assert fake.reports == []


async def test_a_failed_fetch_skips_the_store_with_one_issue(env):
    fake = FakeArtisan(failing={fetch("jao:fetch")})

    with pytest.raises(WorkflowFailureError):
        await execute(env, fake, ArtisanJob.run, ArtisanJobInput("jao-fetch", [Step(["jao:fetch"], staged=True)]))

    assert fake.names() == [fetch("jao:fetch")]
    assert [(r.reason, r.facts) for r in fake.reports] == [
        ("command_failed", {"command": "jao:fetch", "error": "boom", "step": "fetch"})]


async def test_a_failed_store_never_starts_a_new_fetch(env):
    fake = FakeArtisan(failing={store("syke:fetch")})

    with pytest.raises(WorkflowFailureError):
        await execute(env, fake, ArtisanJob.run, ArtisanJobInput("syke-fetch", [Step(["syke:fetch"], staged=True)]))

    assert fake.names() == [fetch("syke:fetch"), store("syke:fetch")]
    # The Issue names the store and the payload to replay.
    assert [r.facts for r in fake.reports] == [{"command": "syke:fetch", "error": "boom", "step": "store",
                                                "payload_path": PAYLOAD_PATH, "payload_sha256": SHA256}]


async def test_a_lost_store_attempt_repeats_the_store_not_the_fetch(env):
    fake = FakeArtisan(lost_once={store("spot:fetch")})

    result = await execute(env, fake, ArtisanJob.run,
                           ArtisanJobInput("spot-hourly", [Step(["spot:fetch"], self_reports=True, staged=True)]))

    assert fake.names() == [fetch("spot:fetch"), store("spot:fetch"), store("spot:fetch")]
    assert result.outcomes[0].status == "succeeded"


async def test_a_self_reporting_staged_command_reports_its_own_fetch_and_store_failures(env):
    for failing in (fetch("spot:fetch"), store("spot:fetch")):
        fake = FakeArtisan(failing={failing})
        with pytest.raises(WorkflowFailureError):
            await execute(env, fake, ArtisanJob.run,
                          ArtisanJobInput("spot-hourly", [Step(["spot:fetch"], self_reports=True, staged=True)]))
        assert fake.names()[-1] == failing and fake.reports == []


@pytest.mark.parametrize("line", [None, {"status": "stored"}, {"status": "fetched", "payload": {"path": PAYLOAD_PATH}},
                                  {"status": "fetched", "payload": {"path": "", "sha256": SHA256}}])
async def test_a_fetch_without_a_payload_reference_fails_the_step_with_one_issue(env, line):
    class NoReference(FakeArtisan):
        @activity.defn(name="run_command")
        async def run_command(self, request: CommandRequest) -> CommandResult:
            result = await super().run_command(request)
            return CommandResult(0, line, 0.1) if "--fetch-only" in request.args else result

    fake = NoReference()
    with pytest.raises(WorkflowFailureError):
        # A self-reporting command printed no reference, so it reported nothing: the workflow does.
        await execute(env, fake, ArtisanJob.run,
                      ArtisanJobInput("spot-hourly", [Step(["spot:fetch"], self_reports=True, staged=True)]))

    assert fake.names() == [fetch("spot:fetch")]
    assert [(r.reason, r.facts["error"], r.facts["step"]) for r in fake.reports] == [
        ("command_failed", "fetch_result_invalid", "fetch")]


async def test_a_skipped_fetch_has_nothing_to_store(env):
    fake = FakeArtisan(fetch_result={"status": "skipped", "step": "fetch", "reason": "not_configured"})

    result = await execute(env, fake, ArtisanJob.run, ArtisanJobInput(
        "gas-storage-fetch", [Step(["gas-storage:fetch", "--if-configured"], staged=True)]))

    assert fake.names() == [fetch("gas-storage:fetch --if-configured")]
    assert result.outcomes[0].status == "succeeded" and fake.reports == []


# Collector fetch retries (tasks/s-forecast-gates/ requirements 10-12)


def minutes_after_start(fake: FakeArtisan, name: str) -> list[int]:
    times = [at for line, at in fake.instants if line == name]
    return [round((at - times[0]).total_seconds() / 60) for at in times]


async def test_a_failed_collector_fetch_is_retried_and_recovers_without_an_issue(env):
    fake = FakeArtisan(fail_first={fetch("jao:fetch"): 2})
    step = Step(["jao:fetch"], staged=True, fetch_retry_minutes=120)

    result = await execute(env, fake, ArtisanJob.run, ArtisanJobInput("jao-fetch", [step]))

    assert minutes_after_start(fake, fetch("jao:fetch")) == [0, 10, 20]
    assert fake.names()[-1] == store("jao:fetch") and fake.attempts[store("jao:fetch")] == 1
    assert result.outcomes[0].status == "succeeded" and fake.reports == []
    # A retry ends by the retry deadline: the last one, 20 minutes after the start, has 100 minutes left.
    left = fake.schedule_to_close[fetch("jao:fetch")]
    assert timedelta(minutes=99) < left <= timedelta(minutes=100)


async def test_a_retry_that_wakes_after_its_deadline_reports_the_last_failure(env, monkeypatch):
    """PR #36 review: a retry timer that fires after the retry deadline (worker restart, backlog)
    starts no attempt with a negative budget; the step reports its last failure once. Unsandboxed
    worker, so the patched timer (it wakes 2 hours late) is used."""
    fake = FakeArtisan(errors=lambda name, n: f"down_{n}" if name == fetch("jao:fetch") else None)
    step = Step(["jao:fetch"], staged=True, fetch_retry_minutes=120)
    original = jobs.sleep_until

    async def late(instant):
        await original(instant + timedelta(hours=2))

    monkeypatch.setattr(jobs, "sleep_until", late)
    with pytest.raises(WorkflowFailureError):
        await execute(env, fake, ArtisanJob.run, ArtisanJobInput("jao-fetch", [step]),
                      workflow_runner=UnsandboxedWorkflowRunner())

    assert fake.names() == [fetch("jao:fetch")]  # no attempt after the late wake
    assert [(r.reason, r.facts) for r in fake.reports] == [
        ("command_failed", {"command": "jao:fetch", "error": "down_1", "step": "fetch"})]


async def test_an_exhausted_collector_fetch_retry_sends_one_issue_with_the_last_error(env):
    """TST-002: the error changes on every attempt; the one Issue names the last one, and no store runs."""
    fake = FakeArtisan(errors=lambda name, n: f"down_{n}" if name == fetch("jao:fetch") else None)
    step = Step(["jao:fetch"], staged=True, fetch_retry_minutes=120)

    with pytest.raises(WorkflowFailureError):
        await execute(env, fake, ArtisanJob.run, ArtisanJobInput("jao-fetch", [step]))

    assert minutes_after_start(fake, fetch("jao:fetch")) == list(range(0, 120, 10))
    assert store("jao:fetch") not in fake.names()
    assert [(r.reason, r.facts) for r in fake.reports] == [
        ("command_failed", {"command": "jao:fetch", "error": "down_12", "step": "fetch"})]


async def test_a_partial_acquisition_repeats_fetch_and_store_and_recovers_without_an_issue(env):
    """PLT-001: the fetch exits 0 with failed units; its store keeps the good rows and fails
    `fetch_incomplete` (step `fetch`). That is an acquisition failure: fetch and store run again."""
    fake = FakeArtisan(errors=lambda name, n: "fetch_incomplete" if name == store("fingrid:fetch") and n == 1 else None)
    step = Step(["fingrid:fetch"], 60, staged=True, fetch_retry_minutes=120)

    result = await execute(env, fake, ArtisanJob.run, ArtisanJobInput("fingrid-fetch", [step]))

    assert fake.names() == [fetch("fingrid:fetch"), store("fingrid:fetch"), fetch("fingrid:fetch"),
                            store("fingrid:fetch")]
    assert minutes_after_start(fake, fetch("fingrid:fetch")) == [0, 10]
    assert result.outcomes[0].status == "succeeded" and fake.reports == []


async def test_a_partial_acquisition_that_never_completes_sends_one_issue_naming_the_fetch(env):
    fake = FakeArtisan(errors=lambda name, n: "fetch_incomplete" if name == store("fingrid:fetch") else None)
    step = Step(["fingrid:fetch"], 60, staged=True, fetch_retry_minutes=120)

    with pytest.raises(WorkflowFailureError):
        await execute(env, fake, ArtisanJob.run, ArtisanJobInput("fingrid-fetch", [step]))

    assert fake.attempts[store("fingrid:fetch")] == 12
    assert [(r.reason, r.facts) for r in fake.reports] == [("command_failed", {
        "command": "fingrid:fetch", "error": "fetch_incomplete", "step": "fetch",
        "payload_path": PAYLOAD_PATH, "payload_sha256": SHA256})]


async def test_a_failed_store_is_not_retried_by_the_collector_fetch_retry(env):
    fake = FakeArtisan(failing={store("syke:fetch")})

    with pytest.raises(WorkflowFailureError):
        await execute(env, fake, ArtisanJob.run, ArtisanJobInput(
            "syke-fetch", [Step(["syke:fetch"], staged=True, fetch_retry_minutes=120)]))

    assert fake.names() == [fetch("syke:fetch"), store("syke:fetch")]
    assert len(fake.reports) == 1


SPOT = "spot:fetch --no-failure-issue"


def spot_hourly() -> ArtisanJobInput:
    return ArtisanJobInput("spot-hourly", [Step(["spot:fetch"], 55, self_reports=True, staged=True,
                                                fetch_retry_minutes=45)])


async def test_a_self_reporting_step_with_a_retry_window_recovers_without_an_issue(env):
    """spot-hourly: its command runs with --no-failure-issue (a failed run sends no Issue), and the
    fetch repeats every 10 minutes."""
    fake = FakeArtisan(fail_first={fetch(SPOT): 2})

    result = await execute(env, fake, ArtisanJob.run, spot_hourly())

    assert fake.names() == [fetch(SPOT), fetch(SPOT), fetch(SPOT), store(SPOT)]
    assert minutes_after_start(fake, fetch(SPOT)) == [0, 10, 20]
    assert result.outcomes[0].status == "succeeded" and fake.reports == []
    # The retried fetch ends by minute 45, before the next hourly start.
    assert timedelta(minutes=24) < fake.schedule_to_close[fetch(SPOT)] <= timedelta(minutes=25)


async def test_an_exhausted_self_reporting_retry_sends_one_workflow_issue(env):
    fake = FakeArtisan(errors=lambda name, n: "fetch_failed" if name == fetch(SPOT) else None)

    with pytest.raises(WorkflowFailureError):
        await execute(env, fake, ArtisanJob.run, spot_hourly())

    # The last retry can start before minute 45.
    assert minutes_after_start(fake, fetch(SPOT)) == [0, 10, 20, 30, 40]
    assert [(r.reason, r.facts) for r in fake.reports] == [
        ("command_failed", {"command": "spot:fetch", "error": "fetch_failed", "step": "fetch"})]


async def test_a_failed_store_of_a_retried_self_reporting_step_sends_one_workflow_issue(env):
    """The store also runs with --no-failure-issue, so the workflow reports it (no retry: S13)."""
    fake = FakeArtisan(failing={store(SPOT)})

    with pytest.raises(WorkflowFailureError):
        await execute(env, fake, ArtisanJob.run, spot_hourly())

    assert fake.names() == [fetch(SPOT), store(SPOT)]
    assert [(r.reason, r.facts["step"]) for r in fake.reports] == [("command_failed", "store")]


# Retry window per collector job, in minutes after its start (manager decision 2026-11-20 after PLT-003):
# 120 for a job that starts at most every 6 hours, none for the hourly ones (their next run is the retry)
# and for the 09:40/13:40 Previous Runs job (4 hours apart).
EXPECTED_FETCH_RETRY_MINUTES = {
    "fingrid-fetch": 120, "gas-storage-fetch": 120, "weather-fetch": 120, "weather-fetch-ec46": 120,
    "weather-fetch-seas5": 120, "entsoe-fetch": 120, "fmi-fetch": 120, "fmi-fetch-forecast": 120,
    "weather-fetch-solar-ghi": 120, "weather-fetch-ecmwf-00z": 0, "weather-fetch-ecmwf-prev-day1": 0,
    "fingrid-forecast-vintages": 0, "syke-fetch": 120, "eex-europe-fetch": 120, "jao-fetch": 120,
    "nve-fetch-reservoirs": 120,
}


@pytest.mark.parametrize("recover", [True, False])
async def test_neighbour_schedule_reports_only_exhausted_partial_fetches(env, recover):
    params = schedules(Settings.from_env())["spot-fetch-neighbours"].action.args[0]
    command = "spot:fetch-neighbours"
    fake = FakeArtisan(errors=lambda name, n: "fetch_incomplete"
                       if name == store(command) and (not recover or n == 1) else None)
    if recover:
        result = await execute(env, fake, ArtisanJob.run, params)
        assert result.outcomes[0].status == "succeeded" and not fake.reports
    else:
        with pytest.raises(WorkflowFailureError):
            await execute(env, fake, ArtisanJob.run, params)
        assert [r.facts["error"] for r in fake.reports] == ["fetch_incomplete"]
    assert minutes_after_start(fake, fetch(command)) == ([0, 10] if recover else [0, 10, 20])


def test_only_staged_collector_steps_and_hourly_spot_imports_retry_a_failed_fetch():
    wanted = schedules(Settings.from_env())
    for name, schedule in wanted.items():
        if schedule.action.workflow != "ArtisanJob":
            continue
        for step in schedule.action.args[0].steps:
            if name in GROUPS["collectors"]:
                # requirement 11: a self-reporting collector step would get no retry; keep none.
                assert step.staged and not step.self_reports, name
                assert step.fetch_retry_minutes == EXPECTED_FETCH_RETRY_MINUTES[name], name
            elif name == "spot-fetch-neighbours":
                assert step.staged and not step.self_reports and step.fetch_retry_minutes == 25
            elif name == "spot-hourly" and step.args == ["spot:fetch"]:
                # FI day-ahead prices: retried within the hour (schedules.SPOT_FETCH_RETRY_MINUTES).
                assert step.self_reports and step.fetch_retry_minutes == 45, name
            else:
                assert step.fetch_retry_minutes == 0, name
    assert set(EXPECTED_FETCH_RETRY_MINUTES) == GROUPS["collectors"]
    for step in (jobs.EEX_STEP, jobs.CONTRACTS_STEP, jobs.COMPLETION_STEP, jobs.EVALUATION_STEP):
        assert step.fetch_retry_minutes == 0


async def test_a_collector_fetch_retry_replays_deterministically(env):
    fake = FakeArtisan(fail_first={fetch("jao:fetch"): 1})
    async with Worker(env.client, task_queue=QUEUE, workflows=WORKFLOWS,
                      activities=[fake.run_command, fake.report_issue],
                      workflow_failure_exception_types=[Exception]):
        handle = await env.client.start_workflow(
            ArtisanJob.run, ArtisanJobInput("jao-fetch", [Step(["jao:fetch"], staged=True, fetch_retry_minutes=120)]),
            id=f"jobs-test-{uuid.uuid4()}", task_queue=QUEUE)
        await handle.result()
    await Replayer(workflows=PRODUCTION_WORKFLOWS).replay_workflow(await handle.fetch_history())
    assert fake.names() == [fetch("jao:fetch"), fetch("jao:fetch"), store("jao:fetch")]


async def test_the_contract_import_runs_fetch_store_then_the_completion_loop(env):
    fake = FakeArtisan()

    await execute(env, fake, ContractImport.run, MorningInput(await tomorrow(env)))

    assert fake.names() == [fetch("contracts:fetch --skip-logos"), store("contracts:fetch --skip-logos"),
                            "contracts:complete-import", "contracts:complete-import",
                            "forecasting:evaluate-fixed-contracts"]
    fetch_request, store_request = fake.requests[:2]
    # The fetch holds the import's checkpoint and lock like the one-process import: both finish in the drain.
    assert (fetch_request.interruptible, store_request.interruptible) == (False, False)
    assert fetch_request.date == store_request.date


# ImportReplay (by hand, after a fix): the store activity only


async def helsinki_today(env) -> str:
    return (await env.get_current_time()).astimezone(HELSINKI).date().isoformat()


def payload_of(day: str, source: str = "azure-consumer-api") -> str:
    return f"/app/storage/app/import-payloads/{source}/{day}/run-1.ndjson.gz"


async def test_a_replay_runs_only_the_store(env):
    fake = FakeArtisan()

    outcome = await execute(env, fake, ImportReplay.run,
                            ImportReplayInput("fingrid:fetch", ["--days=3"], PAYLOAD_PATH, SHA256))

    assert fake.names() == [f"fingrid:fetch --days=3 {STORE_ARGS}"]
    # A replay keeps the superseded refusal: an older file must not roll newer data back silently.
    assert fake.requests[0].skip_superseded is False
    assert fake.requests[0].interruptible is False and fake.requests[0].date is None
    assert outcome.status == "succeeded" and fake.reports == []


async def test_a_contract_replay_runs_the_completion_loop(env):
    fake = FakeArtisan()
    today = await helsinki_today(env)
    path = payload_of(today)

    outcome = await execute(env, fake, ImportReplay.run,
                            ImportReplayInput("contracts:fetch", ["--skip-logos"], path, SHA256))

    assert fake.names() == [f"contracts:fetch --skip-logos --from-payload={path} --payload-sha256={SHA256}",
                            "contracts:complete-import", "contracts:complete-import"]
    assert fake.requests[0].date == today
    assert outcome.status == "succeeded" and fake.checkpoints["contract_import"] == "ready"


async def test_a_scoped_contract_replay_ends_after_its_store(env):
    """A scoped payload never creates the full-import checkpoint, so the completion loop would end a
    successful replay with a false `import_not_ready` Issue."""
    fake = FakeArtisan()
    today = await helsinki_today(env)
    path = payload_of(today)

    outcome = await execute(env, fake, ImportReplay.run,
                            ImportReplayInput("contracts:fetch", ["--postcodes=00100,33100"], path, SHA256))

    assert fake.names() == [f"contracts:fetch --postcodes=00100,33100 --from-payload={path} --payload-sha256={SHA256}"]
    assert outcome.status == "succeeded" and fake.reports == []
    assert fake.checkpoints["contract_import"] is None


def test_only_a_contract_import_without_postcodes_is_full_scope():
    assert jobs.full_contract_scope(["--skip-logos"]) is True
    assert jobs.full_contract_scope([]) is True
    assert jobs.full_contract_scope(["--postcodes=00100"]) is False
    assert jobs.full_contract_scope(["--postcodes", "00100"]) is False
    assert jobs.full_contract_scope(["--postcodes="]) is False  # '' is not null in FetchContracts
    # A bare --postcodes before another option, or last, parses as null: full scope.
    assert jobs.full_contract_scope(["--postcodes", "--skip-logos"]) is True
    assert jobs.full_contract_scope(["--skip-logos", "--postcodes"]) is True
    # The last occurrence wins: a final bare --postcodes replaces an earlier value with null.
    assert jobs.full_contract_scope(["--postcodes=00100", "--postcodes"]) is True
    assert jobs.full_contract_scope(["--postcodes", "--postcodes=00100"]) is False


async def test_a_failed_replay_store_fails_the_workflow_without_a_fetch(env):
    path = PAYLOAD_PATH
    fake = FakeArtisan(failing={f"jao:fetch --from-payload={path} --payload-sha256={SHA256}"})

    with pytest.raises(WorkflowFailureError) as failure:
        await execute(env, fake, ImportReplay.run, ImportReplayInput("jao:fetch", [], path, SHA256))

    assert failure.value.cause.type == "ReportedFailure"
    assert len(fake.calls) == 1
    # The one Issue names the store and the payload, as for a scheduled staged step.
    assert [(r.reason, r.facts) for r in fake.reports] == [("command_failed", {
        "command": "jao:fetch", "error": "boom", "step": "store", "payload_path": path, "payload_sha256": SHA256})]


# Retention (spec S6): cleanup never deletes a payload that an open run still stores. No reference
# registry: every store ends within STORE_SCHEDULE_TO_CLOSE of being scheduled, and no store is
# scheduled on a payload whose date directory could pass retention before then.

CLEANUP = Path(__file__).resolve().parents[2] / "laravel" / "app" / "Services" / "ImportPayload" / "ImportPayloadCleanup.php"


def test_retention_days_equal_the_php_cleanup():
    assert re.search(r"const RETENTION_DAYS = (\d+);", CLEANUP.read_text()).group(1) == str(RETENTION_DAYS)
    assert STORE_SCHEDULE_TO_CLOSE == timedelta(days=STORE_SCHEDULE_TO_CLOSE.days) >= timedelta(days=1)
    assert STORE_SCHEDULE_TO_CLOSE.days < RETENTION_DAYS // 2


def test_a_payload_expires_when_cleanup_could_delete_it_before_a_store_scheduled_today_ends():
    today = date(2026, 11, 19)

    def path(day: date) -> str:
        return f"/app/storage/app/import-payloads/fingrid/{day.isoformat()}/run-1.ndjson.gz"

    # A store scheduled today ends by tomorrow; tomorrow's cleanup deletes date directories before
    # tomorrow - RETENTION_DAYS (ImportPayloadCleanup keeps `basename >= now - 14 days`).
    oldest_kept_tomorrow = today + STORE_SCHEDULE_TO_CLOSE - timedelta(days=RETENTION_DAYS)
    assert not payload_expired(path(oldest_kept_tomorrow), today)
    assert payload_expired(path(oldest_kept_tomorrow - timedelta(days=1)), today)
    assert not payload_expired(path(today), today)
    assert not payload_expired("/manual/copy.ndjson.gz", today)  # outside the date directories of cleanup


async def test_every_store_activity_ends_well_within_payload_retention(env):
    fake = FakeArtisan()
    await execute(env, fake, ArtisanJob.run, ArtisanJobInput("syke-fetch", [Step(["syke:fetch"], staged=True)]))
    await execute(env, fake, ContractImport.run, MorningInput(await tomorrow(env)))
    await execute(env, fake, ImportReplay.run, ImportReplayInput("jao:fetch", [], PAYLOAD_PATH, SHA256))

    stores = {name: timeout for name, timeout in fake.schedule_to_close.items() if "--from-payload=" in name}
    assert len(stores) == 3
    assert all(timeout is not None and timeout <= STORE_SCHEDULE_TO_CLOSE for timeout in stores.values()), stores
    assert STORE_SCHEDULE_TO_CLOSE < timedelta(days=RETENTION_DAYS)


async def test_a_store_never_starts_on_an_expired_payload(env):
    expired = "/app/storage/app/import-payloads/syke/2000-01-01/run-1.ndjson.gz"
    fake = FakeArtisan(fetch_result=fetched(expired))

    with pytest.raises(WorkflowFailureError):
        await execute(env, fake, ArtisanJob.run, ArtisanJobInput("syke-fetch", [Step(["syke:fetch"], staged=True)]))

    assert fake.names() == [fetch("syke:fetch")]
    assert [(r.reason, r.facts) for r in fake.reports] == [("command_failed", {
        "command": "syke:fetch", "error": "payload_expired", "step": "store", "payload_path": expired,
        "payload_sha256": SHA256})]


async def test_a_replay_of_an_expired_payload_is_refused_before_php(env):
    expired = "/app/storage/app/import-payloads/jao/2000-01-01/run-1.ndjson.gz"
    fake = FakeArtisan()

    with pytest.raises(WorkflowFailureError) as failure:
        await execute(env, fake, ImportReplay.run, ImportReplayInput("jao:fetch", [], expired, SHA256))

    assert failure.value.cause.type == "ReportedFailure"
    assert fake.calls == []
    assert [(r.workflow, r.facts["error"], r.facts["step"]) for r in fake.reports] == [
        ("ImportReplay", "payload_expired", "store")]


@pytest.mark.parametrize("command", ["contracts:fetch", "futures:fetch-eex", "futures:fetch-eex-europe"])
@pytest.mark.parametrize("case", ["path_yesterday", "explicit_yesterday", "path_and_date_differ", "no_date"])
async def test_a_date_bound_replay_of_another_date_is_refused_before_php(env, command, case):
    today = await helsinki_today(env)
    yesterday = (datetime.fromisoformat(today) - timedelta(days=1)).date().isoformat()
    path, day = {
        "path_yesterday": (payload_of(yesterday), None),
        "explicit_yesterday": ("/manual/copy.ndjson.gz", yesterday),
        "path_and_date_differ": (payload_of(yesterday), today),
        "no_date": ("/manual/copy.ndjson.gz", None),
    }[case]
    fake = FakeArtisan()

    with pytest.raises(WorkflowFailureError) as failure:
        await execute(env, fake, ImportReplay.run, ImportReplayInput(command, [], path, SHA256, day))

    assert failure.value.cause.type == "ReportedFailure"
    assert fake.calls == []
    assert [(r.workflow, r.reason) for r in fake.reports] == [("ImportReplay", "wrong_date")]


async def test_a_date_bound_replay_of_today_passes_the_date_to_the_store(env):
    today = await helsinki_today(env)
    fake = FakeArtisan()

    await execute(env, fake, ImportReplay.run,
                  ImportReplayInput("futures:fetch-eex-europe", [], "/manual/copy.ndjson.gz", SHA256, today))

    assert [request.date for request in fake.requests] == [today]


# Patching: workflows that started before staged imports replay their one-process commands.
# The histories in tests/histories/ were recorded from the code before this change (FakeArtisan /
# FakeCommands of these tests): ArtisanJob spot-hourly, EexFutures, ContractImport, SDailyForecast
# and SWeeklyRefit. Recorded before the S forecast gates (tasks/s-forecast-gates/):
# s_daily_forecast_staged (the clock-timed staged path; replays through the gates patch) and
# artisan_job_failed_collector_fetch (a failed collector fetch from a Schedule input without
# `fetch_retry_minutes`, so the new code takes no retry path and needs no patch). Recorded on the
# gates path before the gate grid (origin/main d9a12fae; replay through GATE_GRID_PATCH):
# s_daily_forecast_gates (the 08:55 Schedule start) and s_daily_forecast_gates_0916 (a manual start
# at 09:16, after the old 09:15 weather gate start). Only the 09:16 one fails without the patch: the
# replay does not compare timer durations, and only there the old code sets no weather start timer.

# s_weekly_refit_partial: cbfd30bc, staged Fingrid store returned fetch_incomplete before refit retries.
HISTORIES = Path(__file__).parent / "histories"
# No workflow_failure_exception_types here: with [Exception], a nondeterminism error fails the
# replayed workflow instead of raising, and replay_workflow() never returns.


@pytest.mark.parametrize("name", sorted(path.stem for path in HISTORIES.glob("*.json")))
async def test_a_workflow_from_before_staged_imports_replays_on_the_new_code(name):
    history = WorkflowHistory.from_json(name, (HISTORIES / f"{name}.json").read_text())
    replayer = Replayer(workflows=PRODUCTION_WORKFLOWS)
    await replayer.replay_workflow(history)


async def test_a_new_staged_contract_import_replays_deterministically(env):
    fake = FakeArtisan()
    async with Worker(env.client, task_queue=QUEUE, workflows=WORKFLOWS,
                      activities=[fake.run_command, fake.report_issue],
                      workflow_failure_exception_types=[Exception]):
        handle = await env.client.start_workflow(ContractImport.run, MorningInput(await tomorrow(env)),
                                                 id=f"jobs-test-{uuid.uuid4()}", task_queue=QUEUE)
        await handle.result()
    replayer = Replayer(workflows=PRODUCTION_WORKFLOWS)
    await replayer.replay_workflow(await handle.fetch_history())
    assert fake.names()[:2] == [fetch("contracts:fetch --skip-logos"), store("contracts:fetch --skip-logos")]


# Schedules (independent of the JOBS table: the approved plan and the old Helsinki times)

EXPECTED_SCHEDULES = {
    # name: (group, [step argv], [(hours, minute, weekday, day)])
    "fingrid-fetch": ("collectors", [["fingrid:fetch"]], [([10], 20, None, None)]),
    "gas-storage-fetch": ("collectors", [["gas-storage:fetch", "--if-configured"]], [([10], 35, None, None)]),
    "weather-fetch": ("collectors", [["weather:fetch"]], [([10], 40, None, None)]),
    "weather-fetch-ec46": ("collectors", [["weather:fetch", "--only=ecmwf_ec46"]], [([10], 50, 1, None)]),
    "weather-fetch-seas5": ("collectors", [["weather:fetch", "--only=ecmwf_seas5"]], [([11], 0, None, 8)]),
    "entsoe-fetch": ("collectors", [["entsoe:fetch"]], [([10], 50, None, None)]),
    "fmi-fetch": ("collectors", [["fmi:fetch"]], [([11], 5, None, None)]),
    "fmi-fetch-forecast": ("collectors", [["fmi:fetch", "--only=forecast"]], [([23], 5, None, None)]),
    "weather-fetch-solar-ghi": ("collectors", [["weather:fetch", "--only=solar_ghi"]], [([11, 23], 5, None, None)]),
    "weather-fetch-ecmwf-00z": ("collectors", [["weather:fetch", "--only=ecmwf_00z"]], [([9, 10, 11, 12, 13, 14], 15, None, None)]),
    "weather-fetch-ecmwf-prev-day1": ("collectors", [["weather:fetch", "--only=ecmwf_prev_day1"]], [([9, 13], 40, None, None)]),
    "fingrid-forecast-vintages": ("collectors", [["fingrid:fetch-forecast-vintages"]], [(list(range(24)), 45, None, None)]),
    "syke-fetch": ("collectors", [["syke:fetch"]], [([11], 10, None, None)]),
    "eex-europe-fetch": ("collectors", [["futures:fetch-eex-europe"]], [([12], 30, None, None)]),
    "jao-fetch": ("collectors", [["jao:fetch"]], [([12], 40, None, None)]),
    "nve-fetch-reservoirs": ("collectors", [["nve:fetch-reservoirs"]], [([15], 30, 3, None)]),
    "feedback-purge-text": ("maintenance", [["feedback:purge-text"]], [([2], 15, None, None)]),
    "import-payloads-cleanup": ("maintenance", [["import-payloads:cleanup", "--apply"]], [([3], 20, None, None)]),
    "backup-nightly": ("maintenance", [["backup:run", "--only-db"], ["backup:clean"], ["backup:monitor"]], [([3], 0, None, None)]),
    "price-cache-maintenance": ("maintenance", [["contracts:warm-cache", "--pending"], ["contracts:cleanup-price-cache"]], "every-5-minutes"),
    "retail-premiums-calibrate": ("maintenance", [["retail-premiums:calibrate"]], [([8], 0, None, 2)]),
    "spot-hourly": ("spot", [["spot:fetch"]], [(list(range(24)), 0, None, None)]),
    "spot-check-freshness": ("spot", [["spot:check-freshness"]], [(list(range(24)), 10, None, None)]),
    "spot-fetch-neighbours": ("spot", [["spot:fetch-neighbours"]], [(list(range(24)), 25, None, None)]),
    "spot-fetch-forecast": ("spot", [["spot:fetch-forecast"]], [([0, 6, 12, 18], 0, None, None)]),
    "press-db-news": ("press-db", [["discover"], ["enrich"]], [([9], 30, None, None)]),
    "press-db-weekly": ("press-db", [["match"], ["freshness"], ["contacts"],
                                     ["outreach", "plan", "--pitches"]], [([13], 0, 1, None)]),
    "outreach-mail": ("press-db", [["outreach", "mail"]], [([9, 13, 17], 0, None, None)]),
    "outreach-reviews": ("press-db", [["outreach", "plan", "--reviews"]], [([8], 30, None, list(range(1, 11)))]),
    "outreach-tally": ("press-db", [["outreach", "tally"]], [([10], 0, None, list(range(1, 11)))]),
}


def expand(ranges) -> list[int]:
    return [value for r in ranges for value in range(r.start, max(r.end, r.start) + 1, r.step or 1)]


def test_schedules_match_the_approved_plan_and_old_helsinki_times():
    wanted = schedules(Settings.from_env())
    assert set(wanted) == set(EXPECTED_SCHEDULES) | {"morning-chain", "s-forecast-daily", "s-refit-weekly"}
    registered = {workflow.__temporal_workflow_definition.name for workflow in PRODUCTION_WORKFLOWS}
    for name, schedule in wanted.items():
        assert isinstance(schedule, Schedule)
        assert schedule.policy.overlap == ScheduleOverlapPolicy.SKIP, name
        assert schedule.spec.time_zone_name == "Europe/Helsinki", name
        assert schedule.action.workflow in registered, name
    for name, (group, argv, calendars) in EXPECTED_SCHEDULES.items():
        schedule = wanted[name]
        assert name in GROUPS[group], name
        assert schedule.action.workflow == "ArtisanJob"
        assert [step.args for step in schedule.action.args[0].steps] == argv, name
        if calendars == "every-5-minutes":
            spec = schedule.spec.calendars[0]
            assert expand(spec.hour) == list(range(24)) and expand(spec.minute) == list(range(0, 60, 5))
            continue
        actual = [(expand(c.hour), expand(c.minute), expand(c.day_of_week), expand(c.day_of_month)) for c in schedule.spec.calendars]
        expected = [(hours, [minute], [weekday] if weekday is not None else list(range(7)),
                     day if isinstance(day, list) else [day] if day is not None else list(range(1, 32)))
                    for hours, minute, weekday, day in calendars]
        assert actual == expected, name
    morning = wanted["morning-chain"]
    assert morning.action.workflow == "MorningChain" and "morning-chain" in GROUPS["morning"]
    assert (expand(morning.spec.calendars[0].hour), expand(morning.spec.calendars[0].minute)) == ([4], [0])


def test_apply_needs_an_explicit_group_and_selects_only_that_group():
    with pytest.raises(SystemExit):
        parse_args(["--apply"])
    assert parse_args([]).apply is False  # the read-only plan of every schedule stays available
    with pytest.raises(SystemExit):  # console.php skips whole groups only
        parse_args(["--apply", "--only", "spot-hourly"])
    with pytest.raises(SystemExit):
        parse_args(["--apply", "--group", "spot", "--only", "spot-hourly"])
    assert parse_args(["--only", "spot-hourly"]).only == ["spot-hourly"]  # the read-only plan of one
    args = parse_args(["--apply", "--group", "collectors"])
    wanted = schedules(Settings.from_env())
    assert set(select(wanted, args.only, args.group)) == GROUPS["collectors"]
    assert set(select(wanted, None, None)) == set(wanted)


# The external API imports of tasks/staged-api-imports/spec.md (scope table).
STAGED_COMMANDS = {
    "contracts:fetch", "futures:fetch-eex", "futures:fetch-eex-europe", "spot:fetch", "spot:fetch-neighbours",
    "spot:fetch-forecast", "entsoe:fetch", "fingrid:fetch", "fingrid:fetch-forecast-vintages", "fmi:fetch",
    "syke:fetch", "weather:fetch", "gas-storage:fetch", "jao:fetch", "nve:fetch-reservoirs",
}


def all_steps() -> list[Step]:
    wanted = schedules(Settings.from_env())
    steps = [step for schedule in wanted.values() if schedule.action.workflow == "ArtisanJob"
             for step in schedule.action.args[0].steps]
    return steps + [jobs.EEX_STEP, jobs.CONTRACTS_STEP, jobs.COMPLETION_STEP, jobs.EVALUATION_STEP]


def test_exactly_the_external_api_imports_are_staged():
    steps = all_steps()
    assert {step.args[0] for step in steps if step.staged} == STAGED_COMMANDS
    assert all(step.staged for step in steps if step.args[0] in STAGED_COMMANDS)
    # ImportReplay's self-reporting set is the same as the steps'.
    assert jobs.SELF_REPORTING_COMMANDS == {step.args[0] for step in steps if step.staged and step.self_reports}


def test_claim_based_steps_finish_during_a_deploy_drain():
    wanted = schedules(Settings.from_env())
    steps = {tuple(step.args): step for schedule in wanted.values() if schedule.action.workflow == "ArtisanJob"
             for step in schedule.action.args[0].steps}
    for argv in (("contracts:warm-cache", "--pending"),):
        assert steps[argv].interruptible is False, argv
    assert jobs.COMPLETION_STEP.interruptible is False and jobs.COMPLETION_STEP.self_reports is True
    assert jobs.CONTRACTS_STEP.interruptible is False  # holds the import execution lock
    assert steps[("spot:fetch",)].interruptible is True
    # Every claim-based step ends within the drain, or the end of the drain still kills it.
    protected = [step for step in steps.values() if not step.interruptible] + [jobs.COMPLETION_STEP, jobs.CONTRACTS_STEP]
    limits = [timedelta(minutes=step.timeout_minutes) for step in protected] + [timedelta(minutes=jobs.CONSUMER_TIMEOUT_MINUTES)]
    # Every store is claim-based (not interruptible); the EEX fetch (6 h) stays interruptible.
    stores = [jobs.store_step(step, {"path": "p", "sha256": "s"}) for step in all_steps() if step.staged]
    assert all(not store.interruptible for store in stores)
    limits += [timedelta(minutes=store.timeout_minutes) for store in stores]
    assert jobs.EEX_STEP.interruptible is True
    assert max(limits) < GRACEFUL_SHUTDOWN


# Real activity boundary (a local fake `artisan` script; no Laravel, no network)

ARTISAN = """
import json, os, sys, time
args = sys.argv[1:]
with open("calls.log", "a") as log:
    log.write(" ".join(args) + "\\n")
if args[0] == "fail":
    sys.exit(1)
if args[0] == "sleep-once" and not os.path.exists("slept"):
    open("slept", "w").close()
    with open("pid", "w") as f:
        f.write(str(os.getpid()))
    time.sleep(30)
if args[0] == "short":
    with open("pid", "w") as f:
        f.write(str(os.getpid()))
    time.sleep(1.5)
print(json.dumps({"ok": True}))
"""


def real_settings(laravel_dir: Path, dsn: str | None = None) -> Settings:
    return Settings(temporal_address="x", namespace="x", api_key=None, laravel_dir=str(laravel_dir),
                    php_binary=sys.executable, s_model_module=None, sentry_dsn=dsn, environment="test")


def real_worker(env, activities: Activities, **options) -> Worker:
    # No workflow cache: no sticky queue, so the workflow task after a worker shutdown reaches the
    # replacement worker (the test server, unlike Temporal Cloud, does not time out a sticky queue).
    return Worker(env.client, task_queue=QUEUE, workflows=WORKFLOWS,
                  activities=[activities.run_command, activities.report_issue],
                  workflow_failure_exception_types=[Exception], max_cached_workflows=0, **options)


def activity_env(start_to_close: timedelta | None = None) -> ActivityEnvironment:
    """ActivityEnvironment's default info has a 1-second start-to-close, which is also run_command's
    local deadline; None means no deadline."""
    environment = ActivityEnvironment()
    environment.info = dataclasses.replace(environment.info, start_to_close_timeout=start_to_close)
    return environment


def calls(path: Path) -> list[str]:
    return (path / "calls.log").read_text().splitlines()


async def wait_for(path: Path) -> int:
    for _ in range(100):
        if path.exists() and path.read_text():
            return int(path.read_text())
        await asyncio.sleep(0.05)
    raise AssertionError(f"{path} not written")


def alive(pid: int) -> bool:
    try:
        os.kill(pid, 0)
    except OSError:
        return False
    return True


async def test_a_real_nonzero_exit_is_command_failed_and_runs_once(env, tmp_path, monkeypatch):
    monkeypatch.chdir(tmp_path)
    (tmp_path / "artisan").write_text(ARTISAN)
    activities = Activities(real_settings(tmp_path))
    async with real_worker(env, activities):
        with pytest.raises(WorkflowFailureError):
            await env.client.execute_workflow(ArtisanJob.run, ArtisanJobInput("t", [Step(["fail"])]),
                                              id=f"real-{uuid.uuid4()}", task_queue=QUEUE)
    assert calls(tmp_path) == ["fail"]


async def test_a_morning_activity_that_starts_after_its_date_is_refused_before_php(tmp_path, monkeypatch):
    """A worker outage across midnight: the timer fires on the next date, and the commands would
    write that date."""
    monkeypatch.chdir(tmp_path)
    (tmp_path / "artisan").write_text(ARTISAN)
    activities = Activities(real_settings(tmp_path))
    today = datetime.now(HELSINKI).date()

    with pytest.raises(ApplicationError) as refused:
        await activity_env().run(activities.run_command,
                                 CommandRequest("artisan", ["short"], date=(today - timedelta(days=1)).isoformat()))

    assert refused.value.type == "DatePassed" and refused.value.non_retryable
    assert not (tmp_path / "calls.log").exists()
    result = await activity_env().run(activities.run_command,
                                      CommandRequest("artisan", ["short"], date=today.isoformat()))
    assert result.result == {"ok": True}


async def test_a_command_past_its_start_to_close_is_killed_without_the_server(tmp_path, monkeypatch):
    """A worker that lost its Temporal connection receives no cancellation: the local deadline still
    stops a store before its PHP store-lock lease (65 min) can expire under it."""
    monkeypatch.chdir(tmp_path)
    (tmp_path / "artisan").write_text(ARTISAN)
    activities = Activities(real_settings(tmp_path))
    environment = activity_env(timedelta(seconds=1))  # nothing ever cancels the activity here

    with pytest.raises(ApplicationError) as stopped:
        # The child sleeps 30 s; without a local deadline this run would end only then.
        await asyncio.wait_for(environment.run(activities.run_command,
                                               CommandRequest("artisan", ["sleep-once"], interruptible=False)), 10)

    assert stopped.value.type == "LocalTimeout" and not stopped.value.non_retryable
    assert not alive(await wait_for(tmp_path / "pid"))
    # Retried like a server start-to-close timeout (a lost attempt), never as a failed command.
    for options in (jobs.step_options(Step(["x"])), s_forecast.FETCH_OPTIONS):
        assert "LocalTimeout" not in options["retry_policy"].non_retryable_error_types


async def test_a_command_without_a_start_to_close_has_no_local_deadline(tmp_path, monkeypatch):
    monkeypatch.chdir(tmp_path)
    (tmp_path / "artisan").write_text(ARTISAN)
    result = await activity_env(None).run(Activities(real_settings(tmp_path)).run_command,
                                          CommandRequest("artisan", ["short"]))
    assert result.result == {"ok": True}


async def test_a_deploy_kills_an_interruptible_command_and_the_new_worker_repeats_it(env, tmp_path, monkeypatch):
    monkeypatch.chdir(tmp_path)
    (tmp_path / "artisan").write_text(ARTISAN)
    activities = Activities(real_settings(tmp_path))
    worker = real_worker(env, activities, graceful_shutdown_timeout=timedelta(seconds=20))
    run = asyncio.ensure_future(worker.run())
    handle = await env.client.start_workflow(ArtisanJob.run, ArtisanJobInput("t", [Step(["sleep-once"])]),
                                             id=f"real-{uuid.uuid4()}", task_queue=QUEUE)
    pid = await wait_for(tmp_path / "pid")
    await worker.shutdown()
    await run
    assert not alive(pid)

    async with real_worker(env, activities):
        result = await handle.result()
    assert result.outcomes[0].status == "succeeded"
    assert calls(tmp_path) == ["sleep-once", "sleep-once"]


async def test_a_deploy_lets_a_claim_based_command_finish(env, tmp_path, monkeypatch):
    monkeypatch.chdir(tmp_path)
    (tmp_path / "artisan").write_text(ARTISAN)
    activities = Activities(real_settings(tmp_path))
    worker = real_worker(env, activities, graceful_shutdown_timeout=timedelta(seconds=20))
    run = asyncio.ensure_future(worker.run())
    handle = await env.client.start_workflow(ArtisanJob.run, ArtisanJobInput("t", [Step(["short"], interruptible=False)]),
                                             id=f"real-{uuid.uuid4()}", task_queue=QUEUE)
    await wait_for(tmp_path / "pid")
    await worker.shutdown()
    await run

    async with real_worker(env, activities):
        result = await handle.result()
    assert result.outcomes[0].status == "succeeded"
    assert calls(tmp_path) == ["short"]


# Sentry: exactly one event per failure through the production reporting path


class Collect(sentry_sdk.transport.Transport):
    def __init__(self, options=None):
        super().__init__(options)
        self.events: list[dict] = []

    def capture_envelope(self, envelope):
        self.events += [item.payload.json for item in envelope.items if item.type == "event"]


@pytest.fixture
def transport():
    # Production initialisation; only the network transport is replaced.
    collect = Collect()
    sentry.init("https://key@sentry.invalid/1", "test", transport=collect)
    yield collect
    sentry_sdk.init(dsn=None)


@pytest.mark.parametrize(("step", "events"), [
    (Step(["fail"]), [["temporal-workflow", "backup-nightly", "command_failed"]]),
    (Step(["fail"], self_reports=True), []),
    (Step(["short"]), []),
])
async def test_one_sentry_event_per_failed_job(env, tmp_path, monkeypatch, transport, step, events):
    monkeypatch.chdir(tmp_path)
    (tmp_path / "artisan").write_text(ARTISAN)
    activities = Activities(real_settings(tmp_path, dsn="https://key@sentry.invalid/1"))
    async with real_worker(env, activities, interceptors=[sentry.SentryInterceptor()]):
        try:
            await env.client.execute_workflow(ArtisanJob.run, ArtisanJobInput("backup-nightly", [step]),
                                              id=f"real-{uuid.uuid4()}", task_queue=QUEUE)
        except WorkflowFailureError as failure:
            assert failure.cause.type == "ReportedFailure"
    sentry_sdk.flush()
    assert [event["fingerprint"] for event in transport.events] == events


def utc_starts(name: str, first: date, days: int) -> list[str]:
    """The real UTC start times of a schedule on `days` Helsinki dates from `first`, from its own
    calendar and time zone (the server resolves wall-clock times in the same way)."""
    spec = schedules(Settings.from_env())[name].spec
    [calendar] = spec.calendars
    dates = [first + timedelta(days=n) for n in range(days)]
    return [datetime(d.year, d.month, d.day, hour, minute, tzinfo=ZoneInfo(spec.time_zone_name))
            .astimezone(ZoneInfo("UTC")).strftime("%Y-%m-%d %H:%M")
            for d in dates if d.isoweekday() % 7 in expand(calendar.day_of_week) and d.day in expand(calendar.day_of_month)
            for hour in expand(calendar.hour) for minute in expand(calendar.minute)]


def test_press_db_news_and_matching_keep_helsinki_time_over_a_clock_change():
    # Summer time starts on Sunday 28 March 2027 and ends on Sunday 31 October 2027.
    assert utc_starts("press-db-news", date(2027, 3, 26), 4) == [
        "2027-03-26 07:30", "2027-03-27 07:30", "2027-03-28 06:30", "2027-03-29 06:30"]
    assert utc_starts("press-db-news", date(2027, 10, 29), 4) == [
        "2027-10-29 06:30", "2027-10-30 06:30", "2027-10-31 07:30", "2027-11-01 07:30"]
    assert utc_starts("press-db-weekly", date(2027, 3, 22), 14) == ["2027-03-22 11:00", "2027-03-29 10:00"]
    assert utc_starts("press-db-weekly", date(2027, 10, 25), 14) == ["2027-10-25 10:00", "2027-11-01 11:00"]


@pytest.mark.parametrize("name, failing, ran", [
    # Daily news: articles saved earlier are still read after a failed discovery.
    ("press-db-news", "discover", ["discover", "enrich"]),
    # Weekly: no new pitches after incomplete matching, whatever else fails; other failures do not stop them.
    ("press-db-weekly", "match", ["match", "freshness", "contacts"]),
    ("press-db-weekly", "match freshness contacts", ["match", "freshness", "contacts"]),
    ("press-db-weekly", "freshness", ["match", "freshness", "contacts", "outreach plan --pitches"]),
    ("press-db-weekly", "contacts", ["match", "freshness", "contacts", "outreach plan --pitches"]),
    ("press-db-weekly", "freshness contacts", ["match", "freshness", "contacts", "outreach plan --pitches"]),
    ("press-db-weekly", "", ["match", "freshness", "contacts", "outreach plan --pitches"]),
])
async def test_press_db_jobs_after_a_failed_step(env, name, failing, ran):
    failing = failing.split()
    fake = FakeArtisan(failing=failing)
    params = schedules(Settings.from_env())[name].action.args[0]
    if failing:
        with pytest.raises(WorkflowFailureError):
            await execute(env, fake, ArtisanJob.run, params)
    else:
        await execute(env, fake, ArtisanJob.run, params)
    assert fake.names() == ran
    assert [r.facts["command"] for r in fake.reports] == failing


async def test_a_lost_attempt_of_match_that_recovers_does_not_stop_the_pitches(env):
    fake = FakeArtisan(lost_once={"match"})
    await execute(env, fake, ArtisanJob.run, schedules(Settings.from_env())["press-db-weekly"].action.args[0])
    assert fake.names() == ["match", "match", "freshness", "contacts", "outreach plan --pitches"]


@pytest.mark.parametrize("failing", ["", "discover", "contacts"])
async def test_a_weekly_job_that_started_before_the_match_step_keeps_its_steps(env, failing):
    """Its stored input has the five steps of the earlier release and no `requires` key."""
    commands = [["discover"], ["enrich"], ["freshness"], ["contacts"], ["outreach", "plan", "--pitches"]]
    steps = [{k: v for k, v in dataclasses.asdict(Step(args, always=n > 0, kind="press-db")).items() if k != "requires"}
             for n, args in enumerate(commands)]
    fake = FakeArtisan(failing=failing.split())
    async with Worker(env.client, task_queue=QUEUE, workflows=WORKFLOWS, activities=[fake.run_command, fake.report_issue],
                      workflow_failure_exception_types=[Exception]):
        handle = await env.client.start_workflow(
            "ArtisanJob", {"name": "press-db-weekly", "steps": steps}, id=f"jobs-test-{uuid.uuid4()}", task_queue=QUEUE)
        with contextlib.suppress(WorkflowFailureError):
            await handle.result()
        history = await handle.fetch_history()
    assert fake.names() == [" ".join(args) for args in commands]
    await Replayer(workflows=PRODUCTION_WORKFLOWS).replay_workflow(history)


def test_press_db_steps_run_the_press_db_cli():
    wanted = schedules(Settings.from_env())
    for name in ("press-db-news", "press-db-weekly"):
        assert {step.kind for step in wanted[name].action.args[0].steps} == {"press-db"}, name
    # Idempotent and resumable, without a durable claim: a deploy may interrupt and repeat each of these.
    # Not `outreach plan --pitches`: its `running` row in press-db blocks erasures until it has finished.
    steps = {step.args[0]: step for name in ("press-db-news", "press-db-weekly")
             for step in wanted[name].action.args[0].steps}
    assert all(steps[command].interruptible for command in ("discover", "enrich", "match", "freshness", "contacts"))
    request = CommandRequest("press-db", ["discover"])
    argv, cwd = Activities(Settings.from_env())._argv(request)
    assert argv[1:] == ["-m", "press_db.cli", "discover"] and cwd is None


def test_outreach_mail_syncs_and_sends_in_one_step():
    wanted = schedules(Settings.from_env())
    # One `outreach mail` step (VOL-58 review M10): sync and send run in one process on one worker,
    # and the command sends nothing after a failed sync (sync takes `approved` off a replied task).
    [step] = wanted["outreach-mail"].action.args[0].steps
    assert (step.args, step.interruptible, step.timeout_minutes) == (["outreach", "mail"], False, 30)
    assert {"outreach-mail", "outreach-reviews", "outreach-tally", "press-db-news", "press-db-weekly"} == GROUPS["press-db"]
    for name in ("outreach-mail", "outreach-reviews", "outreach-tally"):
        assert {step.kind for step in wanted[name].action.args[0].steps} == {"press-db"}, name
