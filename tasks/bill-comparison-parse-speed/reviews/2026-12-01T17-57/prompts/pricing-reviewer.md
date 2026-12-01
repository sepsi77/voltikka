Review the implementation of tasks/bill-comparison-parse-speed/spec.md against that spec. Read-only: do not
edit source, commit, or write anything except your report.
Range: ecb92c196b144daa8ad641d92853134a58a5487d..e9b6e703, plus these local changes: none. Other local
changes in the checkout are out of scope.
Spec items:
S1. Phase timeline building avoids repeated Carbon arithmetic: window-start-only calendar facts (anniversaries, billing-month day counts, calendar-month starts) are computed once per exact window start, and midnight day counts use integer arithmetic.
S2. No result changes: comparison outputs and annual pricing outcomes stay byte-identical (bill rows on both surfaces, serialized annual outcomes of every active contract through metricsForContracts() and outcomesForContractsAtConsumptions()).
S3. CalendarDays::between() equals Carbon diffInDays() for every input; non-midnight and mixed-timezone pairs use Carbon itself.
S4. Any cache is bounded and keyed by the exact window start value, so a long-running worker cannot grow it without limit or mix two starts.
S5 (D1). equivalence-dump.php output byte-identical before and after on the local production copy.
S6 (D2). The full Laravel suite passes.
S7 (D3). On production, a bill comparison costs clearly less than the ~7 s measured on deploy-000042.
Read spec.md, decisions.md, tasks.json and earlier reviews/ for context. Do not reopen
recorded trade-offs without new evidence. Report concrete wrong, stale, misleading or
unsafe results even when a decision permits them. Cite the decision; a fix that reverses
an explicit user ruling needs user authorization.
Tests: do not run tests.
Focus: Every changed public number: the timeline builder feeds annual pricing for listings, statistics, company pages and bill comparison. Check exact equivalence of CalendarDays against Carbon diffInDays (sign, DST, month ends, leap years, non-midnight, mixed timezones, mutable Carbon), of rawFormat('t'|'n') against daysInMonth/month, and of cached anniversaries against per-call addMonthsNoOverflow (including non-midnight window starts reaching elapsedMonth). Check that the cache key cannot mix two different window starts (timezone type, microseconds).
Write your report to tasks/bill-comparison-parse-speed/reviews/2026-12-01T17-57/pricing-reviewer.md, using the report layout
in your agent definition. Give every finding: an ID <PREFIX>-NNN, Severity, Likelihood,
Class (blocking | normal | backlog), the spec rule it violates (or "none"), path:line
evidence, a user-impact scenario, and a fix with its blast radius. If you have no findings,
say "Findings: none". Reply with the path, finding count and a 3-line summary.
