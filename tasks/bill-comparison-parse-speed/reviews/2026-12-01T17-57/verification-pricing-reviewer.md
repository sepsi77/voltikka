# pricing-reviewer — bill-comparison-parse-speed verification
Range: e9b6e703..b45719465de20885a3bcd38dbd3a3b98b3ddf762 · Result: clean

Scoped to the six committed fix files. Other local changes excluded. No tests, equivalence scripts, application boot, database operations or production commands run. Expanded equivalence evidence is accepted as recorded, not independently reproduced.

## Verification of previous findings and limitations

| Item | Verdict | Evidence |
|---|---|---|
| TST-001 — exact thirteen-call assertion | Fixed | `laravel/tests/Unit/CanonicalPricing/TimelineFractionReuseTest.php:164-174` captures a positive cold-build count and asserts no additional calls on reuse, retaining value parity and zero midnight Carbon differences. Twelve calls would now pass; no replacement exact-count assertion was introduced. |
| TST-002 — exact-start isolation and cache bounds | Fixed | `TimelineFractionReuseTest.php:177-219` exercises time, microseconds, timezone and repeated DST wall time through public `anniversaries()`, revisits each start, and compares all anniversaries to independent no-overflow additions. The second test fills beyond the documented 64-entry capacity, checks recomputation and checks returned dates after eviction. `laravel/app/Services/CanonicalPricing/Support/PhaseTimelineBuilder.php:155-159` retains the actual bound. Assertions follow the documented cache contract, not an arbitrary thirteen-call implementation detail. |
| TST-003 — missing 10,000-kWh multi-consumption lane | Fixed | `tasks/bill-comparison-parse-speed/equivalence-dump.php:44-55` now supplies all four required consumptions to both annual APIs for both starts. `decisions.md:10` records expanded before/after byte identity against merge-base code: **53,894,735 bytes**. |
| Pricing limitation — year-100 day difference | Fixed | `laravel/app/Services/CanonicalPricing/Support/CalendarDays.php:23-32` delegates to Carbon whenever either year is before 1971. Thus `0100-02-28 → 0100-03-01` now uses Carbon's one-day result rather than the remapped-year two-day result. `laravel/tests/Unit/CanonicalPricing/CalendarDaysTest.php:35-43` adds early-year and pre-epoch cases in both directions. Modern pricing dates keep the identical fast path. |
| Pricing limitation — repeated DST wall-time key collision | Fixed | `PhaseTimelineBuilder.php:126-130` adds `P` to the existing date/time/microsecond/timezone key. Helsinki `2026-10-25 03:30 +03:00` and `03:30 +02:00` now occupy different entries. `TimelineFractionReuseTest.php:185-196` covers both instants and reverse-order revisits. Midnight pricing callers retain their previous calendar values. |
| S6/D2 — full-suite acceptance pending | Partly fixed | `tasks/bill-comparison-parse-speed/decisions.md:11` now records 3,440 passes and two known worktree failures on **e9b6e703**, plus 9/9 for the affected tests in the main checkout. This improves evidence but is not a fully passing suite on the fixed HEAD. `tasks.json:5` correctly remains `in_progress`. |
| S7/D3 — production timing pending | Not fixed | `tasks/bill-comparison-parse-speed/tasks.json:8` still marks production timing `todo`; merge/deploy still needs approval. No new production timing evidence is claimed. This remains a release acceptance item, not a newly introduced pricing defect. |

## Spec checklist

| # | Spec item | Verdict | Notes |
|---|---|---|---|
| S1 | Reuse calendar facts; integer midnight durations | ✅ Pass | Fixes preserve reuse and modern-date arithmetic. |
| S2 | Byte-identical bill and annual outcomes | ✅ Pass | No changed reachable pricing arithmetic found; expanded equivalence recorded. |
| S3 | Carbon-equivalent day differences | ✅ Pass | Previously identified early-year counterexample delegates to Carbon; no claim of independently proving every possible Carbon input. |
| S4 | Bounded cache with exact-start identity | ✅ Pass | Offset completes the previously deficient key; capacity remains 64. |
| S5 (D1) | Expanded production-copy equivalence matrix | ✅ Pass | Both APIs now include 10,000 kWh; recorded 53,894,735-byte parity. |
| S6 (D2) | Full suite passes | ⚠️ Partial | Recorded earlier-revision run has two environmental failures; fixed HEAD not executed here. |
| S7 (D3) | Production comparison faster than approximately 7 s | ⚠️ Partial | Pending approved deployment and measurement. |

## Findings

Findings: none

No new wrong public price, ranking, statistic or over-specified assertion was identified in these fixes. The production changes only broaden Carbon fallback for early years and distinguish previously colliding cache identities. VAT handling, realized Spot evidence, phase selection, fraction summation, annual method identity and persisted price-cache payload semantics are unchanged. No calculated-cost schema bump or stored-history rebuild is indicated by this range.

## Files inspected

- Both original reviewer reports and the verification prompt.
- `tasks/bill-comparison-parse-speed/{spec.md,decisions.md,tasks.json,equivalence-dump.php}`.
- Full `e9b6e703..HEAD` diff and repository status.
- `laravel/app/Services/CanonicalPricing/Support/{CalendarDays.php,PhaseTimelineBuilder.php}` (relevant cache/build code).
- `laravel/tests/Unit/CanonicalPricing/{CalendarDaysTest.php,TimelineFractionReuseTest.php}`.
- Root project context and relevant sections of `CanonicalPricing/`, `CanonicalPricing/Support/`, `ContractStatistics/`, `Caching/`, `PriceForecasting/`, `RetailPremium/` and `ContractCard/AGENTS.md`. `/AGENTS.md` does not exist; repository-root instructions were supplied in context.
