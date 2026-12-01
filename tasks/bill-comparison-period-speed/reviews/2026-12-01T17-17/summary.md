# Bill comparison period speed — spec review 2026-12-01T17-17
Initial range: 9390d2d1..84e1aace · Reviewers run: refactor, laravel, pricing, test (all Pi, openai-codex/gpt-6.1-sol) · Skipped: platform (no ops, schedule, config or deploy change), frontend (no view, CSS, JS or Livewire state change), copy (no public text)
Verification range: 84e1aace..54c0dfc7 (test-reviewer)
Final assessed HEAD: 54c0dfc7
Later source changes: `laravel/tests/Feature/BillComparisonCanonicalPricingTest.php` (TST-002 remainder: the DST Spot test now also covers the next Helsinki day at 100 c/kWh). Manager verification: test passes; a mutation that fills gaps from the period mean fails it (277.50 vs 272.93), and a mutation that groups gaps by UTC date fails the single-day form. Test-only change.

## Spec items
- S1. Exact-period pricing iterates integer UTC hour timestamps; Helsinki hour, month and date only where a rule needs them.
- S2. No result changes on compare() and periodRowsForContracts() across audiences, Spot gap fill, pre-2024-09 delivery, Time, Season, with and without the hourly profile.
- S3. The comparison period is not limited further (user decision 2026-12-01).
- S4. The invalid hourly-weight error still names the first bad hour in UTC ISO 8601.
- S5 (D1). Equivalence dump byte-identical over eight cases.
- S6 (D2). 12-month comparison of both surfaces under 5 s locally.
- S7 (D3). Full Laravel suite passes.
- S8 (D4). After deploy, a 12-month comparison on production finishes without a timeout.

## Verdict: ACCEPT
No spec item fails and no correctness or pricing finding was raised. The one blocking test finding (TST-002) is fixed and its remaining gap was closed after the verification pass.

## Spec rollup
8 items: ✅ 6 · ⚠️ 0 · ❌ 0 · ➖ 2

| Item | State | Reason |
|---|---|---|
| S1 | ✅ | All converted sites use integer keys (laravel, pricing reviewers). |
| S2 | ✅ | Byte-identical 6,763,978-byte dumps; pricing reviewer's independent DST, 8,760-hour and VAT-boundary probes matched; new DST tests. |
| S3 | ✅ | 12-month guard unchanged. |
| S4 | ✅ | Assertion pins the UTC hour. |
| S5 | ✅ | Recorded in decisions.md. |
| S6 | ✅ | 35.2 s → 3.9 s (profile case 5.9 s; no public surface passes a profile). |
| S7 | ➖ | Delivery gate, checked outside the review: see decisions.md. |
| S8 | ➖ | Post-deploy check. |

## Blocking findings
| ID(s) | Title | Sev/Lik | Spec rule | Owner |
|---|---|---|---|---|
| TST-002 | No DST regression test for converted paths | Medium/Medium | S2 | Manager (fixed) |

## Non-blocking findings
| ID(s) | Title | Sev/Lik | Class |
|---|---|---|---|
| TST-001 | Assertion pinned the whole exception sentence | Low/Medium | normal (fixed) |

## Verified
- Refactor: no parallel path, no residue; context note placed in CanonicalPricing/AGENTS.md.
- Laravel: no migration, writer, cache, Livewire state or default change; both service entry points reach the same calculator.
- Pricing: no arithmetic or accumulation-order change; no cache schema bump or history rebuild needed (uncached exact-period optimisation, not a method change).
