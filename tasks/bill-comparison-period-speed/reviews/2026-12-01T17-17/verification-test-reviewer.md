# test-reviewer — bill-comparison-period-speed verification
Range: 84e1aace..54c0dfc7 · Result: 1 finding partly fixed

Only the committed test diff was reviewed; unrelated local changes were excluded. `/AGENTS.md` is absent; repository-root guidance was read.

## Finding verification

### TST-001 — Fixed
- **Evidence**: `laravel/tests/Feature/BillComparisonCanonicalPricingTest.php:349-352`.
- The assertion retains `InvalidArgumentException` and matches only `2026-04-30T21:00:00+00:00`. Surrounding English prose is no longer pinned.
- The targeted test passes. No new over-specified assertion was found: numeric totals, UTC-hour identity, and the typed gap-fill assumption are behavioral contracts.

### TST-002 — Partly fixed
- **Severity**: Medium
- **Likelihood**: Medium
- **Class**: blocking
- **Spec rule**: S2; original TST-002.
- **Evidence**: `laravel/tests/Feature/BillComparisonCanonicalPricingTest.php:360-400`, `:403-435`; `laravel/app/Services/CanonicalPricing/CanonicalContractPriceCalculator.php:1577-1590`.
- **Fixed portions**: Both new tests use `RefreshDatabase`, persisted canonical contracts, real `BillComparisonService::periodRowsForContracts()`, and the real canonical calculator. Spot evidence is read from real test-database rows. There are no internal mocks or external HTTP calls. The Spot case independently calculates totals for 23- and 25-hour dates with varying hourly prices and a missing observation. The weighted Time case assigns consumption to both repeated Helsinki 03:00 hours and a daytime hour; dropping one repeated hour would change its asserted €2.40 total. These are meaningful regression tests, not assertions only on fixtures or mocks.
- **Remaining gap**: Each Spot request starts and ends on the same Helsinki date. Consequently its observed period mean equals its observed Helsinki-day mean. The new test cannot prove its advertised distinction between same-day filling and borrowing another day's mean. The original request for distinct neighboring-day prices remains unimplemented. There is also no added DST Season case or DST exercise through the public Livewire surfaces requested in TST-002; existing ordinary-date surface tests do not establish those cases.
- **Exact unnoticed failure**: A DST-specific date-bucketing error that leaves the missing hour's day without a matching daily-mean key would use `$periodMean` at calculator line 1590. On these single-day fixtures that is numerically identical to the correct value. A multi-day bill with different prices on adjacent Helsinki dates would instead receive an incorrect filled price and bill total.
- **Why existing tests do not close this**: `test_partial_spot_history_remains_available_in_the_service_and_contract_detail` also uses one day. `CanonicalPeriodPricingTest::test_one_missing_spot_hour_uses_the_same_helsinki_day_average` distinguishes two dates, but only on ordinary May dates and without the service/database chain. It does not exercise DST-specific date bucketing.
- **User-impact scenario**: A visitor comparing a multi-day bill spanning a clock change receives an inflated or understated Spot alternative, potentially changing its rank.
- **Fix**: Extend `test_dst_day_spot_bill_prices_every_utc_hour_and_fills_from_the_same_helsinki_day` (or add `test_dst_multiday_spot_gap_uses_its_helsinki_date_mean`) to request the DST date plus a neighboring date, seed distinctly priced observations on both, and place the gap near the repeated/skipped-hour boundary. Assert an independently calculated total that differs from period-mean filling. Keep real services/database, freeze time, and use no internal mocks. Complete the previously requested public-surface and Season checks with focused fixtures. Test-only blast radius.

## New findings
Findings: none. The remaining coverage issue above is the original TST-002, not a new finding.

## Tests run
- `cd laravel && php artisan test --filter=BillComparisonCanonicalPricingTest` — PASS: 11 tests, 45 assertions, 0.96 s. No network calls.
- No mutation testing performed: source/test edits were prohibited. Failure sensitivity above was checked against fixture arithmetic and the actual fallback branch.

## Files inspected
- `AGENTS.md` (also supplied in project context).
- `laravel/AGENTS.md`, especially Test isolation.
- `tasks/AGENTS.md`.
- `laravel/app/Services/AGENTS.md`.
- `laravel/app/Services/BillComparison/AGENTS.md`.
- Relevant period-pricing rules in `laravel/app/Services/CanonicalPricing/AGENTS.md`.
- `tasks/bill-comparison-period-speed/{spec.md,decisions.md,tasks.json}`.
- `tasks/bill-comparison-period-speed/reviews/2026-12-01T17-17/test-reviewer.md`.
- `laravel/tests/Feature/BillComparisonCanonicalPricingTest.php` (range diff and surrounding fixtures).
- `laravel/tests/TestCase.php`.
- Relevant Spot-gap cases in `laravel/tests/Unit/CanonicalPricing/CanonicalPeriodPricingTest.php`.
- Relevant service entry-point/context code in `laravel/app/Services/BillComparison/BillComparisonService.php` and Spot-completion branch in `laravel/app/Services/CanonicalPricing/CanonicalContractPriceCalculator.php`.
