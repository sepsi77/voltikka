"""scripts/temporal-pollers.py: the proof that the worker in this container polls Temporal now."""

from __future__ import annotations

import asyncio
import importlib.util
import os
import runpy
import sys
from datetime import datetime, timedelta, timezone
from pathlib import Path
from types import SimpleNamespace

import pytest
from google.protobuf.timestamp_pb2 import Timestamp
from temporalio import activity, workflow
from temporalio.api.taskqueue.v1 import PollerInfo
from temporalio.testing import WorkflowEnvironment
from temporalio.worker import Worker

SCRIPT = Path(__file__).parents[2] / "scripts" / "temporal-pollers.py"
NOW = datetime(2026, 12, 23, 11, 0, tzinfo=timezone.utc)


def poller(identity: str, seconds_ago: float) -> PollerInfo:
    seen = Timestamp()
    seen.FromDatetime(NOW - timedelta(seconds=seconds_ago))
    return PollerInfo(identity=identity, last_access_time=seen)


@pytest.mark.parametrize(("pollers", "age"), [
    ([], None),
    ([poller("1@other-host", 2)], None),
    ([poller("1@this-host-2", 2)], None),
    ([poller("this-host", 2)], None),
    ([poller("1@this-host", 290), poller("1@other-host", 2)], 290),
    ([poller("1@this-host", 290), poller("7@this-host", 12)], 12),
])
def test_only_the_newest_poll_of_this_host_counts(pollers, age):
    assert runpy.run_path(str(SCRIPT))["poll_age"](pollers, "this-host", NOW) == age


FRESH = [poller("1@this-host", 3)]


@pytest.mark.parametrize(("workflow_pollers", "activity_pollers", "result"), [
    ([poller("1@this-host", 120)], FRESH, "workflow=120s activity=3s"),
    (FRESH, [poller("1@this-host", 120)], "workflow=3s activity=120s"),
    ([poller("1@this-host", 121)], FRESH, "no recent workflow poller"),
    (FRESH, [poller("1@this-host", 121)], "no recent activity poller"),
    # Judged before rounding.
    (FRESH, [poller("1@this-host", 120.4)], "no recent activity poller"),
    # The clocks may differ by a few seconds; more means that the age is unknown.
    (FRESH, [poller("1@this-host", -4)], "workflow=3s activity=0s"),
    ([poller("1@this-host", -6)], FRESH, "no recent workflow poller"),
    (FRESH, [poller("1@this-host", -3600), poller("2@this-host", 3)], "no recent activity poller"),
    (FRESH, [poller("1@this-host", 290), poller("1@other-host", 2)], "no recent activity poller"),
])
def test_the_script_passes_only_with_a_recent_poll_on_both_queues(
    workflow_pollers, activity_pollers, result, monkeypatch, capsys
):
    spec = importlib.util.spec_from_file_location("temporal_pollers", SCRIPT)
    script = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(script)
    pollers = {script.KINDS["workflow"]: workflow_pollers, script.KINDS["activity"]: activity_pollers}

    async def describe(request):
        return SimpleNamespace(pollers=pollers[request.task_queue_type])

    async def connect(*args, **kwargs):
        return SimpleNamespace(namespace="default", workflow_service=SimpleNamespace(describe_task_queue=describe))

    monkeypatch.setattr(script, "Client", SimpleNamespace(connect=connect))
    monkeypatch.setattr(script, "datetime", SimpleNamespace(now=lambda zone: NOW))
    monkeypatch.setattr(script.socket, "gethostname", lambda: "this-host")
    monkeypatch.setenv("TEMPORAL_ADDRESS", "unused")
    monkeypatch.setenv("TEMPORAL_NAMESPACE", "default")

    if result.startswith("workflow="):
        script.main()
        assert capsys.readouterr().out.strip() == result
    else:
        # sys.exit with a text prints it and ends with exit code 1.
        with pytest.raises(SystemExit, match=result):
            script.main()


@workflow.defn(sandboxed=False)
class Idle:
    @workflow.run
    async def run(self) -> None:
        pass


@activity.defn
async def idle() -> None:
    pass


async def run_script(address: str, queue: str) -> tuple[int, str]:
    # As in production: over stdin, with only the environment of the container.
    process = await asyncio.create_subprocess_exec(
        sys.executable, "-",
        env={**os.environ, "TEMPORAL_ADDRESS": address, "TEMPORAL_NAMESPACE": "default",
             "TEMPORAL_TASK_QUEUE": queue, "TEMPORAL_API_KEY": ""},
        stdin=asyncio.subprocess.PIPE, stdout=asyncio.subprocess.PIPE, stderr=asyncio.subprocess.STDOUT,
    )
    output, _ = await process.communicate(SCRIPT.read_bytes())
    return process.returncode, output.decode().strip()


async def test_the_script_against_a_real_server():
    async with await WorkflowEnvironment.start_local() as local:
        address = local.client.service_client.config.target_host
        async with Worker(local.client, task_queue="both", workflows=[Idle], activities=[idle]):
            await asyncio.sleep(1)
            exit_code, output = await run_script(address, "both")
            assert (exit_code, output.split("=")[0]) == (0, "workflow"), output
        async with Worker(local.client, task_queue="workflows-only", workflows=[Idle]):
            await asyncio.sleep(1)
            exit_code, output = await run_script(address, "workflows-only")
            assert (exit_code, output) == (1, "This worker has no recent activity poller (last poll: never)")
    exit_code, output = await run_script("127.0.0.1:1", "both")
    assert exit_code == 1
    assert output.startswith("The Temporal pollers could not be read: ")
