"""scripts/temporal-pollers.py: the proof that the worker in this container polls Temporal now."""

from __future__ import annotations

import asyncio
import os
import runpy
import sys
from datetime import datetime, timedelta, timezone
from pathlib import Path

import pytest
from google.protobuf.timestamp_pb2 import Timestamp
from temporalio import activity, workflow
from temporalio.api.taskqueue.v1 import PollerInfo
from temporalio.testing import WorkflowEnvironment
from temporalio.worker import Worker

SCRIPT = Path(__file__).parents[2] / "scripts" / "temporal-pollers.py"
NOW = datetime(2026, 12, 23, 11, 0, tzinfo=timezone.utc)


def poller(identity: str, seconds_ago: int) -> PollerInfo:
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
