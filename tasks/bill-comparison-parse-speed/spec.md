# Bill comparison fixed cost (TaskBuddy VOL-46)

## Problem

After the period-speed fix (`tasks/bill-comparison-period-speed/`, deploy-000042) every bill comparison on production still took about 7 s, independent of the bill period. An Excimer profile of one comparison in the production web container (2026-12-01) put 74% of the CPU in `PhaseTimelineBuilder::build()`, mostly Carbon date arithmetic: `WindowSegment::__construct` alone was 47% and `diffInDays` 60% inclusive. The queries were only 0.4 s. The builder is shared with annual pricing (listings, statistics, company pages).

## Requirements

- S1. Phase timeline building avoids repeated Carbon arithmetic: window-start-only calendar facts (anniversaries, billing-month day counts, calendar-month starts) are computed once per exact window start, and midnight day counts use integer arithmetic.
- S2. No result changes: comparison outputs and annual pricing outcomes stay byte-identical (bill rows on both surfaces, and serialized annual outcomes of every active contract through `metricsForContracts()` and `outcomesForContractsAtConsumptions()`).
- S3. `CalendarDays::between()` equals Carbon's `diffInDays()` for every input; non-midnight and mixed-timezone pairs use Carbon itself.
- S4. Any cache is bounded and keyed by the exact window start value, so a long-running worker cannot grow it without limit or mix two starts.

## Done when

- D1. `equivalence-dump.php` output is byte-identical before and after (8 bill cases plus annual outcomes of all 373 active contracts at 2,000/5,000/10,000/18,000 kWh for today and 2026-09-01) on the local production copy.
- D2. The full Laravel suite passes.
- D3. On production, a bill comparison costs clearly less than the ~7 s measured on deploy-000042 (same read-only tinker timing).
