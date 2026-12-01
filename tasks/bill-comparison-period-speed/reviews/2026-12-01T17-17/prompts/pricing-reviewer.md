Review the implementation of tasks/bill-comparison-period-speed/spec.md against that spec. Read-only: do not
edit source, commit, or write anything except your report.
Range: 9390d2d135881ba4664a846011de82455ac207f2..84e1aace, plus these local changes: none. Other local
changes in the checkout are out of scope.
Spec items:
S1. Exact-period pricing iterates integer UTC hour timestamps, not Carbon objects; Helsinki hour, month and date are derived only where a rule needs them.
S2. No result changes: every comparison output stays byte-identical on compare() and periodRowsForContracts(), for both audiences (VAT incl./excl.), Spot gap fill, pre-2024-09 delivery, Time and Season, with and without the hourly consumption profile.
S3. The comparison period is not limited further (user decision 2026-12-01: keep up to 12 months).
S4. The invalid hourly-weight error still names the first bad hour in UTC ISO 8601.
S5 (D1). equivalence-dump.php output byte-identical before/after over its eight cases on the local production copy.
S6 (D2). A 12-month comparison of both surfaces together takes under 5 s locally (was 35 s).
S7 (D3). The full Laravel suite passes.
S8 (D4). After deploy, a 12-month comparison on production finishes without a timeout.
Read spec.md, decisions.md, tasks.json and earlier reviews/ for context. Do not reopen
recorded trade-offs without new evidence. Report concrete wrong, stale, misleading or
unsafe results even when a decision permits them. Cite the decision; a fix that reverses
an explicit user ruling needs user authorization.
Tests: do not run tests.
Focus: Every changed public number: canonical pricing as source of truth, VAT basis, missing is not zero, cache identity and schema versions, active annual method, history follows the current method, as-of evidence only, Helsinki dates. In particular check exact equivalence of every converted per-hour site (UTC hour stepping, DST transitions in Europe/Helsinki, sub-second timestamps, Helsinki date/hour/month derivation) against the replaced Carbon code.
Write your report to tasks/bill-comparison-period-speed/reviews/2026-12-01T17-17/pricing-reviewer.md, using the report layout
in your agent definition. Give every finding: an ID <PREFIX>-NNN, Severity, Likelihood,
Class (blocking | normal | backlog), the spec rule it violates (or "none"), path:line
evidence, a user-impact scenario, and a fix with its blast radius. If you have no findings,
say "Findings: none". Reply with the path, finding count and a 3-line summary.
