# laravel-reviewer — bill-comparison-parse-speed
Range: ecb92c196b144daa8ad641d92853134a58a5487d..e9b6e703 (no local changes) · Result: clean

## Spec checklist
| # | Spec item | Verdict | Notes |
|---|---|---|---|
| S1 | Reuse window calendar facts; integer midnight durations | ✅ Pass | `windowCalendar()` reuses direct no-overflow anniversaries, billing denominators and calendar boundaries; `elapsedMonth()` consumes the same anniversaries. Fraction accumulation and boundary precedence remain unchanged. |
| S2 | Byte-identical bill and annual results | ⚠️ Partial | No application-path behavioral regression identified statically. Decisions record a byte-identical dump; not independently reproduced because execution/testing is excluded from this review. |
| S3 | Carbon-equivalent day counts and fallback | ⚠️ Partial | Same-timezone midnight fast path agrees with the application's contemporary calendar-day semantics; all non-midnight/mixed-zone inputs delegate to Carbon. Read the installed Carbon implementation and supplied regression cases. The universal “every input” claim is not independently established by this static review. |
| S4 | Bounded cache with exact start identity | ✅ Pass | Key includes date, time, microseconds and timezone. Cache clears before insertion at 64 entries. Stored facts contain no contract, consumption, publication or visitor data. |
| S5 (D1) | Production-copy equivalence dump | ⚠️ Partial | `decisions.md` records 50,591,107 identical bytes. Dump covers both bill service entry points and both annual batch APIs; original artifacts were not supplied for independent comparison. |
| S6 (D2) | Full Laravel suite passes | ⚠️ Partial | `tasks.json` still marks the suite in progress. No tests run, as instructed. |
| S7 (D3) | Production comparison clearly below ~7 s | ⚠️ Partial | Local timing improvements are recorded; production timing remains explicitly todo and deployment requires separate approval. |

## Findings
Findings: none.

## Worker and production-safety assessment

- Queue workers can retain this static cache across jobs, but its maximum size is 64 calendar entries, not an accumulating per-contract cache. Eviction only causes recomputation.
- Ordinary PHP userland statics are isolated between FrankenPHP ZTS interpreter threads, not a process-global array concurrently mutated by web threads. No new shared-memory or asynchronous mutation mechanism appears in this range.
- Cached arrays return by value and hold `CarbonImmutable` dates. Inspected consumers compare/read those values; no mutable contract or request state enters the cache.
- Both bill entry points still use `periodEvaluationsForContracts()`, and both annual batch APIs still use the shared calculator. Segment splits retain annual scaling and billing denominators.
- No migrations, database writers, schedules, production flags, deployment hooks or default changes were introduced. This review does not authorize deployment or claim production acceptance.

## Files inspected

- Root `AGENTS.md` (project instructions); `/AGENTS.md` was absent.
- `laravel/AGENTS.md`
- `laravel/app/Services/AGENTS.md`
- `laravel/app/Services/CanonicalPricing/AGENTS.md`
- `laravel/app/Services/CanonicalPricing/Support/AGENTS.md`
- `laravel/app/Services/CanonicalPricing/DTO/AGENTS.md`
- `laravel/app/Services/BillComparison/AGENTS.md`
- `tasks/AGENTS.md`
- `tasks/bill-comparison-parse-speed/{spec.md,decisions.md,tasks.json,equivalence-dump.php}`
- `tasks/bill-comparison-parse-speed/reviews/` (no earlier reports present)
- `laravel/app/Services/CanonicalPricing/Support/{CalendarDays.php,PhaseTimelineBuilder.php}`
- `laravel/app/Services/CanonicalPricing/DTO/WindowSegment.php`
- `laravel/app/Services/CanonicalPricing/CanonicalContractPriceCalculator.php` (changed method, timeline callers and segment splits)
- `laravel/app/Services/CanonicalPricing/CanonicalContractPricingService.php` (bill/annual batch wiring)
- `laravel/app/Services/BillComparison/BillComparisonService.php` (both entry points)
- `laravel/app/Providers/AppServiceProvider.php` (pricing bindings)
- `laravel/tests/Unit/CanonicalPricing/{CalendarDaysTest.php,TimelineFractionReuseTest.php}` (read only)
- `laravel/vendor/nesbot/carbon/src/Carbon/Traits/Difference.php` (`diffInDays()`)

Checks: all four changed application PHP files pass `php -l`; range passes `git diff --check`. No tests, equivalence script, network calls or production operations executed.
