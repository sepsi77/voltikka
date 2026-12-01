# Bill comparison fixed cost — spec review 2026-12-01T17-57
Initial range: ecb92c19..e9b6e703 · Reviewers run: refactor, laravel, pricing, test (Pi, openai-codex/gpt-6.1-sol) · Skipped: platform (no ops, schedule, config or deploy change), frontend (no view, CSS, JS or Livewire state change), copy (no public text)
Verification range: e9b6e703..b4571946 (test-reviewer, pricing-reviewer)
Final assessed HEAD: b4571946
Later source changes: none.

## Spec items
- S1. Timeline building computes window-start-only calendar facts once per exact start; midnight day counts use integer arithmetic.
- S2. Comparison outputs and annual pricing outcomes stay byte-identical.
- S3. CalendarDays::between() equals Carbon diffInDays(); other pairs use Carbon.
- S4. The cache is bounded and keyed by the exact window start.
- S5 (D1). Equivalence dump byte-identical before and after.
- S6 (D2). Full Laravel suite passes.
- S7 (D3). Production comparison clearly below ~7 s.

## Verdict: ACCEPT
No spec item fails and no pricing or correctness finding was raised. Two blocking test findings (TST-002 cache coverage, TST-003 10,000-kWh lane) and the pricing reviewer's two contract limits are fixed and verified.

## Spec rollup
7 items: ✅ 5 · ⚠️ 0 · ❌ 0 · ➖ 2

| Item | State | Reason |
|---|---|---|
| S1 | ✅ | Bounded window-calendar cache; `elapsedMonth()` shares it. |
| S2 | ✅ | 53,894,735-byte dumps identical against merge-base code; pricing reviewer found no changed reachable arithmetic. |
| S3 | ✅ | 2.2 M-pair probe; early years and non-midnight pairs use Carbon. |
| S4 | ✅ | 64 entries; key includes microseconds, timezone and offset; tests cover identity and eviction. |
| S5 | ✅ | Includes 10,000 kWh on both annual paths. |
| S6 | ➖ | Delivery gate, checked outside the review (decisions.md). |
| S7 | ➖ | Post-deploy check. |

## Blocking findings
| ID(s) | Title | Sev/Lik | Spec rule | Owner |
|---|---|---|---|---|
| TST-002 | Cache bound and exact-start identity untested | Medium/Medium | S4 | Manager (fixed) |
| TST-003 | Dump omitted 10,000 kWh on the multi-consumption path | Medium/Low | S2, S5 | Manager (fixed) |

## Non-blocking findings
| ID(s) | Title | Sev/Lik | Class |
|---|---|---|---|
| TST-001 | Exact 13-call assertion | Low/Medium | normal (fixed) |
| PRC note 1 | `gmmktime()` remaps years 0–100 | contract limit, no public impact | fixed |
| PRC note 2 | Key omitted UTC offset (repeated DST wall time) | contract limit, no public impact | fixed |

## Verified
- Refactor: no parallel system; cache owned by the existing builder; context documented in `CanonicalPricing/Support/AGENTS.md`.
- Laravel: bounded static state is safe in queue workers and FrankenPHP ZTS threads; no migration, writer, schedule or default change.
- Pricing: no VAT, Spot, phase-selection, fraction-order, annual-method or cache-payload change; no schema bump or history rebuild needed.
