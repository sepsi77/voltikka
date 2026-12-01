# test-reviewer — bill-comparison-period-speed
Range: 9390d2d135881ba4664a846011de82455ac207f2..84e1aace (+ no local changes) · Result: 2 findings

## Spec checklist
| # | Spec item | Test(s) | Verdict | Notes |
|---|---|---|---|---|
| S1 | Integer UTC iteration; conditional Helsinki lookups | Calculator diff; manual equivalence run | ✅ Pass | Integer iteration covers segment hours and weight validation; no private-method assertion needed. |
| S2 | Identical comparison outputs across audiences, tariffs, history and profiles | `BillComparisonCanonicalPricingTest::test_all_three_surfaces_use_the_same_corrected_canonical_period_cost`, `test_historical_company_and_household_spot_bills_use_real_hourly_tax_and_utc_facts`, `test_partial_spot_history_remains_available_in_the_service_and_contract_detail`, `test_period_rows_pass_hourly_consumption_weights_to_the_canonical_engine`; `CanonicalPeriodPricingTest`; manual script | ⚠️ Partial | Strong ordinary-date arithmetic and real-chain coverage; explicit DST-hour regression missing (TST-002). Manual equivalence is accepted evidence, not misrepresented as PHPUnit coverage. |
| S3 | Retain 12-month input | Script `12m` and `12m-profile` cases; unchanged cap | ✅ Pass | Decision of 2026-12-01 preserved; no request to narrow input. |
| S4 | First invalid weight hour named in UTC ISO 8601 | `BillComparisonCanonicalPricingTest::test_period_rows_pass_hourly_consumption_weights_to_the_canonical_engine`; `CanonicalPeriodPricingTest::test_malformed_hourly_weights_fail_closed_as_a_caller_error` | ✅ Pass | New assertion proves UTC date rollover; unnecessarily pins surrounding prose (TST-001). |
| S5 (D1) | Eight-case byte equivalence | `tasks/bill-comparison-period-speed/equivalence-dump.php` | ✅ Pass | Decisions record identical 6,763,978-byte outputs. Script exercises both service entry points and includes Company rows. Not independently rerun: only targeted PHPUnit runs authorized. |
| S6 (D2) | Both surfaces, 12 months, under 5 seconds locally | Manual timings in `decisions.md` | ✅ Pass | Ordinary 12-month case: 3.9 s versus 35.2 s. Profile case is separately disclosed as 5.9 s; no claim that it meets 5 s. |
| S7 (D3) | Full Laravel suite passes | `tasks.json` full-suite task | ⚠️ Partial | Still marked in progress; no full-suite result supplied. Targeted review run passes. Full-suite completion remains a delivery gate, not a newly missing test. |
| S8 (D4) | Production 12-month comparison avoids timeout | `tasks.json` deployment/verification tasks | ➖ N/A | Explicitly pending deployment; production verification cannot be claimed yet. No production commands run. |

## Findings
### TST-001 — Pin only the required UTC hour, not the exception prose
- **Severity**: Low
- **Likelihood**: Medium
- **Class**: normal
- **Spec rule**: S4
- **Evidence**: `laravel/tests/Feature/BillComparisonCanonicalPricingTest.php:350`
- **What is wrong**: The new `expectExceptionMessage()` includes the complete English sentence. S4 requires the first bad hour in UTC ISO 8601, not this surrounding wording. The exception-class assertion is appropriate.
- **User-impact scenario**: A harmless clarification of the validation message breaks the test despite retaining the required diagnostic hour; maintainers spend time repairing an irrelevant failure.
- **Fix**: Loosen the message assertion to `2026-04-30T21:00:00+00:00`, retaining `InvalidArgumentException`. Test-only, one assertion; no production behavior change.

### TST-002 — No controlled DST-hour regression protects the converted pricing paths
- **Severity**: Medium
- **Likelihood**: Medium
- **Class**: blocking
- **Spec rule**: S2; test-reviewer checklist 3 (Helsinki DST coverage)
- **Evidence**: `laravel/tests/Unit/CanonicalPricing/CanonicalPeriodPricingTest.php:31`, `:189`, `:345`, `:396`; `laravel/tests/Feature/BillComparisonCanonicalPricingTest.php:145`, `:321`; `tasks/bill-comparison-period-speed/equivalence-dump.php:19-37`
- **What is wrong**: The targeted PHPUnit cases use ordinary 24-hour dates. The seasonal transition is March 31–April 2, not the March 29 clock change. Time-profile tests use May; Spot-gap tests also use May. The manual equivalence cases do span DST and are useful accepted before/after evidence, but rely on the local production contract/history population and do not explicitly establish 23/25-hour counts, preservation of both repeated local hours, or a controlled missing-hour daily mean. No inspected exact-period test asserts those behaviors.
- **User-impact scenario**: A later change that collapses the repeated Helsinki 03:00 hour or assumes 24 hours per local date can alter a weighted Time bill or Spot bill spanning the clock change, while these tests remain green. A wrong local-date grouping can also fill a missing hour from the neighboring day's price and change ranking.
- **Fix**: Add parameterized `test_dst_period_prices_preserve_every_utc_hour` coverage for 2026-03-29 and 2026-10-25. Use `RefreshDatabase`, real canonical contracts/services and stored Spot rows, frozen time, no internal mocks or network. Drive a bill through `Livewire::test('bill-comparison')` and the listing/detail bill action, asserting independently computed totals and availability for 23/25 hours. At `periodRowsForContracts()` also supply nonuniform UTC-keyed weights (no public profile control exists), with distinct prices/weights for the two repeated local hours; cover Time day/night classification, Season winter allocation, and a missing Spot hour with distinct neighboring-day prices. Assert actual and normal totals/savings where applicable. Blast radius: focused test fixtures only; retain the accepted manual equivalence evidence and the 12-month cap.

## Tests run
- `cd laravel && php artisan test --filter='BillComparisonCanonicalPricingTest|CanonicalPeriodPricingTest'` — PASS, 28 tests, 118 assertions, 1.25 s. No network calls required.
- Full suite, manual production-copy replay and production checks not run (outside authorized targeted test runs).

## Files inspected
- Root `AGENTS.md` (provided project context); `/AGENTS.md` is absent.
- `laravel/AGENTS.md` (including Test isolation).
- `laravel/app/Services/AGENTS.md`.
- `laravel/app/Services/CanonicalPricing/AGENTS.md` (relevant period and VAT rules).
- `laravel/app/Services/BillComparison/AGENTS.md`.
- `tasks/AGENTS.md`.
- `tasks/bill-comparison-period-speed/{spec.md,decisions.md,tasks.json,equivalence-dump.php}`.
- Review directory listing: no earlier reports available.
- `laravel/app/Services/CanonicalPricing/CanonicalContractPriceCalculator.php` (range diff).
- `laravel/tests/Feature/BillComparisonCanonicalPricingTest.php`.
- `laravel/tests/Unit/CanonicalPricing/CanonicalPeriodPricingTest.php`.
- `laravel/tests/TestCase.php`.
- Targeted searches of bill-comparison Feature tests and other canonical exact-period test callers for DST coverage.

No policy-test weakening, internal service mock, or new payload-equality assertion was found in the reviewed change.
