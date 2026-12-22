"""Does the worker in this container poll Temporal now? Read-only.

scripts/release-check.sh pipes this file over stdin into the Python of the running worker container,
so it also works on older images. It uses only temporalio and the connection settings of the
container, and prints ages and error class names, never a setting. The ready file of the worker
proves only the first connection; this asks the server who polls.
"""

import asyncio
import os
import socket
import sys
from datetime import datetime, timezone

from temporalio.api.enums.v1 import TaskQueueType
from temporalio.api.taskqueue.v1 import TaskQueue
from temporalio.api.workflowservice.v1 import DescribeTaskQueueRequest
from temporalio.client import Client

# A poll waits up to about a minute on the server, so a live poller is never much older. The server
# lists a dead poller for five minutes.
MAX_AGE_SECONDS = 120
# A poll further in the future means that the clocks disagree, so its age is unknown.
CLOCK_TOLERANCE_SECONDS = 5
KINDS = {
    "workflow": TaskQueueType.TASK_QUEUE_TYPE_WORKFLOW,
    "activity": TaskQueueType.TASK_QUEUE_TYPE_ACTIVITY,
}


def poll_age(pollers, hostname, now):
    """Seconds since this host last polled, or None. The SDK identity is <pid>@<hostname>."""
    ages = [
        (now - poller.last_access_time.ToDatetime(tzinfo=timezone.utc)).total_seconds()
        for poller in pollers
        if poller.identity.partition("@")[2] == hostname
    ]
    return min(ages, default=None)


async def poll_ages():
    api_key = os.environ.get("TEMPORAL_API_KEY") or None
    client = await Client.connect(
        os.environ["TEMPORAL_ADDRESS"], namespace=os.environ["TEMPORAL_NAMESPACE"], api_key=api_key, tls=bool(api_key)
    )
    queue = TaskQueue(name=os.environ.get("TEMPORAL_TASK_QUEUE", "voltikka-main"))
    ages = {}
    for kind, queue_type in KINDS.items():
        response = await client.workflow_service.describe_task_queue(
            DescribeTaskQueueRequest(namespace=client.namespace, task_queue=queue, task_queue_type=queue_type)
        )
        ages[kind] = poll_age(response.pollers, socket.gethostname(), datetime.now(timezone.utc))
    return ages


def main():
    try:
        ages = asyncio.run(asyncio.wait_for(poll_ages(), 30))
    except Exception as error:
        sys.exit(f"The Temporal pollers could not be read: {type(error).__name__}")
    for kind, age in ages.items():
        if age is None or not -CLOCK_TOLERANCE_SECONDS <= age <= MAX_AGE_SECONDS:
            sys.exit(f"This worker has no recent {kind} poller (last poll: {'never' if age is None else f'{age:.1f} s ago'})")
    print(" ".join(f"{kind}={max(0, round(age))}s" for kind, age in ages.items()))


if __name__ == "__main__":
    main()
