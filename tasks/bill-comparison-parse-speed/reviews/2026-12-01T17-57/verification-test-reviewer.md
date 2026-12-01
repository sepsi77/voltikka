# test-reviewer — bill-comparison-parse-speed verification
Range: e9b6e703..b4571946 · Result: clean (scoped fixes); acceptance limitations remain

## Finding and limitation verification
| Original item | Status | Evidence |
|---|---|---|
| TST-001 — exact thirteen-call assertion | Fixed | `laravel/tests/Unit/CanonicalPricing/TimelineFractionReuseTest.php:164-169` captures a positive cold count and checks that reuse adds no calls, without requiring thirteen. Output equality and zero midnight Carbon-diff checks remain. |
| TST-002 — cache identity and bound coverage | Fixed | `TimelineFractionReuseTest.php:176-214`: real public `anniversaries()` calls interleave/revisit starts differing in time, microseconds, timezone and repeated-DST offset; expected dates use independent Carbon no-overflow arithmetic. The eviction test exceeds the documented 64-entry capacity, detects recomputation and checks returned dates. Removing the bound or dropping identity fields would fail these tests. Both ordinary and randomized test order pass. |
| TST-003 — missing multi-consumption 10,000-kWh lane | Fixed | `tasks/bill-comparison-parse-speed/equivalence-dump.php:53` now requests all four required consumptions. `decisions.md:10` records expanded before/after byte equality against merge-base: 53,894,735 bytes. Accepted as recorded evidence, not independently rerun here. |
| Pricing limitation — early-year Carbon mismatch | Fixed | `laravel/app/Services/CanonicalPricing/Support/CalendarDays.php:23-33` falls back to Carbon if either year precedes 1971. `CalendarDaysTest.php:36-44` includes the exact year-100 leap-boundary counterexample and a pre-1971 pair, in both directions. |
| Pricing limitation — autumn repeated-time collision | Fixed | `laravel/app/Services/CanonicalPricing/Support/PhaseTimelineBuilder.php:126-127` includes UTC offset in the exact-start key. `TimelineFractionReuseTest.php:184-194` tests both Helsinki 03:30 instants, then revisits them. |
| S6 / D2 — full-suite acceptance | Partly fixed | `decisions.md:11` now records 3,440 passes and two known worktree failures on e9b6e703, with 9/9 relevant tests in the main checkout. This explains the limitation but is not a clean full-suite run of b4571946; `tasks.json` still marks it in progress. Full-suite execution was outside this verification's permission. |
| S7 / D3 — production timing | Not fixed | `tasks.json` still marks production timing todo. Deployment/approval remains pending; local timing does not prove this acceptance item. No production operations performed. |

## Spec checklist
| # | Spec item | Test(s) / evidence | Verdict | Notes |
|---|---|---|---|---|
| S1 | Reuse calendar facts and integer midnight durations | `TimelineFractionReuseTest`, `CalendarDaysTest` | ✅ Pass | Existing optimization assertions retained without the exact cold-call pin. |
| S2 | Identical bill and annual outputs | Expanded `equivalence-dump.php`; `decisions.md:10` | ✅ Pass | Recorded full matrix parity accepted; no independent production-copy replay. |
| S3 | Carbon-compatible day differences | `CalendarDaysTest` | ✅ Pass | Reported early-year counterexample now covered and corrected; tests remain sampled evidence, not exhaustive universal proof. |
| S4 | Bounded, exact-start cache | `test_window_calendars_keep_exact_start_identity`, `test_window_calendar_cache_stays_bounded` | ✅ Pass | Actual helper outputs, no internal service mocks. |
| S5 / D1 | Required equivalence matrix | Expanded dump and recorded 53,894,735-byte parity | ✅ Pass | Both annual APIs now include 10,000 kWh. |
| S6 / D2 | Full suite passes | Recorded prior-head run | ⚠️ Partial | Known worktree failures; final-head full suite not established. |
| S7 / D3 | Production improvement | Pending production timing | ⚠️ Partial | Requires separately approved deployment and timing. |

## Findings
Findings: none

No new over-specified assertion or pricing regression found in the scoped fixes. Recompute instrumentation tests the explicitly required cache bound/reuse, not an incidental fixed operation count. The two production changes only route early dates to the original Carbon calculation and distinguish previously colliding non-midnight starts; they leave ordinary midnight pricing arithmetic unchanged. Expanded recorded equivalence supports unchanged published results. No cache schema or annual-method change is introduced.

## Tests run
- `cd laravel && php artisan test --filter='CalendarDaysTest|TimelineFractionReuseTest'` — 9 passed, 60,724 assertions, 1.02 s.
- `cd laravel && php artisan test --filter='CalendarDaysTest|TimelineFractionReuseTest' --order-by=random` — 9 passed, 60,724 assertions, 0.95 s; seed 1796140971.
- `git diff --check e9b6e703..HEAD` — clean.

These pure unit tests use no network or database. No full suite, equivalence dump, production commands, or unrelated tests run.

## Files inspected
- Root `AGENTS.md` (provided context); `/AGENTS.md` absent.
- `laravel/AGENTS.md` including Test isolation; service/CanonicalPricing parent context loaded by file reads; `laravel/app/Services/CanonicalPricing/Support/AGENTS.md`.
- `tasks/AGENTS.md`.
- `tasks/bill-comparison-parse-speed/{spec.md,decisions.md,tasks.json,equivalence-dump.php}`.
- Original round `test-reviewer.md`, `pricing-reviewer.md` and verification prompt.
- `laravel/app/Services/CanonicalPricing/Support/{CalendarDays.php,PhaseTimelineBuilder.php}` (calendar/build sections).
- `laravel/tests/Unit/CanonicalPricing/{CalendarDaysTest.php,TimelineFractionReuseTest.php}`.
- Complete six-file diff e9b6e703..b4571946; unrelated local review files excluded.
