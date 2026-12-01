# test-reviewer — bill-comparison-parse-speed
Range: ecb92c196b144daa8ad641d92853134a58a5487d..e9b6e703 (no scoped local changes) · Result: 3 findings

## Spec checklist
| # | Spec item | Test(s) | Verdict | Notes |
|---|---|---|---|---|
| S1 | Reuse window calendar facts; integer midnight durations | `tests/Unit/CanonicalPricing/TimelineFractionReuseTest::test_builder_calculates_anniversaries_once_per_window_start`, `CalendarDaysTest` | ✅ Pass | Repeated real builder calls prove anniversary reuse and no Carbon day differences for midnight windows. |
| S2 | Byte-identical bill and annual outputs | `tasks/bill-comparison-parse-speed/equivalence-dump.php` | ⚠️ Partial | Real services and all active contracts; both bill paths and both annual APIs. Multi-consumption API omits 10,000 kWh (TST-003). Recorded byte parity was not rerun here. |
| S3 | Carbon-equivalent day differences and fallback | `CalendarDaysTest::test_midnight_pairs_equal_carbon_across_helsinki_dst_and_month_ends`, `::test_other_pairs_use_carbon_including_fractions_and_mixed_timezones`; timeline fraction parity tests | ✅ Pass | Strict float equality, signed/zero intervals, DST, fractional/microsecond and mixed-zone inputs; timeline tests also exercise leap-day starts. This is sampled evidence, not a proof over every possible Carbon input. |
| S4 | Bounded cache; exact-start identity | `TimelineFractionReuseTest::test_builder_calculates_anniversaries_once_per_window_start` | ❌ Fail | Only repeats one start; no eviction/bound or same-date distinct-time/timezone identity regression test (TST-002). |
| S5 (D1) | Production-copy dump parity across required matrix | `equivalence-dump.php`; `decisions.md` 2026-12-01 evidence | ⚠️ Partial | Decision records 50,591,107 identical bytes, but committed matrix omits one required multi-consumption lane. |
| S6 (D2) | Full Laravel suite passes | `tasks.json` full-suite task | ⚠️ Partial | Explicitly in progress; this review ran only the permitted targeted tests. Not a claim that the suite fails. |
| S7 (D3) | Production comparison clearly faster than ~7 s | `tasks.json` production timing task | ⚠️ Partial | Explicitly pending deploy/approval; local timing is not production acceptance. No production commands run. |

## Findings
### TST-001 — Pin reuse, not exactly thirteen Carbon method calls
- **Severity**: Low
- **Likelihood**: Medium
- **Class**: normal
- **Spec rule**: none; S1 requires reuse, not an exact method-call total
- **Evidence**: `laravel/tests/Unit/CanonicalPricing/TimelineFractionReuseTest.php:164-167`
- **What is wrong**: Both assertions hardcode 13 `addMonthsNoOverflow()` calls. A valid further optimization that uses the immutable start directly for anniversary zero would make twelve calls and fail despite preserving every anniversary and the once-per-start invariant. The 2026-12-01 decision deliberately retains reuse instrumentation; that does not require this exact cold-build total. The zero-midnight-diff assertion directly represents S1 and should stay.
- **User-impact scenario**: No current visitor error; a safe performance improvement creates a false test failure and encourages preserving an unnecessary date operation.
- **Fix**: Loosen the first assertion to a positive bounded cold-build count, capture it, and assert the second build adds no calls. Keep output parity and the zero-diff assertion. Test-only blast radius; no decision reversal.

### TST-002 — Cache bounds and exact-start isolation have no regression coverage
- **Severity**: Medium
- **Likelihood**: Medium
- **Class**: blocking
- **Spec rule**: S4; `decisions.md` 2026-12-01 exact-start/64-entry cache decision
- **Evidence**: `laravel/app/Services/CanonicalPricing/Support/PhaseTimelineBuilder.php:113-153`; `laravel/tests/Unit/CanonicalPricing/TimelineFractionReuseTest.php:155-172`
- **What is wrong**: The cache test only builds twice at one midnight. Removing the size guard would pass it and all value-parity tests; reducing the key to a date would likewise pass its reuse assertion. Repository test searches found no other coverage of `anniversaries()` or cache eviction. The dump uses only two annual starts and does not verify bounded retained state or exact same-date distinct starts.
- **User-impact scenario**: A later cache simplification can retain calendars indefinitely in a worker, eventually causing memory-related job failures, or return another start's anniversaries, altering monthly price allocation.
- **Fix**: Add `test_window_calendars_preserve_exact_start_identity` through the real public `anniversaries()` method: interleave starts differing only in time, microseconds and timezone and compare every returned date to independent Carbon no-overflow arithmetic, including revisiting the first start. Add `test_window_calendar_cache_remains_bounded` that fills beyond the documented capacity, verifies eviction/recomputation with a counting date, and verifies correct values after eviction. No service mock, database or network needed. Keep fixtures/process state isolated. Test-only blast radius.

### TST-003 — Equivalence dump omits 10,000 kWh on the multi-consumption API
- **Severity**: Medium
- **Likelihood**: Low
- **Class**: blocking
- **Spec rule**: S2, S5 (D1)
- **Evidence**: `tasks/bill-comparison-parse-speed/equivalence-dump.php:44-53`; `tasks/bill-comparison-parse-speed/spec.md:16`
- **What is wrong**: `metricsForContracts()` covers all four specified consumptions, but `outcomesForContractsAtConsumptions()` receives only `[2000, 5000, 18000]`. Thus the recorded byte-identical dump cannot detect a change confined to that API's 10,000-kWh outcomes. Neither `CalendarDaysTest` nor `TimelineFractionReuseTest` exercises that production-data API lane. The decision's equivalence evidence is accepted for the lanes actually dumped, not discarded.
- **User-impact scenario**: A consumption-sensitive annual outcome regression in the multi-consumption path could pass the stated acceptance check while publishing a changed 10,000-kWh result.
- **Fix**: Include 10,000 in the multi-consumption call and repeat before/after byte comparison on the same frozen clock, database and pricing configuration; record the expanded evidence. Manual acceptance-script/evidence blast radius only; no new PHPUnit requirement or pricing change.

## Tests run
`cd laravel && php artisan test --filter='CalendarDaysTest|TimelineFractionReuseTest'`

Passed: 7 tests, 60,706 assertions; 1.07 s. No network-dependent tests or manual production-copy scripts run. Full-suite and production timing were outside this review's run permission.

## Files inspected
- `AGENTS.md` (`/AGENTS.md` was attempted but does not exist)
- `laravel/AGENTS.md` (including Test isolation)
- `laravel/app/Services/AGENTS.md`
- `laravel/app/Services/CanonicalPricing/AGENTS.md`
- `laravel/app/Services/CanonicalPricing/Support/AGENTS.md`
- `laravel/app/Services/CanonicalPricing/DTO/AGENTS.md`
- `tasks/AGENTS.md` (loaded task context)
- `tasks/bill-comparison-parse-speed/{spec.md,decisions.md,tasks.json,equivalence-dump.php}`
- `laravel/tests/Unit/CanonicalPricing/{CalendarDaysTest.php,TimelineFractionReuseTest.php}`
- `laravel/app/Services/CanonicalPricing/Support/{CalendarDays.php,PhaseTimelineBuilder.php}`
- `laravel/app/Services/CanonicalPricing/DTO/WindowSegment.php`
- `laravel/app/Services/CanonicalPricing/CanonicalContractPriceCalculator.php` (changed `elapsedMonth()` hunk)
- Review directory listing: no earlier review rounds present; current reviewer prompts only at inspection time.
- Targeted test-content search for cache/anniversary coverage; bill-comparison Feature test-name search only (not a full Feature-test audit).
