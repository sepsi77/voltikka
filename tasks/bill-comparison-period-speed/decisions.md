# Decisions

## 2026-12-01

- Fix the cause, not the input. The user asked about limiting the period to one month. Rejected: it rejects real bills (periods crossing a month boundary, bills every two or three months, annual reconciliation bills), gives a noisier Spot-versus-fixed answer, and leaves the slow loop in place (1.4 s of a 1-month comparison). The user approved fixing the loop and keeping the 12-month cap.
- Integer UTC timestamps are exact: UTC hours are always 3,600 s apart, so `range(start, end - 1, 3600)` equals stepping a UTC Carbon value by `addHour()`. Helsinki lookups use native `DateTimeImmutable`, which gives the same wall-clock hour, month and date as Carbon `setTimezone()`.
- Evidence: `equivalence-dump.php` (run with `EQ_OUT=<file>` through `php artisan tinker --execute`, time frozen at 2026-11-07 12:00 UTC, local production copy of 2026-11-07). Before and after outputs (6,763,978 bytes each) were byte-identical. Timings for both surfaces together: 12 months 35.2 s → 3.9 s; 12 months with profile 47.6 s → 5.9 s; 1 month 6.5 s → 3.5 s.
- The remaining per-request cost is mostly the contract parse and anchor queries (~1.7 s locally), tracked as TaskBuddy VOL-46.
- Full suite (worktree, after `npm run build`): 3,438 passed, 2 failed. The two failures are `SyncProductionDatabaseCommandTest` cases that need the checkout's own `laravel/database/database.sqlite`, which this worktree does not have; the same test class passes 9/9 in the main checkout. A first run without the Vite build also failed 39 page tests on "Vite manifest not found"; they pass after the build.
- Spec review 2026-12-01T17-17: ACCEPT. Refactor, Laravel and pricing reviewers clean. Test reviewer TST-001 (fixed) and TST-002 (DST coverage; fixed, extended after the verification pass so a period-mean fallback fails the test). See `reviews/2026-12-01T17-17/`.
- `pi-pr-review` skipped: the spec review already ran four independent GPT reviewers over the whole one-file change.
- PR #47 external review, round 1 on d639ff9d: CodeRabbit no actionable comments (no review object; walkthrough "No actionable comments"); Greptile Plus, confidence 5/5, no findings. Clean in one round; nothing to fix.
- Merged as PR #47 (merge commit 2a7d5a91) and deployed `deploy-000042-2a7d5a910410` to both roles on 2026-12-01 17:38 Helsinki (rollback tag `deploy-000041-9390d2d13588`; PHP 8.4.28 in both). `/up` 200.
- Production check (S8/D4): read-only tinker timing in the web container, `compare()` only: 12 months 6.6–7.1 s, 1 month 7.4–8.8 s. A real 12-month comparison on the live page (1.12.2025–30.11.2026, 6,000 kWh, 780 €) rendered its result without error; browser round trips were 14.6 s for the first (cold) request and 7.5 s later. Period length no longer drives the cost.
- Production has a fixed ~7 s per comparison: `parseAndResolveAnchors()` takes 4.7 s, of which queries are 0.4 s, so it is PHP CPU. Tracked in TaskBuddy VOL-46 (priority raised to medium; indexes will not help).
