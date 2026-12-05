"""Activities: one process per unit of work, and Sentry Issues for outcomes that need a person.

Rule (phase 0 decision record): activity inputs and results go to Temporal Cloud, so they hold
only references and safe facts (dates, counts, status keys). Never pass secrets, payloads or raw
command output through Temporal. Command output goes to the container log only.
"""

from __future__ import annotations

import asyncio
import json
import sys
import time
from dataclasses import dataclass, field
from datetime import datetime
from typing import Any
from zoneinfo import ZoneInfo

import sentry_sdk
from temporalio import activity
from temporalio.exceptions import ApplicationError

from .settings import Settings

HELSINKI = ZoneInfo("Europe/Helsinki")  # activities are not sandboxed

HEARTBEAT_SECONDS = 10


@dataclass
class CommandRequest:
    # "artisan": php artisan <args> in the Laravel directory.
    # "model": python -m <S_MODEL_MODULE> <args> (stub result when no module is configured).
    # "press-db": python -m press_db.cli <args> (journalist database, VOL-51).
    kind: str
    args: list[str]
    # True: on worker shutdown (deploy) kill the child at once; the new worker repeats the attempt.
    # False: a command with a durable claim or lock (the contract import and its deferred completion,
    # morning consumers, social posts, the price-cache producer lease) runs to its end during the
    # graceful drain, because a killed claim cannot be resumed and stays locked for inspection.
    interruptible: bool = True
    # The Helsinki date (YYYY-MM-DD) that the command must run on. The commands write the current
    # Helsinki date, and a Temporal timer does not bound how long a workflow waits for a worker, so
    # a morning activity that starts after its date has passed is refused before PHP starts.
    date: str | None = None
    # A scheduled store (a job step or an S forecast gate, never ImportReplay or the weekly refit):
    # the activity appends SKIP_SUPERSEDED, so a payload that a newer one of the same command and
    # options supersedes ends as {"status": "skipped"} (exit 0) instead of failing. A field, not an
    # arg from workflow code: during a deploy an old worker can run an activity that new workflow code
    # scheduled; it ignores the unknown field and runs the old command, which its PHP understands.
    skip_superseded: bool = False


@dataclass
class CommandResult:
    exit_code: int
    # The last stdout line when it is a JSON object, else None.
    result: dict[str, Any] | None
    duration_seconds: float


@dataclass
class IssueReport:
    workflow: str
    reason: str
    message: str
    facts: dict[str, Any] = field(default_factory=dict)
    level: str = "error"


def last_json_object(stdout: str) -> dict[str, Any] | None:
    for line in reversed(stdout.splitlines()):
        line = line.strip()
        if not line:
            continue
        try:
            value = json.loads(line)
        except ValueError:
            return None
        return value if isinstance(value, dict) else None
    return None


# StagedImport store option (laravel/app/Services/ImportPayload/AGENTS.md); see CommandRequest.
SKIP_SUPERSEDED = "--skip-superseded"


class Activities:
    def __init__(self, settings: Settings) -> None:
        self._settings = settings

    def _argv(self, request: CommandRequest) -> tuple[list[str], str | None]:
        if request.kind == "artisan":
            args = [*request.args, SKIP_SUPERSEDED] if request.skip_superseded else request.args
            return [self._settings.php_binary, "artisan", *args], self._settings.laravel_dir
        if request.kind == "model":
            assert self._settings.s_model_module is not None
            return [sys.executable, "-m", self._settings.s_model_module, *request.args], None
        if request.kind == "press-db":
            # The journalist database (../press-db): settings and database path come from the image
            # environment (PRESS_DB_SETTINGS, PRESS_DB_DATABASE).
            return [sys.executable, "-m", "press_db.cli", *request.args], None
        raise ApplicationError(f"Unknown command kind {request.kind}", non_retryable=True)

    @activity.defn(name="run_command")
    async def run_command(self, request: CommandRequest) -> CommandResult:
        if request.kind == "model" and self._settings.s_model_module is None:
            activity.logger.info("S model module not configured; stub result for %s", request.args[:1])
            return CommandResult(0, {"status": "stub", "command": request.args[0]}, 0.0)

        if request.date is not None and (today := datetime.now(HELSINKI).date().isoformat()) != request.date:
            raise ApplicationError(f"{request.args[0]} is for {request.date}, but the Helsinki date is {today}",
                                   "date_passed", type="DatePassed", non_retryable=True)
        argv, cwd = self._argv(request)
        started = time.monotonic()
        # Local hard deadline at the attempt's start-to-close timeout, independent of the server: a
        # worker that has lost its Temporal connection never receives the cancellation, and a store
        # must not keep writing past its PHP store-lock lease (65 min, above every 60-min store).
        limit = activity.info().start_to_close_timeout
        deadline = started + limit.total_seconds() if limit else None
        process = await asyncio.create_subprocess_exec(
            *argv, cwd=cwd, stdout=asyncio.subprocess.PIPE, stderr=asyncio.subprocess.PIPE
        )
        communicate = asyncio.ensure_future(process.communicate())
        shutdown = asyncio.ensure_future(activity.wait_for_worker_shutdown()) if request.interruptible else None
        try:
            while True:
                waiting = {communicate} if shutdown is None else {communicate, shutdown}
                timeout = HEARTBEAT_SECONDS if deadline is None else max(0.0, min(HEARTBEAT_SECONDS, deadline - time.monotonic()))
                done, _ = await asyncio.wait(waiting, timeout=timeout, return_when=asyncio.FIRST_COMPLETED)
                if communicate in done:
                    break
                if shutdown is not None and shutdown in done:
                    # Deploy: stop the child now; the attempt is retried on the new worker.
                    process.kill()
                    await process.wait()
                    raise ApplicationError(f"{' '.join(argv[1:3])} stopped by worker shutdown", type="WorkerShutdown")
                if deadline is not None and time.monotonic() >= deadline:
                    # Retryable like a server start-to-close timeout: a lost attempt, not CommandFailed.
                    process.kill()
                    await process.wait()
                    raise ApplicationError(f"{' '.join(argv[1:3])} passed its start-to-close timeout {limit}",
                                           "local_timeout", type="LocalTimeout")
                activity.heartbeat()
        except asyncio.CancelledError:
            # Activity timeout or the end of the graceful drain: stop the child so a retry cannot
            # overlap it.
            process.kill()
            await process.wait()
            raise
        finally:
            if shutdown is not None:
                shutdown.cancel()

        stdout_bytes, stderr_bytes = communicate.result()
        stdout = stdout_bytes.decode(errors="replace")
        stderr = stderr_bytes.decode(errors="replace")
        duration = round(time.monotonic() - started, 3)
        name = " ".join(argv[1:3])
        if stdout.strip():
            activity.logger.info("%s stdout:\n%s", name, stdout[-4000:])
        if stderr.strip():
            activity.logger.warning("%s stderr:\n%s", name, stderr[-4000:])

        result = last_json_object(stdout)
        exit_code = process.returncode or 0
        if exit_code != 0:
            # Only a closed error key from the JSON line reaches Temporal, never raw output.
            error_key = (result or {}).get("error", "no_json_error")
            raise ApplicationError(
                f"{name} exited {exit_code} ({error_key})",
                str(error_key),
                type="CommandFailed",
            )
        return CommandResult(exit_code, result, duration)

    @activity.defn(name="report_issue")
    async def report_issue(self, report: IssueReport) -> None:
        activity.logger.error("%s: %s %s", report.workflow, report.reason, report.facts)
        if not self._settings.sentry_dsn:
            return
        with sentry_sdk.new_scope() as scope:
            scope.fingerprint = ["temporal-workflow", report.workflow, report.reason]
            scope.set_tag("workflow", report.workflow)
            scope.set_tag("reason", report.reason)
            scope.set_context("workflow_facts", report.facts)
            sentry_sdk.capture_message(report.message, level=report.level)
        sentry_sdk.flush(timeout=5)
