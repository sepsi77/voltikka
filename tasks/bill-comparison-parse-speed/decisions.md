# Decisions

## 2026-12-01

- Approach: exact micro-optimisations of the shared timeline, not a new cache of parsed contracts. The production profile showed the time in Carbon arithmetic inside `PhaseTimelineBuilder`, not in queries (0.4 s) or JSON parsing, so the simplest fix is to stop recomputing the same dates. A cache of parsed inputs per import generation (the VOL-46 fallback) stays unneeded.
- `CalendarDays::between()`: for two local midnights in one timezone, Carbon's `diffInDays()` is exactly the integer calendar-day difference (its formula reduces to `daysA` when the end falls on a day boundary). A probe matched Carbon with `===` on 2,212,805 pairs (all pairs within 400 days, 2023-12-20..2027-01-15, Europe/Helsinki, UTC and America/New_York) plus fallback pairs. Anything else falls back to Carbon.
- The window calendar cache is static, keyed by `Y-m-d H:i:s.u e` of the exact window start, at most 64 entries (cleared when full). Values are immutable CarbonImmutable objects, so sharing them is safe.
- `TimelineFractionReuseTest` pinned call counts of the earlier per-build reuse. It now checks the new invariant (anniversaries once per window start; no Carbon diff for midnight windows); the duration-once test uses a non-midnight start so Carbon's fallback is the counted path.
- Evidence: equivalence dump byte-identical (50,591,107 bytes) before and after. Local timings (both bill surfaces; SQLite queries are ~1 s of each): 1 month 3.54 → 1.88 s, 12 months 3.81 → 2.99 s; annual metrics for 373 contracts about 3.1 → 1.1 s (today) and 1.37 → 0.54 s (2026-09-01).
