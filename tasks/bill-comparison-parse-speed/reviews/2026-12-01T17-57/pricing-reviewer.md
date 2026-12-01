# pricing-reviewer — bill-comparison-parse-speed
Range: ecb92c196b144daa8ad641d92853134a58a5487d..e9b6e703 (+ local changes: none) · Result: clean

## Spec checklist
| # | Spec item | Verdict | Notes |
|---|---|---|---|
| S1 | Reuse window calendar facts and integer midnight durations | ✅ Pass | Bounded shared calendar preserves the original independent no-overflow additions, boundary ordering and fraction summation. |
| S2 | Byte-identical bill and annual outputs | ✅ Pass | Source inspection and small read-only date probes support equivalence for reachable pricing dates. Full-data equivalence is recorded in decisions.md, not independently rerun here. |
| S3 | CalendarDays equals Carbon for every input | ⚠️ Partial | Normal pricing-date behavior matches, including mutable Carbon, signs, leap day, Helsinki DST and fractional fallback. The literal universal claim has an out-of-domain exception described below. |
| S4 | Bounded cache keyed by exact window start | ⚠️ Partial | At most 64 entries; microseconds and timezone names participate. A repeated non-midnight DST wall time can collide; current pricing callers normalize to Helsinki midnight, so no published-price impact was found. |
| S5 (D1) | Local production-copy equivalence dump | ✅ Pass | decisions.md records identical 50,591,107-byte output; script covers both bill entry points, annual metric serialization and multi-consumption outcomes. Evidence accepted as recorded, not reproduced. |
| S6 (D2) | Full Laravel suite passes | ⚠️ Partial | tasks.json still marks this in progress. Tests were not run, as instructed. |
| S7 (D3) | Production timing improves over approximately 7 s | ⚠️ Partial | Production timing remains pending; local improvements are not production evidence. No deployment or production command performed. |

## Findings
Findings: none

No concrete changed published price, ranking or statistic was found. Pricing mode, VAT conversion, Spot evidence, annual method identity and persisted financial cache semantics are unchanged; a calculated-cost schema bump or history rebuild is therefore not indicated by the reviewed reachable behavior.

### Strict-contract limitations (no plausible published impact established)

- `laravel/app/Services/CanonicalPricing/Support/CalendarDays.php:39`: `gmmktime()` remaps years 0–100. A read-only probe of UTC `0100-02-28 → 0100-03-01` returned Carbon **1** day versus helper **2** days. This contradicts S3's literal “every input” and the universal assertion in the 2026-12-01 decision, but is not a plausible electricity-bill or statistics date. Use proleptic Gregorian integer arithmetic or fall back outside the supported year range if universal compatibility is retained as the contract.
- `laravel/app/Services/CanonicalPricing/Support/PhaseTimelineBuilder.php:125`: the key omits UTC offset. Helsinki `2026-10-25 03:30 +03:00` and `03:30 +02:00` share a key. Calling `anniversaries()` in that order returns the first instant for the second call's anniversary zero, rather than its own instant. This is a concrete S4 identity limitation despite the recorded exact-key decision. However, `build()` first calls `startOfDay()`; annual and period calculator entry points likewise normalize to Helsinki midnight (`CanonicalContractPriceCalculator.php:486,809`), and `elapsedMonth()` compares only anniversaries 1–11. No changed public number follows from this example. Including offset/timestamp and timezone representation would strengthen the helper contract without changing pricing semantics.

These are recorded as scope limitations rather than actionable pricing findings under the required plausible-public-impact bar.

## Files inspected
- `AGENTS.md`; relevant pricing policy sections and service context in `CanonicalPricing/`, `CanonicalPricing/Support/`, `ContractStatistics/`, `Caching/`, `PriceForecasting/`, `RetailPremium/`, `ContractCard/`.
- `tasks/bill-comparison-parse-speed/{spec.md,decisions.md,tasks.json,equivalence-dump.php}`; review directory (no earlier review round).
- `laravel/app/Services/CanonicalPricing/{CanonicalContractPriceCalculator.php,DTO/WindowSegment.php,Support/CalendarDays.php,Support/PhaseTimelineBuilder.php}`.
- `laravel/vendor/nesbot/carbon/src/Carbon/Traits/Difference.php` (`diffInDays`).
- `laravel/tests/Unit/CanonicalPricing/{CalendarDaysTest.php,TimelineFractionReuseTest.php}` (inspection only).
- Date-input call sites in `laravel/app/Livewire/Concerns/BillComparisonInputs.php` and `laravel/app/Services/DTO/BillComparisonRequest.php`.

Verification used small PHP date-only probes with Composer autoload, without application boot, database access, tests or file writes other than this report.
