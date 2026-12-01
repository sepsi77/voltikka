# Review actions — 2026-12-01T17-57
Verdict after fixes: ACCEPT

## Fixed
| Finding(s) | Commit or local change | Change (one line) |
|---|---|---|
| TST-001 | b4571946 | Cold build asserts some anniversary calls, reuse asserts none, no exact count. |
| TST-002 | b4571946 | Tests for exact-start identity (time, microseconds, timezone, repeated DST offset) and for eviction beyond 64 entries. |
| TST-003 | b4571946 | Dump passes 10,000 kWh to `outcomesForContractsAtConsumptions()`; before/after identical at 53,894,735 bytes. |
| PRC note 1 | b4571946 | `CalendarDays` falls back to Carbon before 1971. |
| PRC note 2 | b4571946 | Window-calendar key includes the UTC offset. |

## Not done
| Finding(s) | Sev/Lik | Disposition | Reason | Decided by |
|---|---|---|---|---|
| (none) | | | Every finding of the round was fixed. | |

## Still owed
| Item | Owner / next step |
|---|---|
| S7: production timing after deploy | Manager, after the user approves merge and deploy |

## Codification
Nothing missing from the written rules; the cache identity, bound and reason are in `laravel/app/Services/CanonicalPricing/Support/AGENTS.md`.
