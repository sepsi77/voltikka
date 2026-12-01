# Review actions — 2026-12-01T17-17
Verdict after fixes: ACCEPT

## Fixed
| Finding(s) | Commit or local change | Change (one line) |
|---|---|---|
| TST-001 | 54c0dfc7 | The invalid-weight assertion matches only the UTC hour. |
| TST-002 | 54c0dfc7 + next commit | DST Spot test (23 and 25-hour days, distinct hourly prices, a gap, and a next day at 100 c/kWh) and a DST hourly-profile Time test on both repeated 03:00 hours. |

## Not done
| Finding(s) | Sev/Lik | Disposition | Reason | Decided by |
|---|---|---|---|---|
| TST-002 (part: DST Season case, DST through the Livewire surfaces) | Low/Low | ignore | Season classifies by Helsinki month, which a DST day cannot change; the three surfaces share the one calculator path and `test_all_three_surfaces_use_the_same_corrected_canonical_period_cost` already covers their wiring. | agent under delegated authority |

## Still owed
| Item | Owner / next step |
|---|---|
| S8: a 12-month comparison on production after deploy | Manager, after deploy |

## Codification
Nothing missing from the written rules. The per-hour Carbon rule is written in `laravel/app/Services/CanonicalPricing/AGENTS.md` and in the `segmentHourStarts()` docblock.
