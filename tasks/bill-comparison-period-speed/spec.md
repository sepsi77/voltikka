# Bill comparison period pricing speed

## Problem

On 2026-12-01 one visitor's comparisons on `/maksatko-liikaa` hit PHP's 30-second limit 16 times in four minutes (Sentry VOLTIKKA-3K, -34, -27, -5S and others; every frame inside Carbon). Comparison time grew with the bill period: locally 3.4 s for one month, 12.5 s for ten months, and over 30 s for a 12-month bill on production. The 12-month cap stays (`CanonicalContractPriceCalculator::calculatePeriod()`), and a yearly bill is a normal input.

Cause: exact-period pricing built one `CarbonImmutable` per hour, per segment, for the actual and normal-price passes, for every contract (about 4 million objects for a 12-month bill over about 250 contracts), plus one `->utc()` copy per hour per contract in the Spot map.

## Requirements

- S1. Exact-period pricing iterates integer UTC hour timestamps, not Carbon objects. Helsinki hour, month and date are derived only where a rule needs them.
- S2. No result changes: every comparison output stays byte-identical, on both `compare()` and `periodRowsForContracts()`, for both audiences (VAT included and excluded), Spot gap fill, pre-2024-09 delivery, Time and Season, with and without the hourly consumption profile.
- S3. The comparison period is not limited further (user decision 2026-12-01: keep up to 12 months).
- S4. The invalid hourly-weight error still names the first bad hour in UTC ISO 8601.

## Done when

- D1. `equivalence-dump.php` output is byte-identical before and after the change over its eight cases (1, 10 and 12 months, a month-straddling period, partial Spot history, pre-VAT-change delivery, and 1 and 12 months with an hourly profile), on the local production copy.
- D2. A 12-month comparison of both surfaces together takes under 5 s locally (it took 35 s).
- D3. The full Laravel suite passes.
- D4. After deploy, a 12-month comparison on production finishes without a timeout.

Out of scope: the ~1.7 s per-request contract parse (TaskBuddy VOL-46).
