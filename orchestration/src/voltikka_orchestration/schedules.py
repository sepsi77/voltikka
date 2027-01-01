"""Create or update the Temporal Schedules (idempotent).

`python -m voltikka_orchestration.schedules [--apply]`: without --apply, print the plan only.
Creating or changing a production schedule is a production change and needs user approval.
"""

from __future__ import annotations

import argparse
import asyncio
from dataclasses import replace
from datetime import timedelta

from temporalio.client import (
    Client,
    Schedule,
    ScheduleActionStartWorkflow,
    ScheduleAlreadyRunningError,
    ScheduleCalendarSpec,
    ScheduleOverlapPolicy,
    SchedulePolicy,
    ScheduleRange,
    ScheduleSpec,
    ScheduleUpdate,
    ScheduleUpdateInput,
)

from .jobs import ArtisanJob, ArtisanJobInput, MorningChain, MorningInput, Step
from .s_forecast import SDailyForecast, SForecastInput, SRefitInput, SWeeklyRefit
from .settings import Settings
from .worker import connect

TIMEZONE = "Europe/Helsinki"


def at(hours: list[int] | None = None, minute: int = 0, *, weekday: int | None = None,
       day: int | list[int] | None = None) -> ScheduleCalendarSpec:
    """Helsinki wall-clock times. hours=None = every hour; weekday 0 = Sunday (cron); day is one
    day of the month or a list of them."""
    days = [day] if isinstance(day, int) else day
    return ScheduleCalendarSpec(
        hour=[ScheduleRange(h) for h in hours] if hours is not None else [ScheduleRange(0, 23)],
        minute=[ScheduleRange(minute)],
        day_of_week=[ScheduleRange(weekday)] if weekday is not None else [ScheduleRange(0, 6)],
        day_of_month=[ScheduleRange(d) for d in days] if days is not None else [ScheduleRange(1, 31)],
    )


def every_minutes(step: int) -> ScheduleCalendarSpec:
    return ScheduleCalendarSpec(hour=[ScheduleRange(0, 23)], minute=[ScheduleRange(0, 59, step)])


def job(*steps: Step) -> list[Step]:
    return list(steps)


# FI day-ahead prices come only from spot-hourly, and the S forecast gate day_ahead_d1, /spot-price and
# the daily social post wait for D+1 (published about 13:45 Helsinki). ENTSO-E answers HTTP 599 for hours
# at a time (2026-11-21: 9 of 14 runs failed from 02:00 to 15:00), so a failed fetch retries every 10
# minutes. The window ends at minute 45, so the store and the social step end before the next start
# (overlap policy SKIP would drop it).
SPOT_FETCH_RETRY_MINUTES = 45

# Phase 2 jobs (phase2-plan.md), moved from laravel/routes/console.php with the same Helsinki times
# unless a chain replaced the time. Groups are cut over one at a time (`--group`).
JOBS: dict[str, tuple[str, list[ScheduleCalendarSpec], list[Step]]] = {
    # A. Market-review and own-model collectors (no cache writes). Every external API import is staged
    # (fetch, then store from the payload file; tasks/staged-api-imports/).
    "fingrid-fetch": ("collectors", [at([10], 20)], job(Step(["fingrid:fetch"], 60, staged=True))),
    "gas-storage-fetch": ("collectors", [at([10], 35)], job(Step(["gas-storage:fetch", "--if-configured"], staged=True))),
    "weather-fetch": ("collectors", [at([10], 40)], job(Step(["weather:fetch"], 60, staged=True))),
    "weather-fetch-ec46": ("collectors", [at([10], 50, weekday=1)], job(Step(["weather:fetch", "--only=ecmwf_ec46"], 60, staged=True))),
    "weather-fetch-seas5": ("collectors", [at([11], 0, day=8)], job(Step(["weather:fetch", "--only=ecmwf_seas5"], 60, staged=True))),
    "entsoe-fetch": ("collectors", [at([10], 50)], job(Step(["entsoe:fetch"], 60, staged=True))),
    "fmi-fetch": ("collectors", [at([11], 5)], job(Step(["fmi:fetch"], staged=True))),
    "fmi-fetch-forecast": ("collectors", [at([23], 5)], job(Step(["fmi:fetch", "--only=forecast"], staged=True))),
    "weather-fetch-solar-ghi": ("collectors", [at([11, 23], 5)], job(Step(["weather:fetch", "--only=solar_ghi"], staged=True))),
    # Every hour 09:15-14:15: each tick stores only the points still missing.
    "weather-fetch-ecmwf-00z": ("collectors", [at(list(range(9, 15)), 15)], job(Step(["weather:fetch", "--only=ecmwf_00z"], staged=True))),
    # Before both S cuts (Fingrid 10:00 and 14:00).
    "weather-fetch-ecmwf-prev-day1": ("collectors", [at([9, 13], 40)], job(Step(["weather:fetch", "--only=ecmwf_prev_day1"], staged=True))),
    "fingrid-forecast-vintages": ("collectors", [at(None, 45)], job(Step(["fingrid:fetch-forecast-vintages"], 10, staged=True))),
    "syke-fetch": ("collectors", [at([11], 10)], job(Step(["syke:fetch"], staged=True))),
    "eex-europe-fetch": ("collectors", [at([12], 30)], job(Step(["futures:fetch-eex-europe"], staged=True))),
    "jao-fetch": ("collectors", [at([12], 40)], job(Step(["jao:fetch"], staged=True))),
    "nve-fetch-reservoirs": ("collectors", [at([15], 30, weekday=3)], job(Step(["nve:fetch-reservoirs"], staged=True))),
    # B. Maintenance and other scheduled work.
    "feedback-purge-text": ("maintenance", [at([2], 15)], job(Step(["feedback:purge-text"]))),
    # Payload files of the staged imports: 14-day retention and temporary files of killed fetches (S6).
    "import-payloads-cleanup": ("maintenance", [at([3], 20)], job(Step(["import-payloads:cleanup", "--apply"]))),
    # Chain: clean and monitor after the backup, also when it failed (monitor reports a missing backup).
    "backup-nightly": ("maintenance", [at([3], 0)], job(
        Step(["backup:run", "--only-db"], 60),
        Step(["backup:clean"], always=True),
        Step(["backup:monitor"], always=True),
    )),
    # The shared Redis cache: one producer for all instances (was per instance every minute). The
    # warm holds the 30-minute producer lease, so a deploy lets it finish instead of killing it.
    "price-cache-maintenance": ("maintenance", [every_minutes(5)], job(
        Step(["contracts:warm-cache", "--pending"], 35, interruptible=False),
        Step(["contracts:cleanup-price-cache"], 10, always=True),
    )),
    "retail-premiums-calibrate": ("maintenance", [at([8], 0, day=2)], job(Step(["retail-premiums:calibrate"]))),
    # The Remotion videos (social:weekly-offers-video, social:publish-daily-spot) have no schedule
    # since 2026-11-26: the videos are no longer used (user decision). The image has no Remotion either.
    # C. Spot.
    "spot-hourly": ("spot", [at(None, 0)], job(
        Step(["spot:fetch"], 55, self_reports=True, staged=True, fetch_retry_minutes=SPOT_FETCH_RETRY_MINUTES),
    )),
    # Independent watchdog: it must run even when spot:fetch hangs.
    "spot-check-freshness": ("spot", [at(None, 10)], job(Step(["spot:check-freshness"], 5))),
    "spot-fetch-neighbours": ("spot", [at(None, 25)], job(
        Step(["spot:fetch-neighbours"], staged=True, fetch_retry_minutes=25),
    )),
    "spot-fetch-forecast": ("spot", [at([0, 6, 12, 18], 0)], job(Step(["spot:fetch-forecast"], staged=True))),
    # E. News archive and journalist database (VOL-51, VOL-125, ../press-db). No console.php
    # counterpart: these jobs never ran there.
    # Daily news, weekends included, after the morning worker window (04:00-09:00). Google News is
    # searched for the past week, so a missed day loses nothing there. enrich runs even when discover
    # failed: it also picks up the articles that an earlier run left.
    "press-db-news": ("press-db", [at([9], 30)], job(
        Step(["discover"], 120, kind="press-db"),
        Step(["enrich"], 180, always=True, kind="press-db"),
    )),
    # Journalists, from the articles the daily runs stored: nothing is fetched or classified again.
    # Monday's daily run can still be at work; `match` leaves what it stores later for the next week.
    "press-db-weekly": ("press-db", [at([13], 0, weekday=1)], job(
        # Local, short and one transaction per article, so a deploy may interrupt and repeat it.
        Step(["match"], 10, kind="press-db"),
        # Both also work on the authors linked earlier, so they run after a failed match.
        Step(["freshness"], 10, always=True, kind="press-db"),
        # After freshness: pattern emails follow the primary outlet that freshness may have changed.
        Step(["contacts"], 60, always=True, kind="press-db"),
        # Journalist outreach (VOL-58): this ISO week's pitch tasks, after contacts verified the
        # addresses. It runs after a failed freshness or contacts, as before VOL-125, but not when this
        # run's `match` failed: incomplete matching must open no new pitches. Every `outreach` command
        # is a quiet no-op (exit 0) until the outreach secrets are set (press-db AGENTS.md, agent
        # decision D3).
        Step(["outreach", "plan", "--pitches"], 20, always=True, requires="match", kind="press-db"),
    )),
    # Outreach mailbox: one command, `outreach mail`, reads replies (sync) and then sends what Seppo
    # approved, in one process on one worker (VOL-58 review M10): a failed sync sends nothing,
    # because sync takes `approved` off a task when a reply arrived. Send is claim-based (one
    # `sending` row per draft slot), so the step finishes during a deploy drain instead of leaving
    # a claim for the next tick to look up.
    "outreach-mail": ("press-db", [at([9, 13, 17], 0)], job(
        Step(["outreach", "mail"], 30, interruptible=False, kind="press-db"),
    )),
    # Review notice: opens the batch on the first of days 1-10 when last month's edition answers 200.
    "outreach-reviews": ("press-db", [at([8], 30, day=list(range(1, 11)))], job(
        Step(["outreach", "plan", "--reviews"], 20, kind="press-db"),
    )),
    # Last month's tally comment (and any month a failed run missed), days 1-10 at 10:00: a month
    # waits (exit 0) until an ok `outreach mail` sync, an ok `discover`, a later ok article fetch
    # without failed items and a later ok `match` all started after it ended (VOL-58 M9, V5;
    # VOL-125); on day 10 it posts anyway with an `Incomplete:` line.
    "outreach-tally": ("press-db", [at([10], 0, day=list(range(1, 11)))], job(
        Step(["outreach", "tally"], 10, kind="press-db"),
    )),
}


# Collector fetch retries (tasks/s-forecast-gates/ requirement 10; manager decision 2026-11-20 after
# PLT-003): a collector that starts at most every 6 hours (daily, weekly, monthly) retries an acquisition
# failure until 2 hours after its start. An hourly collector gets no retry: its next run is the retry.
FETCH_RETRY_MINUTES = 120
FETCH_RETRY_MIN_GAP_MINUTES = 6 * 60


def start_gap_minutes(calendars: list[ScheduleCalendarSpec]) -> int:
    """The shortest time between two starts of a job, from its wall-clock times of day (a job that
    starts once a day, week or month: one day)."""
    starts = sorted({hour * 60 + minute for calendar in calendars
                     for hour in expand(calendar.hour) for minute in expand(calendar.minute)})
    return min(later - earlier for earlier, later in zip(starts, starts[1:] + [starts[0] + 24 * 60]))


def expand(ranges: list[ScheduleRange]) -> list[int]:
    return [value for r in ranges for value in range(r.start, max(r.end, r.start) + 1, r.step or 1)]


for _name, (_group, _calendars, _steps) in JOBS.items():
    if _group == "collectors" and start_gap_minutes(_calendars) >= FETCH_RETRY_MIN_GAP_MINUTES:
        _steps[:] = [replace(step, fetch_retry_minutes=FETCH_RETRY_MINUTES)
                     if step.staged and not step.self_reports else step for step in _steps]


def schedules(settings: Settings) -> dict[str, Schedule]:
    policy = SchedulePolicy(overlap=ScheduleOverlapPolicy.SKIP, catchup_window=timedelta(minutes=30))
    wanted = {
        name: Schedule(
            action=ScheduleActionStartWorkflow(
                ArtisanJob.run, ArtisanJobInput(name, steps), id=name, task_queue=settings.task_queue
            ),
            spec=ScheduleSpec(calendars=calendars, time_zone_name=TIMEZONE),
            policy=policy,
        )
        for name, (_, calendars, steps) in JOBS.items()
    }
    # D. Morning chain: EEX and the contract import, then the consumers (jobs.MorningChain).
    wanted["morning-chain"] = Schedule(
        action=ScheduleActionStartWorkflow(
            MorningChain.run, MorningInput(), id="morning-chain", task_queue=settings.task_queue
        ),
        spec=ScheduleSpec(calendars=[at([4], 0)], time_zone_name=TIMEZONE),
        policy=policy,
    )
    return wanted | {
        "s-forecast-daily": Schedule(
            action=ScheduleActionStartWorkflow(
                SDailyForecast.run, SForecastInput(), id="s-forecast", task_queue=settings.task_queue
            ),
            spec=ScheduleSpec(
                # Before the first gate (09:00; s_forecast.GATES).
                calendars=[ScheduleCalendarSpec(hour=[ScheduleRange(8)], minute=[ScheduleRange(55)])],
                time_zone_name=TIMEZONE,
            ),
            policy=policy,
        ),
        "s-refit-weekly": Schedule(
            action=ScheduleActionStartWorkflow(
                SWeeklyRefit.run, SRefitInput(), id="s-refit", task_queue=settings.task_queue
            ),
            spec=ScheduleSpec(
                calendars=[
                    ScheduleCalendarSpec(
                        day_of_week=[ScheduleRange(1)], hour=[ScheduleRange(10)], minute=[ScheduleRange(45)]
                    )
                ],
                time_zone_name=TIMEZONE,
            ),
            policy=policy,
        ),
    }


GROUPS: dict[str, set[str]] = {
    "s-forecast": {"s-forecast-daily", "s-refit-weekly"},
    "morning": {"morning-chain"},
}
for _name, (_group, _, _) in JOBS.items():
    GROUPS.setdefault(_group, set()).add(_name)


async def apply(client: Client, wanted: dict[str, Schedule]) -> None:
    for schedule_id, schedule in wanted.items():
        try:
            await client.create_schedule(schedule_id, schedule)
            print(f"created {schedule_id}")
        except ScheduleAlreadyRunningError:
            async def replace(_: ScheduleUpdateInput, new: Schedule = schedule) -> ScheduleUpdate:
                return ScheduleUpdate(schedule=new)

            await client.get_schedule_handle(schedule_id).update(replace)
            print(f"updated {schedule_id}")


def parse_args(argv: list[str] | None = None) -> argparse.Namespace:
    parser = argparse.ArgumentParser()
    parser.add_argument("--apply", action="store_true", help="create or update the selected schedules")
    parser.add_argument("--only", action="append", help="schedule ID(s) to select (without a selector: plan of all)")
    parser.add_argument("--group", action="append", choices=sorted(GROUPS), help="schedule group(s) to select")
    args = parser.parse_args(argv)
    if args.apply and not args.group:
        # A bare apply would start groups that still run in laravel/routes/console.php.
        parser.error("--apply needs --group")
    if args.apply and args.only:
        # console.php skips whole groups (TEMPORAL_SCHEDULE_GROUPS): one applied schedule of a group
        # would run in both schedulers, and a listed group's other jobs would run nowhere.
        parser.error("--apply takes whole groups only (--group), not --only")
    return args


def select(wanted: dict[str, Schedule], only: list[str] | None, groups: list[str] | None) -> dict[str, Schedule]:
    if not (only or groups):
        return wanted
    selected = set(only or [])
    for group in groups or []:
        selected |= GROUPS[group]
    return {key: value for key, value in wanted.items() if key in selected}


async def main() -> None:
    args = parse_args()
    settings = Settings.from_env()
    wanted = select(schedules(settings), args.only, args.group)
    for schedule_id in wanted:
        print(f"{schedule_id} -> namespace {settings.namespace}, task queue {settings.task_queue}")
    if args.apply:
        await apply(await connect(settings), wanted)


if __name__ == "__main__":
    asyncio.run(main())
