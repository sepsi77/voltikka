# pricing-reviewer — bill-comparison-period-speed
Range: 9390d2d135881ba4664a846011de82455ac207f2..84e1aace (+ local changes: none in scope) · Result: clean

## Spec checklist
| # | Spec item | Verdict | Notes |
|---|---|---|---|
| S1 | Integer UTC-hour iteration; local facts derived only where needed | ✅ Pass | All converted period sites use integer keys; native Helsinki conversion is confined to gap-fill dates, profiled Time hours and seasonal months. |
| S2 | Unchanged comparison outputs across audiences, tariffs, profiles and Spot evidence | ✅ Pass | No arithmetic or accumulation-order change found. Both service entry points retain the same canonical period path; VAT and legacy branches are unchanged. Independent timestamp/wall-clock probes passed; full-output equivalence is recorded evidence, not independently rerun. |
| S3 | Preserve up-to-12-month periods | ✅ Pass | Existing no-overflow 12-month guard remains unchanged at `CanonicalContractPriceCalculator.php:817`. |
| S4 | First invalid profile hour named in UTC ISO 8601 | ✅ Pass | Ascending UTC iteration and Carbon error formatting remain equivalent (`CanonicalContractPriceCalculator.php:1735–1739`). The changed assertion pins the exact message. |
| S5 (D1) | Eight-case dump byte-identical on local production copy | ⚠️ Partial | `decisions.md` records matching 6,763,978-byte outputs. Script covers both surfaces and includes Company rows, pre-VAT-change delivery, partial history and profiles. Original dump artifacts were not supplied in the reviewed range; not reproduced. |
| S6 (D2) | Both surfaces together under 5 seconds for 12 months | ✅ Pass | Recorded unprofiled timing: 35.2 → 3.9 s. Profiled 12-month timing is explicitly 5.9 s, not claimed below 5 s. No benchmark rerun. |
| S7 (D3) | Full Laravel suite passes | ⚠️ Partial | `tasks.json` still marks this in progress. Tests were not run, as instructed. |
| S8 (D4) | Production 12-month comparison avoids timeout after deploy | ⚠️ Partial | Deployment and production verification remain todo. No production execution or acceptance claimed. |

## Findings
Findings: none

## Numeric equivalence checks
- `CanonicalContractPriceCalculator.php:892`: removing `utc()` before `getTimestamp()` preserves the absolute instant, including sub-second observations; both paths retain the same integer-second truncation.
- `CanonicalContractPriceCalculator.php:1548–1590`: required-hour identity, chronological sorting, observed summation order, Helsinki-day grouping and daily/period fallback means remain unchanged. Missing whole-period evidence still returns unavailable.
- `CanonicalContractPriceCalculator.php:1622–1717`: Spot indexing, profile indexing, Time classification and winter-month classification preserve arithmetic and accumulation order in actual and normal passes. No VAT conversion or price clamp was added or removed.
- `CanonicalContractPriceCalculator.php:1761–1775`: half-open UTC stepping is equivalent for the reachable whole-second boundaries. `calculatePeriod()` normalizes request dates with `startOfDay()`; phase boundaries and energy-rule bounds resolve through the same date-normalized timeline. Thus input microseconds do not survive into segment endpoints; the generic fractional-endpoint concern is not reachable here.
- Small read-only PHP/Carbon probes independently compared old UTC iteration with the new range and compared all Helsinki `Y-m-d G n` classifications: 2026-03-29 has 23 hours; 2026-10-25 has 25; 2025-11-01 through 2026-11-01 has 8,760; the VAT-boundary window 2024-08-31 through 2024-09-02 has 48. All sequences and classifications matched. Sub-second request dates normalized to zero microseconds; timezone conversion preserved timestamps.
- This is an uncached exact-period implementation optimization, not an annual-method or financial-meaning change. No calculated-cost schema bump, stored-history rebuild or annual-method activation is required. Annual projections, current canonical eligibility and feature-off calculation remain outside the changed loop.

## Files inspected
- Root `AGENTS.md` instructions supplied in the review context (`/AGENTS.md` is absent).
- `tasks/bill-comparison-period-speed/{spec.md,decisions.md,tasks.json,equivalence-dump.php}`.
- `tasks/bill-comparison-period-speed/reviews/` inventory: only this round's prompts were present; no earlier verdicts.
- `laravel/app/Services/CanonicalPricing/CanonicalContractPriceCalculator.php` — changed sites, period entry point, segment splitting and clipping.
- `laravel/app/Services/CanonicalPricing/Support/PhaseTimelineBuilder.php`.
- `laravel/app/Services/CanonicalPricing/DTO/{EnergyRulePlan.php,HistoricalSpotPrice.php}`.
- `laravel/app/Services/BillComparison/BillComparisonService.php` — shared context, canonical request and entry-point routing.
- `laravel/tests/Feature/BillComparisonCanonicalPricingTest.php` — range diff only.
- Relevant context in `CanonicalPricing/AGENTS.md`, `CanonicalPricing/Support/AGENTS.md`, `CanonicalPricing/DTO/AGENTS.md`, `BillComparison/AGENTS.md`, `Caching/AGENTS.md`, `ContractStatistics/AGENTS.md` (history policy), `PriceForecasting/AGENTS.md`, `RetailPremium/AGENTS.md`, and `ContractCard/AGENTS.md`.

No test suite, tinker invocation, production command or source mutation was run.
