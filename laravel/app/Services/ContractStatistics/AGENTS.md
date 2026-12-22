# AGENTS.md

Context for contract-price statistics services.

## Purpose

This subtree calculates historical market statistics from actual imported contract prices, with spot contracts enriched by stored spot-price history.

Primary files:
- `ContractPriceStatisticsService.php` — creates daily per-contract snapshots and aggregate daily statistics.
- `ContractPercentileService.php` — calculates and stores card percentile thresholds; the Artisan command is only an output adapter.
- `../../Models/ContractPriceSnapshot.php` — immutable-ish per-contract daily observations.
- `../../Models/ContractPriceDailyStatistic.php` — daily aggregate min/p20/average/p80/max metrics.
- `../../Console/Commands/CalculateContractPriceStatistics.php` — current/future daily calculation, usually after `contracts:fetch`.
- `../../Console/Commands/BackfillContractPriceStatistics.php` — historical backfill from `price_components.price_date`.

## History follows the current method (policy, 2026-09-21)

When the annual-cost calculation method changes, recalculate the stored history with the new
method, so that the public series is as complete and continuous as possible. This is the default.
A method change without a history rebuild plan is incomplete work.

Reason: the public chart hides a point at each dominant-method transition. On 2026-09-21 the
`open_ended` series had gaps on Jul 23–24, Sep 12, and Sep 17. None came from missing data. They
came from a historical policy that was different from the current method, and from a current-method
release (`111a101`) with no rebuild. See `../../../../tasks/annual-statistics-history-continuity/`.

- The historical (as-of) calculation must use the same method as the current calculation.
  `ComparisonPolicy::Historical` can differ from Current only where a rule is necessary for date
  safety, or where the evidence does not exist for that date. Document each difference with its
  reason. "Historical is unchanged" is not an acceptable default when the current method changes.
- When the exact current method is not possible for a date (for example, no FI futures before
  2026-04-08), use the nearest possible rung of the same method ladder. Accept a regime transition
  only for a documented real evidence gap.
- A change that moves current annual totals needs: an as-of mode of the new rule, a preview against
  the stored active method with `contracts:rebuild-annual-cost-statistics`, and a rebuild plan in
  the same task. If a rebuild is not possible, record the reason and the resulting chart gap.
- These rules stay, because they protect evidence and do not prevent a rebuild:
  - No later seller facts, prices, current peers, or future curve evidence. V1/v2 keep strict
    immutable-source completion chronology. Approved v3 selects the newest target-validated
    interpretation of the EXACT covering source, independent of completion relative to target.
    Record retrospective provenance; missing exact-source output stays unresolved.
    A legacy NULL observation binding proves exact-source identity, not episode completion.
  - Observed evidence (`contract_price_snapshots`, `price_components`, source snapshots,
    interpretations) is never rewritten. `BackfillContractPriceStatistics` keeps `useCanonical: false`.
  - Earlier annual method rows stay as audit and rollback evidence. Write a new method version
    beside them; do not relabel old rows.
  - A production apply and an active-method switch each need explicit approval and a verified full
    backup. Deployment and cache invalidation never run a rebuild automatically; the rebuild is a
    planned, reviewed step of the release.

Statements below about the `ComparisonPolicy::Historical` path apply to retained v1/v2 behavior,
not explicit annual v3. V3 uses shared Current semantics on dated evidence. Earlier dated release
records remain evidence of those releases, not current v3 policy.

## V3 reconstruction

Production uses `annual_cost_as_of_v3`. Today's Helsinki date is never applied through the guarded
historical apply; the standard current command `contracts:calculate-price-statistics --date=<today>
--overwrite` writes it. Replacing today's snapshots and unit statistics does not preserve old
current-day provenance snapshot IDs in retained v2 financial rows or guarantee company date/contract
joins for excluded contracts. See `../../../../tasks/annual-statistics-history-continuity/production-rollout.md`
for the rollout's backup and preservation proof. No automatic rebuild is added. The config fallback
remains `annual_cost_legacy_v1`; the rebuild command and current factory default to v2. Production
activation does not change those code defaults.

The first v3 unit adds method-aware `resolveDate/resolveForDates`; defaults and other callers
remain strict v1. V3 verifies source ownership and covering observation IDs, keeps validation and
parser-v1 checks, and selects the latest target-validated exact-source output by completion time.
Completion relative to the target never changes this ordering. The earlier timely/first-later rule
created a processing seam for unchanged sources and is superseded. A tie at the selected completion
second, explicit wrong-episode binding, multiple covering sources, or invalid/missing output stays
unresolved and uses existing fallback rules. Older tied seconds do not disqualify a unique newer
valid output. No current pointer or later different source can repair missing evidence.

V3 builds input from the exact immutable payload with `analysis_date` equal to the target and the
stored registered profile. The full `ContractInterpretationValidator` checks source evidence,
prices and active/expired discount timing before selection. Invalid candidates are skipped in the
same newest-valid order. `target_evidence_rejected_interpretation_ids` and the target-validation
flag survive in evidence/result/writer provenance. Unsupported stored profiles have a separate
flag. Registered legacy profiles use retained schemas and today's pre-extension checks, not
archived validator implementations. A supplemental date guard rejects unproved calendar years
(updated 2026-10-16, see "V3 history parity" below): a calendar boundary needs an exact ISO/full
Finnish date in a validated phase citation, a cited same-year range `D.M.–D.M.YYYY`, a supported
component-scoped structured UntilDate boundary, or the cited monthly/quarterly window that contains
the observed target date (its first day stated as `D.M.`; phases may also use the following window).
Active UntilDate coverage can prove an earlier phase start for the exact target. Relative
`after_months` boundaries count from the customer's contract start, which the calculation places on
the comparison date; they make no calendar claim and are accepted like in the current writer.
A validated `analysis_date=X` citation is moved to the target only when X lies between the first
day of the covering observation and the target, so the full validator still checks the target.
Unknown boundaries add no calendar claim and retain the shared timeline behavior.
Absent schedule windows remain available to the shared cadence estimator. Unsupported proof stays
explicit as `historical_temporal_source_validation_unavailable`; no year or processing-date
assumption is invented. V5 remains excluded. This is bounded legacy support, not a general
prose-date parser.
`SourceInterpretationProvenance` records source/covering observation/interpretation IDs, optional
analysis observation ID, target date, UTC completion and retrospective/legacy-null-binding flags;
it passes from typed evidence to typed results and writer JSON only for v3 source selections.
NULL binding does not prove completion within the observation episode.
V3 inherits all v2 audience, consumption-proof, energy and uniform-monthly fallback protections.
The rebuild command permits explicit v3 preview/apply, warns about remaining release checks, and
keeps its v2 default. Writes preserve stored v1/v2 rows. Public method is v3; the current
producer selects v3 only when the configured active method explicitly equals v3. V3 dated left-censored anchors and date-local supplier/reset premiums now feed the shared
Current candidate and calculation policy. Shared estimators are unchanged. No automatic rebuild is added.

Final local evidence: `tasks/annual-statistics-history-continuity/v3-repaired-preview.md` covers
242 dates at 2,000/5,000/18,000 kWh. July's processing seam is repaired; all 11 remaining post-May
transitions have documented dated reference or membership causes. Keep strict display boundaries.
Six applies on a full 40-table disposable backup preserve protected evidence and all v1/v2 financial
rows. Endpoint dominant-method
agreement and same-input fixtures do not prove full-store current/historical amount equality or
forecast improvement. No full current-v3 database replay is claimed.

Keep 664 short-duration-proof losses explicit. The 703 temporal-proof losses of the 2026-09-21
preview are reduced by the 2026-10-16 target-date proof rules; see "V3 history parity". V5 dated
validation and older absent donors remain unsupported (dated replacement lineage exists since
2026-10-16, see "V3 history parity"). Preview must use an explicit 512 MiB limit and
one `nice -n 15` worker per date, sequentially. The 144.5 MiB measured allocated peak does not prove
128 MiB worker safety or safety for an unbounded multi-date command.

A production history apply needs a current verified full production backup and production apply
approval; an active-method switch needs its own approval. A code deploy does not authorize or
automatically run a history rebuild. Code defaults remain unchanged; production
explicitly selects v3.

Local current-writer evidence is in `tasks/annual-statistics-history-continuity/v3-current-writer.md`
(repository root). Bounded calculator tests share exact selected source data, target, full tariff,
anchors and dated donors for supplier premium, reset premium, Hybrid and Fixed6. They prove
same-input calculation parity, not equality between unequal current and historical evidence stores.
Partial parser fixtures mock full source validation; separate exact-source tests retain that proof.

## V3 history parity with the current writer

Requirement: the historical v3 path must give the current writer's result on the same date, except
for a documented date-safety reason. Before this unit, a preview of 2026-10-06 differed by up to
EUR 295 in segment medians. Read-only tool and full report: `../../../../tasks/annual-v3-history-parity/`.

Fixes (v3 only; v1/v2, the current writer and code defaults are unchanged):
- Anchors: `HistoricalPriceEpisodeResolver` v3 follows `CurrentPriceEpisodeResolver` (see the
  resolver bullet in "Versioned annual-cost persistence foundation"). The old per-day snapshot and
  component events made 2026-10-01 (no snapshots) an evidence break for every contract, and dedicated
  backcast output with a different mechanism broke pre-source runs. Both gave the forward-curve shift
  instead of the comparable premium.
- Target validation: the year proofs in "V3 reconstruction" above. The current writer prices these
  validated interpretations; the old guard sent 22 quarterly/reset/promotion contracts to relational
  hold-flat or exclusion.

Dated replacement lineage (user decision 2026-10-16; explicit exception to "no current pointers"):
- History uses the same shared lineage API as the current writer
  (`ElectricityContract::getReplacementLineageIdsByContractIds()` / `getLineageIdentitiesByContractIds()`)
  for anchors (carriers) and premium identities (lineage keys). The v3 path passes the target date:
  a link counts only when `electricity_contracts.replaced_by_linked_on` is on or before the target.
  A null date is not trusted in history. The current writer calls without a date (all links count).
- Reason: `replaced_by_contract_id` is a current pointer. Without a date, a link made later would let
  history use a predecessor on a day when the current writer could not. Every other rule stays: each
  piece of evidence that a carrier supplies is still dated on or before the target; no later seller
  facts or prices and no future curves.
- `replaced_by_linked_on` is a Europe/Helsinki calendar date. `ContractReplacementLinker` writes the
  Helsinki date of a new link and never changes an existing link or its date. Migration
  `2026_10_16_000001` derives existing dates as max(successor first seen, predecessor last seen)
  + 1 day; see `../ContractReplacement/AGENTS.md` for the reason and the production-copy counts.
- Flag `historical_trusted_replacement_lineage` replaces `historical_exact_contract_only` on v3 anchors.

Remaining, documented differences on 2026-09-22..2026-10-15 (2026-10-01 has no stored rows;
2026-10-07 stored rows are the incomplete-futures day): only 2026-10-02.
- EEX rows for trade dates 1.10 and 2.10 arrived on 3.10. History uses the market vintage by trade
  date (before the target); the writer had only older rows. Spot/reset/forward shift move EUR 5 to 7
  at 5,000 kWh.
- One contract (Kokkola Vuodenaika Uusiutuva): its observed Q3 interpretation ends 2026-09-30; full
  target validation rejects a phase that ended before the target date.
All other 21 dates match the stored current-writer rows exactly (16,115 pairs).

Older history moves; the exact re-apply date list and numbers are in the task folder. A rebuild of
those dates is required by "History follows the current method".

## V3 dated premium integration

`AsOfPremiumEvidenceAdapter` prepares supplier and reset candidates with the shared consumption-free
Current helpers. It receives the already loaded exact-date v3 evidence universe and resolves all
supplier anchors in one batch with `HistoricalPriceEpisodeResolver`. The result is reused for all
three consumptions and discarded after that date. The shared market provider memoizes dated curves;
there is no new persistent premium store or cache, and no current contract/company lookup. Lineage
identities come from the dated shared lineage API (links dated on or before the target).

Validated dedicated episodes are eligible before immutable coverage (including Apr 8–Jul 22).
Retrospective exact-source completion is processing provenance, not the donor observation date.
Supplier spreads use every normalized bucket minus its audience-matched month reference strictly
before the episode start. Reset spreads use the matching month/quarter reference strictly before
min(period start, target). Trades must also be strictly before target; non-finite or absent references
produce no donor, never zero. Reference trade dates must be exact ISO calendar dates: parse with
`!Y-m-d`, require an exact round trip, and reject malformed, relative, overflow and NUL values.
`InvalidArgumentException`/`ValueError` skip only the bad donor and preserve valid alternatives.
Do not use permissive `Carbon::parse()` for premium reference dates.
`ForwardPremiumResolver` owns family/VAT/cadence compatibility,
own dated-lineage evidence, company then company-balanced market selection, and clone deduplication.
Hybrid base families stay separate. Current estimator guards, reset flag, short-term rules, known
phases and fees are unchanged. Spot/seasonal/EEX inputs retain their explicit dated bounds.

Private result `source_evidence_ids.supplied_premium_observations` retains supplied observation
identity, source/interpretation/episode IDs, completion provenance, anchor flags and reference facts.
It describes supplied evidence; a valid own reference can still win in the estimator. It is not a
public calculated-cost payload. Current-pointer source validation is never called. V3 reuses the
full interpretation validator and input builder with exact historical payload/target context.
The pure `CurrentSourcePromotionEvidence::campaignRatesFromPayload` extractor is also shared: immutable v3 input
uses its exact selected historical payload. Malformed/missing selected payload proof fails closed.
Dedicated v4 evidence retains exact component/discount manifest proof, not later seller prose.
Schema-v5/known-rule selected output fails closed with
`historical_energy_rule_source_validation_unavailable`; rule parsing stays disabled. Full dated V5
validation and normal-map evidence are NOT implemented.

Remaining bounds: only exact-date donors are loaded (no older absent donor carry-forward); lineage
uses only links dated on or before the target. Missing identity,
missing full Time/Season proof, missing exact-source output, and genuine pre-Apr-8 FI reference gaps
stay unresolved or use the shared fallback ladder. The bounded local continuity acceptance above
does not remove these limits or authorize production release.

## Dated snapshot repair (2026-10-23, local)

`contracts:repair-statistics-date --date=D` (`HistoricalSnapshotRepair`) adds the canonical snapshots
that the current writer missed on one past date. Reason: on 2026-10-22 failed interpretations (HTTP 401)
left out about 39 contracts, and the v3 rebuild cannot add a contract without a snapshot
(`missing_historical_snapshot_identity`). See `../../../../tasks/statistics-date-repair-2026-10-22/`.

- Candidates: one exact covering source observation on D, no snapshot on D, dated audience not Company.
  A contract is added only when v3 selects a target-validated interpretation of that exact source.
  A contract without a snapshot on D-1 also needs `canPublishSourcePricing()`, because a new contract
  activates only then.
- Identity comes from dated evidence only: `ContractImporter::sourceAttributes()` of the immutable payload,
  then `ContractInterpretationPublisher::publicationAttributes()` of the selected output, the same rules as
  a real import and publication. Known limit: a classification field that an earlier interpretation
  published, and the selected output does not, takes the source value instead of the retained one.
- Numbers come from the v3 calculator outcomes of D (`AsOfAnnualCostResult::$outcome`) through the
  current writer's own `ContractPriceStatisticsService::canonicalSnapshot()`. The calculator receives the
  dated identity rows (`identityRows`, v3 only) for contracts without a snapshot.
- Apply adds the snapshots, rebuilds the unit and legacy aggregates of D, and replaces the v3 annual rows
  of D from the complete date, in one transaction. Existing snapshots and other dates are not changed.
  Apply then rebuilds the seller-set index rows of D with `SellerSetEnergyPriceIndexService::writeForDate()`,
  which reads rates and segments from D's snapshots and only eligibility and family from the contract row.
  `contractFieldDrift()` guards this: when any snapshot's pricing model, contract type or metering differs
  from its contract row, the index step is skipped and the stored rows stay. National availability and
  audience are not in a snapshot, so they come from the contract row (the same assumption as the historical
  index path). `writeHistoricalForDate()` is not used: v1 selection and dates only to 2026-08-11.
- Default is a dry run that rolls back and prints median changes. `--compare-existing` rebuilds existing
  snapshots of D from dated evidence and reports differences; use it on a complete date first.
- Only dates before today and only active method v3. A production apply needs a verified full backup and
  explicit approval.

## Withdrawing rows from conflicting sources (2026-12-01)

`contracts:withdraw-conflicting-statistics --from=D [--to=D2] [--apply]`
(`ConflictingSourceStatisticsWithdrawal`) applies the rule "conflicting or ambiguous prices are never
published" (user decision 2026-12-01, `../ContractInterpretation/SourcePriceConflicts`) to stored history.
Dry run by default; each date rolls back.

- Selection per date: a contract with a snapshot on D whose covering source observation on D has
  same-type rows at different non-zero prices.
- Apply per date, in one transaction: delete those snapshots and their active-method annual rows, rebuild
  the unit and legacy aggregates from the remaining snapshots (`recalculateDailyStatistics`), rebuild the
  active-method aggregates from the remaining stored rows (`AnnualCostStatisticsWriter::rebuildAggregatesFromStoredRows`),
  and rebuild the seller-set index on a canonical date when `contractFieldDrift()` is empty. The index
  writer reads only canonical snapshots, so an observed-basis date (2026-07-23..07-26) keeps its index.
  `--to` must be before today and is checked before any date is written; use
  `contracts:calculate-price-statistics --overwrite` for today.
- **Why not `contracts:repair-statistics-date` or a v3 rebuild:** both recalculate the whole date, and the
  historical rebuild does not reproduce every row the current writer stored. On 2026-10-02..11-30 it moved
  about 18 unrelated contracts per date, by up to about 800 €. The withdrawal changes nothing but the
  selected rows and the aggregates built from them.
- `rebuildAggregatesFromStoredRows` shares the aggregate builder with `write()`. Stored rows are the
  available contributors; each group keeps the existing aggregate's `unavailable_reasons`. On the
  2026-12-01 production snapshot it reproduced all 313 v3 dates within 0.0002 € (stored annual costs
  have four decimals, so a percentile can move in the last digit).
- Retained rows of other annual methods (v1/v2 up to 2026-09-11) are never changed. A withdrawn
  contract's retained v1/v2 row then has no snapshot join on that date; v1/v2 serve only a dated rollback.
- Local run on the 2026-12-01 production snapshot, 2026-07-23..11-30: 130 dates, 935 snapshots and
  2,802 v3 rows withdrawn, no other row changed. The index was skipped on 2026-07-27 and 2026-07-28
  (contract drift), so those two dates keep their old index values. (The first local run also wiped
  the index on the four observed-basis dates; Greptile caught it on PR #53 and the guard above fixes it.)

## Optional import transaction fence

`calculateForDate()` accepts an optional `transactionFence` callable. It runs inside the existing date transaction before any statistics read/delete/rebuild. General and historical callers default to null and retain their behavior. Full and deferred post-import callers use it to lock the same-date contract freshness row through commit. Scoped callers lock that row if it exists but never create global readiness. An absent-key locking read remains inside the existing statistics transaction; InnoDB's default REPEATABLE READ gap lock serializes a concurrent full-start insertion. No guarantee for another isolation level is inferred from SQLite tests. Deferred callers validate current UUID, claim token/lease, date, exact manifest and active IDs from fresh database rows. This prevents an expired old execution from deleting statistics written by a newer ready import. The finite outer cache lock is only an execution optimization, not the ordering proof. No new transaction wraps a cache build or publisher. See `../ContractImport/AGENTS.md`.

## Versioned annual-cost persistence foundation

- `contract_price_annual_costs` stores one annual-only row per date, contract, consumption, and
  method. It is separate from `contract_price_snapshots` so a historical method can be rebuilt
  without copying or rewriting observed unit-price facts.
- `AnnualCostMethodVersion` defines `annual_cost_legacy_v1`, `annual_cost_as_of_v1`, and
  `annual_cost_as_of_v2`, and `annual_cost_as_of_v3`; `isAsOf()` accepts all three AsOf versions. `AnnualCostCalculationBasis`
  distinguishes observed relational input from a canonical outcome. V1 remains retained at 2026-09-11 with its snapshot joins preserved; historical
  snapshots and price components are unchanged. See
  `../../../../tasks/annual-statistics-v2-rollout/apply-results.md` for the v2 apply proof.
  Current canonical collection writes v2 unless the configured active method is explicitly v3.
  Legacy/v1 configuration still writes v2, never retired v1. Every public annual reader selects the active method.
  Retained v1 remains dated history for a separately approved rollback.
- Daily aggregate application writes carry a non-null `method_version`, but the database column stays
  nullable so an application rollback can still write the old shape. Existing annual rows are always
  backfilled as legacy and existing unit metrics as `unit_statistics_v1`, including on a migration
  retry. The method-aware unique identity lets annual versions coexist. Because `consumption_kwh` is
  nullable, MySQL and SQLite unique keys still permit duplicate unit identities with NULL consumption;
  a rolled-back application can also write a NULL method. The migration reports existing duplicates
  before replacing the key, and date-scoped application
  writers delete and rebuild their identities on rerun. `basis_counts` and the annual table's
  `provenance` preserve typed JSON evidence summaries for later writers.
- The current Eloquent daily producer gets its unchanged behavior from the model creation default:
  annual rows use the legacy method and all other metrics use the unit method. Future versioned
  writers must set their method and compatibility fields explicitly.
- `AsOfSpotAssumptionsProvider` resolves one explicit Helsinki target date without look-ahead. It
  accepts only the FI rolling row whose `period_end` equals the target and whose identity
  `period_start` equals that end date, and whose three VAT-inclusive values are finite. It never
  carries an older stored level forward. The derived
  local period contains exactly 365 Helsinki dates. New `rolling_365d_local` rows use this window;
  old `rolling_365d` rows are UTC-date evidence and remain labelled `legacy_utc_dates`, never exact
  local shape. The model owns both period types and a shared newest-date/local-tie ordering rule.
  AsOf tries raw local reconstruction before accepting a legacy row. Stored `hours_count` must be
  positive and not exceed its window's expected hours. Valid partial stored and raw levels remain
  usable. At least 98% coverage permits historical day/night offsets; lower coverage uses a flat
  shape when a complete futures strip exists. The typed result records expected hours, actual hours,
  coverage ratio, window semantics, and complete/partial flags. Raw timestamps are parsed as UTC;
  duplicates, off-hour values, and non-finite prices remain invalid. Day is local 07:00-21:59 and
  night is 22:00-06:59. Missing hours never pull a later stored average, a future hourly row, or other
  future data. Its memo key is target date plus region.
- `AsOfAnnualCostCalculator` selects Current candidate/calculation semantics only for explicit v3,
  with the explicit historical date and supplied dated premiums. V1/v2 retain Historical. Dates
  alone never select policy. No current premium loader or current episode resolver is called.
- `HistoricalPriceEpisodeResolver` selects policy by explicit method version; its default and v1/v2
  remain strict. V3 accepts first-observed, left-censored energy proxies, never proven repricing or
  hedge dates. The calculator passes its selected method. Since 2026-10-16 the v3 event model is
  the `SupplierAdjusted/CurrentPriceEpisodeResolver` model with dated inputs (see
  "V3 history parity" below): before the contract's first immutable source observation, dated
  General/FixedPrice snapshots and raw Time/Season component tariffs (the current resolver's public
  `snapshotCandidate`/`historicalTariffs`/`historicalTariffCandidate`) are the evidence; after it,
  only observation boundaries (first day, last day, and the day after an inclusive end that another
  observation covers) are events. Each observation carries the signature of its exact-source v3
  selection, validated on the observation's first Helsinki date, with classification from that dated
  payload (`AsOfAnnualCostEvidenceResolver::sourceObservationEvidence`, three queries). A day without
  a snapshot inside an observation (for example 2026-10-01) is not a break, and overlapping
  observations must agree. Dedicated historical interpretations no longer supply anchor signatures,
  because the current method never uses them. Shared candidate signature comparison includes buckets,
  metering, mechanism and VAT, but not fees. Unknown, conflicting or different energy breaks the run;
  the next match starts another uncertain proxy. Gaps keep `price_episode_observation_gap`. Carriers
  are the replacement lineage with links dated on or before the target (`replaced_by_linked_on`,
  see "V3 history parity"). It reads no other current pointer and no peer evidence.
- The v1/v2 episode branch makes one batch query only to `contract_price_snapshots` through the explicit target date. A
  matching observed target row wins. Another basis is eligible only when the caller passes that
  basis explicitly, either once or per candidate. The matching run has a proven start only when the
  immediately preceding local calendar date exists in the same basis and has a different
  representative rate or fee. Gaps and dataset boundaries return a missing `PriceEpisodeAnchor`
  with left-censor flags. The resolver never reads current pointers, interpretations, or later
  snapshots.
- `AsOfAnnualCostEvidenceResolver` has a batched date boundary. Its contract universe is the union of
  exact-date `contract_price_snapshots` and exact-date `price_components`. Snapshots provide the safe
  historical context, pricing basis, segment, and old annual value availability masks. Exact-date
  components are normalized in one query. A component-only identity never reads current contract
  fields: it produces three unavailable `unclassified` results with
  `missing_historical_snapshot_identity` provenance and is never aggregated or persisted. Optional
  canonical data first uses covering source observations. V1/v2 require parser-valid output completed
  by the target day; v3 uses the newest exact-source output that passes full target validation. Only exact `canonical_omitted_no_covering_source_observation` opens the dedicated
  historical path. It batch-loads overlapping current-builder episodes and analyses, requires one
  covering episode, exact target snapshot plus sorted component composite membership and normalized
  economic digest in `target_days`, and one validated complete current analysis fingerprint with empty
  errors and a fresh parser pass. A successful retrospective row records its later completion, text grade, episode ID, and
  interpretation ID; stale, pending, failed, mismatched, parser-invalid, or ambiguous states stay closed.
  The resolver never reads `active_contracts`, current contract prose/canonical JSON, publication
  pointers, or currentness pointers. Dedicated historical compatibility uses schema-v4/prompt-v19/
  validator-v17/parser-v1 from the pinned historical interpretation config subtree. A current profile
  change cannot hide valid old dedicated output, and the compatibility check adds no queries or writes.
  Both immutable-source and dedicated Historical parser calls explicitly keep `withEnergyRules: false`;
  new source-backed rule JSON cannot change their parser-v1 behavior.
- `AsOfAnnualCostCalculator::calculate(date, methodVersion = AsOf)` produces typed results for
  2,000, 5,000, and 18,000 kWh. The API keeps its v1 default; callers select v2 explicitly. It
  resolves Spot assumptions and supplier episode candidates once per date. Strict canonical Spot
  uses the as-of forward estimator and typed rolling fallback. An accepted partial stored shape can
  supply the historical day/night offset because the forward curve still supplies the future level.
  Each result carries the Spot source, complete/partial flag, coverage ratio, and expected/actual
  hours in its provenance. Relational Spot receives the
  estimate's annual day/night equivalents. Missing historical shape does not block a complete
  futures strip: both buckets use baseload with lower confidence and explicit zero-shape flags.
  Historical source availability and actual coverage stay unchanged in provenance. Missing both
  historical levels and a usable curve is unavailable. Source
  `PricingModel=Spot` has precedence over an active canonical recurring schedule and always uses the
  Spot forward/fallback path. A proven recurring reset on a non-Spot contract deliberately uses
  exact-date relational components held flat in v1. V1 also retains its supplier seasonal-index hold
  branch. These are diagnostic compatibility paths, not frozen original mathematics after shared code
  changes. V2 uses canonical reset and supplier-adjusted estimates with date-safe seasonal inputs:
  complete months before the target only, date-keyed memoization, and no reference vintage after the
  calculation date, including for genuinely announced future reset periods. Programming exceptions leave the
  calculator and fail the complete command date. Relational open-ended fixed data stays
  conservatively flat unless strict historical canonical data proves supplier-adjusted eligibility.
  Totals must be finite, non-negative, and at most 50,000 euros. Compatibility keys include method,
  calculation basis, estimate method, and estimate basis. Old annual numbers are never numeric inputs.
  V1 retains their per-consumption masks. V2 can recover an old null mask only from the selected
  immutable source payload's proven consumption bounds or explicitly unrestricted bounds. Both
  `MinXKWhPerY` and `MaxXKWhPerY` must exist as non-negative integers or explicit nulls. Missing or
  malformed limits are unknown, not unrestricted. Dedicated retrospective evidence without that
  selected payload cannot recover the mask. Out-of-range and unknown eligibility have separate
  reasons. A selected source with `TargetGroup=Company` produces a household conflict exclusion;
  current contract limits or audience fields never supply this dated proof.
- V2 relational fallback uses a separate `ContractPriceCalculator(uniformSeasonalConsumption: true)`
  instance. The default legacy and v1 profiles remain unchanged. Results retain
  `ObservedRelationalComponents` and `observed_relational_uniform_monthly_consumption`; they never
  fabricate canonical evidence. Fee-only or unidentified energy is unavailable. The energy guard
  follows the engine's actual General, Time, then Season positive-rate precedence, not snapshot
  metering labels. A selected Time/Season tariff requires both finite buckets; both winter aliases
  resolve to the same slot. Fully disclosed zero energy remains valid. For Spot, the actual first
  non-monthly margin row must have a finite recognized energy/margin type; a later valid General
  row cannot hide an unidentified first surcharge.
- `AnnualCostCompatibilityKey` is the shared current/historical identity factory. It hashes exactly
  method version, calculation basis, estimate method, and estimate basis; pricing basis is not part
  of compatibility.
- `AnnualSeriesCompatibility` is the shared public-series guard. Stored aggregate compatibility stays
  strict for audit evidence. For AsOf median charts only, a valid aggregate `basis_counts.estimate_method`
  map creates a display regime from the actual annual method version and dominant estimate method
  family, including sorted ties. Before the dominant choice, counts are summed per display family:
  `supplier_adjusted_forward_curve_shift` + `supplier_adjusted_forward_premium` form one supplier
  forward family, and `recurring_forward_curve_shift` + `recurring_forward_premium` form one recurring
  forward family. Every other method (seasonal index, hold, `forward_curve_spot`, `rolling_365_spot`,
  ...) is its own family, and supplier and recurring families stay separate. Reason: the own-reference
  shift and the comparable-premium fallback are two variants of one forward-curve method; on
  open_ended (v3, 5,000 kWh) contract replacements moved the counts 19/16 → 18/18 → 18/19 on
  2026-10-01..03 (also 2026-09-08 and 2026-09-10), and each flip nulled a day and a weekly point. A
  real fallback day (for example all `rolling_365_spot` or `supplier_adjusted_spot_seasonal_index`)
  still splits the line. V1 and v2 cannot share a display regime. Minority-method
  changes do not split the market median, but a dominant-family change does. Invalid counts, legacy rows,
  `sameKey()`, and `evaluatePeriod()` keep the stored conservative behavior. Null keys form one explicit
  legacy regime. A mixed period is null, and the first point after a regime transition is also null.
  Weekly and monthly statistics-page series append the latest non-null daily median at its exact date
  after grouped periods; it connects only when the display regime permits it. Daily output is not appended.
- `AnnualCostStatisticsWriter::preview/write(date, results, methodVersion = AsOf)` accepts typed
  results from exactly the selected AsOf method. Mixed methods and a Legacy target are invalid. Preview validates and
  summarizes without writes and can accept a partial diagnostic selection. Apply rejects empty sets
  and any contract without exactly the 2,000/5,000/18,000 kWh identity set before one date-scoped
  transaction. It replaces only the selected method's annual-only and aggregate rows, and leaves
  snapshots, unit metrics, legacy annual rows, other methods, and caches unchanged. V2 writes preserve
  complete stored v1 annual and aggregate financial records byte for byte. Unavailable
  results enter a separate reason sub-map but not annual-only rows. Dedicated historical results write
  `historical_episode_id`, `historical_interpretation_id`, and `historical_evidence_grade` while normal
  source IDs stay null; source and current-adapter rows keep all three dedicated fields null. The full
  identity and flags remain in provenance JSON. Aggregate pricing, calculation, estimate-method, and
  estimate-basis counts include available contributors only. Aggregate compatibility hashes the sorted
  member key set; mixed source, calculation, and estimate evidence is explicit.
- `contracts:rebuild-annual-cost-statistics` defaults to `--method=annual_cost_as_of_v2` and a stored
  `--baseline` equal to the active public method. It selects historical snapshot/component dates plus
  retained baseline-only dates through yesterday. Unknown methods, a Legacy target, and partial apply
  options fail before date queries. Recalculated v1 is preview-only diagnostic output; historical
  correction `--apply` accepts an explicit v2 or v3 target and replaces only that method. The stored baseline is captured before writing, including when
  baseline equals target. AsOf contract totals come only from exact-method annual rows; Legacy totals
  come from snapshot annual columns. Full-date aggregate deltas use stored baseline medians. Partial
  previews use one sorted baseline/candidate contract-ID union, including baseline-only IDs, and
  rebuild baseline medians within that same selection. Output reports matched/new/lost aggregates
  and contract-consumption coverage, unavailable reasons, method/basis flags, and missing baselines.
  Unstored AsOf unavailable identities are unknown, not zero. Output and totals are bounded.
  `--contract` and `--limit` are preview-only. Empty apply fails; complete-date replacement remains
  transactional and idempotent. A failed date makes the command fail; `--stop-on-error` stops the
  range. No cache warming, schedule, automatic deployment rebuild, or production execution is added.
  Follow `../../../../tasks/annual-statistics-correction/rollout.md`: obtain an approved full database
  backup before mutations and separate approval for the public active-method switch.
- A canonical `ContractPriceStatisticsService::calculateForDate()` run retains the exact three
  `CanonicalPricingOutcome` slots for every processed current contract, including excluded contracts
  that produce no numeric snapshot. After snapshot IDs exist, `CurrentCanonicalAnnualCostResultFactory`
  loads current contract identity, optional snapshot IDs, and current source pointers in one batch. It
  adapts every contract to exactly three AsOf results without recalculation or a `price_components`
  query; excluded identities are unavailable and let a non-empty full apply remove stale rows safely.
  The factory accepts only explicit v2/v3 (default v2), rejects legacy/v1 even for empty input,
  and uses that version for both result and compatibility identity. The service captures v3 only
  for explicit active-v3 configuration, otherwise v2, once before the transaction. Factory and
  writer share that captured version even if config changes during the transaction.
  The writer stays inside the outer date transaction, so adapter, validation, or writer failure
  rolls back snapshots, unit aggregates, legacy annual aggregates, and the selected annual rows together.
  Date-wide replacement removes excluded, out-of-range, and stale rows. Feature-off and historical
  observed calls do not invoke this current adapter. Historical rebuilds use the version-aware
  `AsOfAnnualCostCalculator`: Historical for v1/v2, Current over dated evidence for v3. Production has used public v2 since 2026-09-12, with v1 retained
  at 2026-09-11 for dated rollback. The annual-only table has no compatibility-snapshot foreign key. Current same-day
  replacement preserves inactive v1/v2 financial rows, but old snapshot IDs in provenance can stop resolving,
  and company date/contract joins can lose newly excluded identities. Avoid replacing the last
  retained v1 date; stored annual rows alone do not replace a full backup.
- Exact-date evidence queries normalize SQL date columns with `DATE(...)`. Eloquent stores current
  snapshot and component dates as midnight datetimes, while historical raw fixtures/data can use date
  strings; both forms must enter the same date-bounded AsOf batch.

## Seller-set energy-price index

- `SellerSetEnergyPriceIndexService` writes `seller_set_energy_price_index_v1` rows to `contract_price_daily_statistics`. Current canonical collection writes inside the daily transaction. A current feature-off run can remove today's row, but an observed historical recalculation does not remove a separately reconstructed row.
- The validated historical series starts on 2026-01-21. The frozen basket date stays 2026-08-11. Historical reconstruction keeps the same metric, calculation basis, estimate basis, compatibility key, weights, range gate, supplier median, and all-three-family gate as current rows.
- Historical membership does not require or read an annual cost. `AsOfAnnualCostEvidenceResolver` verifies the exact snapshot/component manifest and supplies parsed validated canonical data plus historical company identity. The direct-rate calculator boundary resolves the signup phase with the normal timeline and inheritance logic without consumption or annual-cost calculation. The command reports matching 5,000 kWh annual rows only as a diagnostic. `previewHistoricalForDate(date, methodVersion = null)` uses an explicit method or the active public method; it never combines inactive annual versions or changes index mathematics.
- The index's historical household and national scope retains its own explicit assumption: the current `ElectricityContract` relationship supplies only target-group and proven-national eligibility. This does not supply dated consumption or audience proof to the v2 annual calculator. Historical company identity, contract family facts, and price come from date-bounded evidence. Fixed term wins family classification, then an active canonical recurring reset. Persisted `quarterly`/`market_reset` evidence is the fallback when an older valid interpretation did not carry the cadence. Hybrid stays a separate base-price series.
- The overall index uses only positive canonical direct General rates up to 50 c/kWh from proven national household/Both/legacy-null offers. Spot, Time, Season, packages, and unknown shapes are absent. Hybrid has a separate base-rate row and never enters the overall value.
- Fixed-term, open-ended, and market-reset families each give one observation per supplier: the supplier median of eligible offers. A family value is the arithmetic mean of supplier medians and requires at least three suppliers. The overall value uses the frozen basket supplier-family weights 0.500000 / 0.295455 / 0.204545. It is absent unless all three sufficient families exist; weights are never renormalized around a missing family.
- Index rows use `avg_value`, not `median_value`, and keep supplier counts, offer counts, family counts, weights, evidence mode, and bounded historical provenance counts in `basis_counts`. Reconstructed evidence does not create another compatibility regime because the economic method is unchanged. Page readers must use the versioned metric, calculation basis, estimate basis, and compatibility key together.
- `contracts:backfill-seller-set-energy-price-index` accepts exact `--date` or inclusive `--from` and `--to` inside 2026-01-21 through 2026-08-11. It selects dates with stored snapshot evidence, previews by default, writes only with `--apply`, reports per-date diagnostics, supports `--stop-on-error`, and replaces one date idempotently. It uses only the configured database and has no production or Railway integration.
- **Reversible apply of one date** (`SellerSetIndexOperationService`, VOL-101). A tool, not a permission: a production apply or undo keeps its approval.
  - A preview of one `--date` prints the stored and new row counts, then `added`, `replaced`, `unchanged` or `removed` per segment with the old and new index value (`replaced` with two equal values means that only counts or evidence changed). It ends with a `digest` of the evidence IDs, each contract's eligibility and rate, the active annual method, resulting rows and totals, and the rows stored now. `--date=D --apply --operation=<UUID> --digest=<digest>` recomputes it and refuses any difference. It also refuses when the database stored other values than the preview, so `avg_value` is rounded to the column's 4 decimals in the row, not in the calculation. It rounds PDO's 14-digit text of the float, as MySQL did before; a plain `round()` moves some published values by 0.0001. The rows before and after go to `seller_set_index_operations` in the same transaction.
  - `--undo=<UUID>` is a dry run; with `--apply` it restores the earlier rows with their IDs and times. It refuses when this metric's rows of the date differ from the recorded result, also after an added or removed row. It checks no other metric and no schema version: do not plan an undo across a schema change of `contract_price_daily_statistics`.
  - After an interruption, run the same command again: it applies, or reports the recorded result and writes nothing. An undone operation ID cannot be applied again.
  - The first statement of each write transaction is the locking range read, with a forced `stat_date` index. A plain read before it would fix the REPEATABLE READ snapshot, and the preview would miss a change that was committed while the lock waited. The index makes MySQL lock the date's gaps too, so an empty date is protected. Keep plain `stat_date` comparisons: `whereDate()` cannot use the index.
  - Do not run it while the morning import or a statistics rebuild runs. The locks can make those writers wait.
  - `--apply` without `--operation` stays the manual path: no digest and no undo record.
  - Tests: `SellerSetIndexOperationCommandTest` (SQLite) and `SellerSetIndexOperationMysqlTest` (locks, competing writers, interruptions), which only `scripts/test-mysql-release-paths.sh` runs.
- The statistics-page chart averages daily index levels for weekly/monthly views and inserts null periods for collection gaps. The headline 30-day change requires the exact prior calendar date.

## Important decisions

- Daily contract availability for historical backfills is inferred from `price_components.price_date`: if a contract has price rows for a date, include it for that date.
- Do **not** carry prices forward for missing historical observation dates/contracts. Voltikka fetches all contracts daily; missing rows should simply be missing data. This differs from an annual estimate's future segments: those can use an explicit latest applicable price or disclosed normal continuation. Known phases win, no gap is free, and assumed coverage cannot extend promo savings.
- **Forward canonical snapshot and current AsOf collection never read `price_components`.** They parse each chunk's current canonical JSON once per contract, calculate the three reference consumptions, and write every available current fact from those typed outcomes: annual totals, general/time/season representative rate, monthly fee, Spot margin/total, and measured offer status. The same outcome objects then become current AsOf annual rows. This recovers canonical-only contracts, prevents a conflicting relational promo rate from returning, and guarantees reset, supplier-adjusted, Spot, package, fixed, short-term, and Hybrid totals equal the public canonical ranking outcomes. An unavailable unit stays null. A package keeps its annual total and package fee, but its excess rate is not stored as an all-in `energy_price`. An excluded/all-null outcome is not stored. The feature-off and strict historical rebuild paths still require relational components where their rules specify them.
- **Every snapshot and aggregate has `pricing_basis`.** `canonical_calculation` identifies forward current calculations; `observed_seller_data` identifies feature-off and historical rows. Request-scoped `PricingMode::expectedContractPriceBasis()` is the shared public-current rule: canonical flag on means canonical basis, and feature-off means observed basis, with no cross-basis fallback. The two small columns are necessary because the old tables could not distinguish canonical annual values from observed unit values. Existing rows default to observed. CSV exports the field and page copy explains it.
- Before the canonical unit migration, a whole segment could vanish when upstream stopped writing `price_components`; this happened to Hybrid on 2026-07-24. Forward canonical snapshot and legacy aggregate collection no longer has that dependency. Missing exact-date components can make an AsOf historical fallback unavailable; it cannot remove the canonical compatibility snapshot. If a current segment now stops, inspect canonical publication/comparability first. Historical backfill still depends on component-date coverage by design. See `../ContractInterpretation/AGENTS.md` and `tasks/hybrid-relational-pricing-gate/`.
- After `contracts:republish-gated-pricing` backfills lost price-component days, the daily statistics still hold the gap; rerun `contracts:backfill-price-statistics --from=… --to=… --overwrite` over the affected historical dates.
- Future daily calculation uses `active_contracts`. Canonical mode reads only typed canonical outcomes for its compatibility snapshots and adapts those same outcomes to the selected v2/v3 annual rows; feature-off reads observed components for the requested date and writes no AsOf rows. `contracts:calculate-price-statistics --date=` rejects every date other than today, including future dates, and directs past-date operators to the historical annual rebuild command; an omitted date and today's date keep the current behavior.
- `ContractPostImportCoordinator` captures exact timestamps immediately before and after it calls `calculateForDate()` with active IDs and `overwrite=true`, then calls the optional `ContractPercentileService`; a percentile failure cannot leave imported price rows without `/sahkosopimus/tilastot` aggregate rows. The start timestamp is the freshness boundary because an interpretation can publish while statistics are being calculated.
- Spot contracts track both margin and realistic total energy price (`stored spot average + margin`).
- Current/legacy statistics rolling readers accept both legacy and local period types, select by
  `period_end <= target`, and prefer local evidence on a same-date tie. Their raw fallback uses the
  same half-open 365-Helsinki-date UTC window and explicit raw UTC classification. Coverage metadata
  must survive into canonical estimates; sparse levels must not become high-confidence shape.
- The page and market-insight cache keys include `SellerSetIndexOperationService::revision()`, the counts
  of applied and undone operations. An undo restores the old IDs and update times, so a key made only
  from the rows would come back and serve a payload that was built from the applied rows.
- The statistics-page source fingerprint includes daily and both versions of rolling 30/365 rows.
  Coverage and price sums detect a same-second refresh even when row count and date do not change.
- Current canonical annual outcomes use the shared flat default monthly consumption profile with explicit heating/cooling shape, no-overflow anniversary fee/bin rules, calendar package rules, and once-only inherited charges. Short-term real costs remain annualized; Hybrid totals exclude consumption effects. Reset/supplier annual equivalents use billed energy divided by costed kWh, not snapshot representative weights. Audience VAT is Household/Both/null inclusive and Company excluded; explicit source components and inclusive market curves normalize once before costing. Current collection reuses these outcomes, not a second statistics calculation.
- Current shared calculated-cost schema v19 invalidates semantic caches only. It does not run a historical rebuild, rewrite snapshots/annual statistics, or replace stored method evidence. A schema bump that moves annual totals therefore leaves a method seam in the history; plan the rebuild required by "History follows the current method" above. Dated annual metric keys advance at Helsinki midnight. Existing historical method rules remain dated evidence, not current annual fallbacks.
- `phpunit.xml` forces the configured legacy annual-method default for test isolation from local `.env`; AsOf tests opt in through `config()->set()`. Test isolation does not change production method configuration.
- Current canonical Spot `annual_cost` uses the same forward 12-month curve, historical intraday shape (or explicit lower-confidence zero-offset baseload), exact margin, fee, and offers as the public ranking. Historical observed rows keep the trailing-365 Spot level that was known for that date. Use `annual_cost`, not current/day-period `spot_total_energy_price`, for contract-type annual-cost comparisons.
- On `/sahkosopimus/tilastot`, the contract-type **c/kWh** table, deep-dive Spot chart, and top Spot callout remain historical views: trailing-12-month realized daily Spot average + latest typical margin, with p20–p80 calculated from daily prices over the same window. Do not switch those historical unit-price figures to the forward estimate or latest-day Spot. The annual-cost chart and current canonical snapshot are the forward-looking surfaces.
- Weekly/monthly UI aggregates should average daily statistics, not recompute from all contract-day rows, so trend lines are market-day weighted.
- `/sahkosopimus/tilastot` caches its prepared Livewire view data per period + consumption until the next day, with cache keys versioned by the expected current basis, active annual method, and cheap source-table fingerprints. Current cache schema v22 (dominant estimate-method display families) follows v21, which added the separate dated annual endpoint, retains the coral overall seller-set line, and includes the seller-set index, dominant-method display regime, the exact latest-day endpoint, point-marker modes, the reset-category sufficiency gate, and dated Quarterly rows in the deep dive and both summary tables. The source fingerprint reads only unit rows and the active annual method, so writing inactive annual rows does not invalidate public prepared data.
- After `contracts:calculate-price-statistics` recalculates daily statistics, it queues `contracts:warm-price-statistics-cache` for the default weekly/5 000 kWh page state. The contract post-import coordinator does not call that command; after successful direct statistics it dispatches `WarmContractPriceStatisticsCache` directly for the same state. `spot:fetch` queues the same warmer after spot averages update because spot fingerprints also bust this page cache.
- The warmer builds many segment/date summaries in one job. Keep `ContractPriceStatistics` request/job-scoped batching intact: one `dailyStats` collection, one one-pass segment + metric + consumption index over those rows, memoized period series, one daily spot-average load sliced with native ordered-array loops for rolling windows, and no per-segment latest-row SQL lookups. The daily-statistics query hydrates all `unit_statistics_v1` rows. It hydrates active-method `annual_cost` rows only for the component's selected consumption because the page does not use the other annual consumption rows. The one-pass index and series memoization reduced the 2026-08-07 local production-snapshot cold warm from about 12 seconds / 144 MB RSS to about 3 seconds / 123 MB RSS after production exhausted its 300-second queue timeout.
- One pricing basis owns each newly calculated date. Inside the calculation transaction, a run deletes opposite-basis snapshots for only its target date and replaces snapshots for its own contract set before aggregate calculation. This removes stale snapshots when a later canonical run excludes a contract. It never deletes another date. Its base daily-statistic cleanup is method-scoped to `unit_statistics_v1` and `annual_cost_legacy_v1`. The current canonical adapter separately replaces only the selected v2/v3 annual rows within that transaction; inactive v1/v2 financial rows remain unchanged. A feature-off/backfill run takes the same target-date ownership with observed basis.
- Unit panels end on the latest `unit_statistics_v1` date for `PricingMode::expectedContractPriceBasis()`. Annual panels have their own latest eligible active-method date, no later than the unit endpoint, requiring the expected basis or `mixed_evidence`. Retained annual history behind unit collection gets dated historical copy, not today's-price copy. This is an endpoint comparison, not a clock-age rule for ordinary yesterday data. Earlier points retain their dated basis; sample floors and compatibility rules remain. No expected-basis annual endpoint means no fallback to an inactive method or wrong-basis annual data. The one-pass daily index also caches the annual endpoint. Switching back to v1 selects retained dated v1; it does not resume old current computation.
- Every public annual-cost trend uses `AnnualSeriesCompatibility`: mixed weekly/monthly periods and the first point after a method cutover are null, while deltas require the same normalized key. Unit c/kWh aggregation is unchanged.
- The two statistics widgets on `/sahkosopimus/kannattaako-porssisahko` follow the same endpoint rule. They read only the trailing year and only the plotted columns, then cache prepared arrays. Do not restore their former unbounded all-column Eloquent reads: together with the other eager article widgets, those reads exhausted the 128 MB production request limit.

The v2 relational energy guard accepts the raw `Spot` margin type only for an explicit Spot
contract. It still validates the actual first non-monthly row used by the legacy engine; a later
recognized row cannot repair an unknown first surcharge. Non-Spot tariffs do not gain a `Spot`
energy slot. Focused tests: `php artisan test --filter='AsOfAnnualCostCalculatorTest'`.

## Canonical pricing (forward-only, behind `CANONICAL_PRICING_ENABLED`)

`calculateForDate()` takes `?bool $useCanonical` (defaults to the config flag). When true, all numeric
snapshot price fields and `has_discount` come from `CanonicalPricingOutcome`; no relational component
query is allowed. `outcomesForContractsAtConsumptions()` is the batch boundary and parses canonical
JSON once per contract. Before calculation, one batch of `ContractPriceCacheEvidence` applies the existing cache currentness rule to active contracts. A stale published pointer must not turn old canonical JSON into today's unit or annual statistics when the new exact target is rejected or pending. Unsafe active contracts have no numeric snapshot and produce missing-outcome annual exclusions; replacement removes prior same-date prices. Pointer-free legacy fixtures keep their existing behavior. No relational fallback is added. This guard is local to current canonical statistics; calculator semantics and historical observed collection are unchanged. **`BackfillContractPriceStatistics` always passes `useCanonical: false`**:
today's interpretation must never be applied retroactively to a historical seller observation.

## Segment classification

`ContractStatisticsSegmentClassifier` is the one basis-aware classifier and owns the one
`SEGMENT_LABELS` map. `ContractPriceStatisticsService`, the detail-page overlay, the public
statistics page, and company comparisons all use it. Do not add another label map or reset
cadence list.

For `canonical_calculation`, the classifier resolves the shared card facts through
`PricingCategoryResolver` and `PricingBucket::fromFacts()`. It maps Spot to `spot`,
MarketReset to the generic `market_reset`, ConsumptionEffect to `hybrid`, and Fixed to the
contract-term segment without any text-quarterly fallback. Thus Spot wins over a reset
schedule, and a reset wins over Hybrid, exactly as on cards and pricing filters. Monthly,
quarterly reset schedules use `quarterly`; the public label is `Kvartaalisähkö`. Monthly,
seasonal, and other reset schedules use `market_reset`; the public label is `Jaksoittain vaihtuva
hinta`. The latter segment's stable membership starts on 2026-08-10. The public statistics page
hides it until its unit or annual surface has at least 30 non-null daily observations and a point on
the current public endpoint. Historical Quarterly rows stay in their own category. Its deep dive and both summary tables can
show at least 30 dated observations without a current row; each dated row states its latest date.
Current quarterly collection continues the same key and a missing full display period
inserts a chart gap.

For `observed_seller_data`, the exact historical order stays unchanged:
1. `spot` for `pricing_model = Spot`
2. `hybrid` for `pricing_model = Hybrid`
3. `quarterly` for names/texts containing quarterly indicators
4. `fixed_term_*` for `contract_type = FixedTerm`, split by `fixed_time_range`
5. `open_ended` for `contract_type = OpenEnded`
6. `other`

Quarterly text matching uses `../ContractListing/ContractListingPipeline::matchesQuarterly()`.
Statistics can inspect `name`, `extra_information_fi`, `short_description`, and
`long_description`, while listing SQL inspects `name` and `extra_information_fi`.
The shared map retains `quarterly => Kvartaalisähkö` for persisted history and CSV. Never
project today's canonical reset fact onto an observed row, and do not rewrite old rows.
