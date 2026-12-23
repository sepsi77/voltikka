# AGENTS.md

Context for services under `laravel/app/Services`.

This file should stay short. It is a pointer file for service subtrees, not a dumping ground for detailed service-specific documentation.

See also:
- `../../AGENTS.md` for Laravel-level guidance
- `../../../AGENTS.md` for project-level guidance

## Important directory rule for services

When services gain non-trivial domain logic, matching rules, import behavior, decision-heavy logic, or their own local context needs:
- group them into a **logical feature/domain subdirectory** under `app/Services/`
- do **not** default to one subfolder per service/class if several services belong together
- create or update an `AGENTS.md` inside that subdirectory
- keep this root service-level `AGENTS.md` as a high-level pointer to those subdirectories

## Important decision: do not let `app/Services/AGENTS.md` become a giant service encyclopedia

Reason:
- `app/Services` can grow quickly
- if all detailed service decisions live here, this file becomes long, noisy, and less useful
- local service documentation is easier for agents to discover and maintain when it lives beside the relevant code

Preferred pattern:
- `app/Services/SomeFeature/`
  - `FooService.php`
  - `BarService.php`
  - `BazService.php`
  - `AGENTS.md`

The grouping unit should be a cohesive feature/domain, not an individual class unless that truly makes sense.

## Acquisition reporting boundary

Azure, ENTSO-E, and EEX acquisition methods preserve their exception/return contracts but no longer log raw failed HTTP responses. The fetch commands own aggregate Sentry Issue reporting through `App\Support\DataFetchFailureReporter`; see `../../AGENTS.md`. Azure retries exhausted connection failures under the same transient policy as server errors. ENTSO-E XML parse failures still return an empty array, but no longer log source XML or parser messages; `spot:fetch` reports the wholly empty outcome. Backfill return and retry behavior is unchanged.

## Shared calculated-cost cache boundary

`CalculatedCostPayloadSchema::VERSION` is 20 since conflicting energy rates in one phase are
excluded (2026-12-01, see `CanonicalPricing/AGENTS.md`). Version 19 added the source-backed
financial/public integration. This safely regenerates calculated-cost caches, not statistics/history. Defaults remain
V4. V5 activation and producer accuracy remain separate. See
`CanonicalPricing/AGENTS.md` and `../../../../tasks/source-validated-energy-rules/release-plan.md`.

## Current service subtrees

### First-party analytics
Directory:
- `Analytics/`

Purpose:
- accept a closed set of stateless first-party events
- verify signed server facts and persist typed contract-order-click rows
- keep browser attribution and delivery data-minimal and independent from the GTM/Plausible data-layer events

Read first:
- `Analytics/AGENTS.md`

### Content management
Directory:
- `Cms/`

Purpose:
- store articles, categories and reviews as validated documents with immutable revisions
- give agents (JSON Artisan commands `cms:*`) and Filament the same actions

Read first:
- `Cms/AGENTS.md`

### Development database sync
Directory:
- `DevelopmentDatabase/`

Purpose:
- copy production MySQL application data into a fresh local SQLite target through a read-only consistent transaction
- validate the temporary database before the shell wrapper backs up and replaces the active local file

Read first:
- `DevelopmentDatabase/AGENTS.md`

### Contract listings
Directory:
- `ContractListing/`

Purpose:
- share pseudo-type constraints, interactive filters, annual metric enrichment, canonical exclusion, sorting, visible card loading, and manual pagination across base, SEO, bill-mode, and local listings

Read first:
- `ContractListing/AGENTS.md`

### Contract pricing / discounts
Files currently living directly under this directory:
- `ContractPriceCalculator.php`
- `LocalContractsService.php`
- `CalculatedCostPayloadSchema.php` — one schema version for every cache that depends on `calculated_cost`

Consumer read-model directory:
- `ContractPricing/`

Read `ContractPricing/AGENTS.md` before changing pricing producers or presentation consumers. `CanonicalContractPricingService::metricsForContracts()` returns typed `CanonicalContractMetric` objects. `ContractListCacheService` keeps arrays in Laravel cache, then returns one strict `ContractMetricSet` per consumption. Existing Eloquent, cache, and HTTP boundaries serialize `pricing()->toArray()` intentionally to keep public calculated-cost shapes unchanged.

Mode boundary:
- `CanonicalPricing/PricingMode.php` is the immutable request/command snapshot for canonical state, reset-shift state, expected statistics basis, and cache mode marker
- normal services receive it through the container; tests that change pricing config in one process must start a new scoped boundary

Important pricing guardrails:
- structured discounts are attached to individual price components, not to the whole contract price
- calculation inputs should preserve component discount metadata (`has_discount`, value/type/months/kWh/until-date, `payment_unit`)
- use `ElectricityContract::getLatestPriceComponentsForCalculation()` for single-contract calculations and `ElectricityContract::getLatestPriceComponentsForCalculationByContractIds()` for listing/cache batches instead of rebuilding calculator arrays ad hoc
- do not eagerly load full `priceComponents` history for contract-list/cache calculations; the active dataset has tens of thousands of historical price rows and can exceed PHP's 128M request memory limit
- `ContractListCacheService` is request-scoped in `AppServiceProvider` and memoizes one hydrated `ContractMetricSet` per generation/evidence key. The active descriptor is reread, not memoized, so immediate invalidations reject concurrent refresh candidates. Warming releases each hydrated preset. See `Caching/AGENTS.md` for staged replacement and safety rules
- `CompanyListCacheService` consumes those list metrics. In canonical mode it accepts only listed canonical outcomes with a finite total for company membership, counts, averages, displayed prices, and price rankings; canonical-only contracts work and excluded/missing outcomes do not become zero or sentinels. Its retained generation key has its own outer payload schema, the shared calculated-cost schema, the shared active version/generation, current evidence fingerprint, and one `PricingMode` marker. The service memoizes reads per instance. Interpretation publication invalidates company output immediately. Feature-off keeps the legacy relational metrics.
- city/local contract sections do not load `priceComponents` in canonical mode. Feature-off must still avoid full history and attach only the latest normalized components needed by contract cards
- city/local company-distance logic must bulk-load company postcodes; do not call `Postcode::find()` per company because crawler hits to city SEO pages otherwise trigger Sentry N+1 reports
- first-year promo-aware pricing should return both discounted totals and base totals/savings so UI can explain the effect of the offer
- `ContractPriceCalculator::calculatePeriod()` is the one feature-off exact-period pricing path. It returns a typed result with availability, actual/base totals, measured savings, Spot facts, and display rates; bill comparison must not duplicate raw component arithmetic
- annual and exact-period pricing share component/rate resolution, Spot margin selection, discount amount rules, and inclusive `UntilDate` semantics. Normalized `c/kWh` / `EUR/month` and upstream enum-like units are valid discount units
- do not assume `monthly_costs` represent calendar Jan-Dec once promo timing matters; canonical bins use no-overflow contract-month anniversaries. Ordinary annual fees use those same month fractions; packages remain calendar-month scoped
- annual list/company/ranking keys have no midnight boundary. Shared list/company prices persist until a verified replacement or explicit immediate invalidation; ranking rebuilds use those retained metrics rather than recalculating at today's date. Shared calculated-cost schema v20 isolates pricing semantics, not historical rows
- canonical annual estimates keep known prices exact and fill unknown periods with an explicit latest applicable price or disclosed normal continuation. No free gaps or extended promo savings; short terms retain real-term annualization and Hybrids retain base-only comparisons. Exclude unidentifiable/conflicting pricing, not uncertainty alone
- one flat default monthly consumption profile serves all tariffs; explicit heating/cooling keeps its shape. Detailed API usage must reconcile to its total; see `../Http/AGENTS.md` for remainder and heating-weight validation
- canonical VAT uses Household/Both/null inclusive and Company excluded. Normalize explicit component evidence and market prices once; unknown component VAT assumes the target. See `CanonicalPricing/AGENTS.md` for the calculation-copy boundary

### Contract classification boundaries

- SQL queries and public/request boundaries stay scalar. Use a supported enum case's `->value` for built-in query rules, but preserve caller-provided filter strings at the request/query boundary.
- In-memory domain decisions use the tolerant typed accessors on `ElectricityContract`. Unsupported source values become `Unknown` (or `null` for `MeteringType`) and must not gain Spot, Hybrid, or household eligibility.
- Replacement and lineage-ancestor compatibility must compare exact raw classification attributes before typed decisions. Two different unknown raw values must not match because both parse as unknown.

### Company logos
Files:
- `CompanyLogoService.php`
- `../Models/Company.php`
- `../../resources/views/components/company-logo.blade.php`

Important guardrails:
- `Company::getLocalLogoPath()` prefers an existing optimized WebP beside the recorded local image; `getLocalLogoUrl()` is the locally controlled URL used by public structured data
- public browser surfaces and Product, ItemList, and Organization JSON-LD use only `getLocalLogoUrl()`; external-only companies render initials and do not trigger remote image requests
- `getLogoUrl()` retains the seller's external URL only for non-browser API/video consumers; do not add request-time external HTTP health checks
- `CompanyLogoService::getLocalPath()` checks the recorded local path first, then the company-slug filename variants with WebP first

### Solar estimates
Files currently living directly under this directory:
- `PvgisService.php`
- `CitySolarService.php`
- `DigitransitGeocodingService.php`

Important guardrails:
- Digitransit interactive address search uses one HTTP attempt with a 2-second connection timeout and a 5-second total timeout. Do not retry inside autocomplete: slow requests must return control before the PHP execution limit. Successful results keep the seven-day cache; exceptions must escape the cache callback, not become cached empty results. SolarCalculator keeps its existing unavailable notice.
- `PvgisService` must use explicit HTTP connect/request timeouts (`services.pvgis.connect_timeout`, `services.pvgis.timeout`) so slow PVGIS responses cannot consume the full PHP request timeout inside `curl_exec()`.
- City SEO page solar snippets are lazy Livewire widgets. Crawler-triggered hydration must use cached city solar estimates only; do not make uncached PVGIS requests for bot user agents.

### Weekly offers / promo output
Files currently living directly under this directory:
- `WeeklyOffersVideoService.php`
- `WeeklyOffersPromptFormatter.php`

Important pricing guardrails:
- in canonical mode, query the broad active household set and evaluate the three consumption levels with one batch call per level; do not prefilter or load `price_components`
- canonical membership requires a positive `CanonicalOfferFacts` benefit and no package at 5,000 kWh, plus a listed outcome and no detected integrity state at every requested consumption level
- canonical order is measured customer benefit at 5,000 kWh descending, then canonical comparison total ascending, then contract ID; keep at most one contract per company after sorting
- canonical records and prompt text consume `CanonicalContractMetric`, `ContractPricingViewData`, validated `PricingFact` records, and typed integrity; a short fixed term uses its real `contract_term` benefit while its annualized total is labelled as a comparison value
- source-energy-rule offers share the same positive signed-net eligibility as company/card/API facts. Weekly records and prompt text carry independent `benefit_is_estimate` and `energy_rule_comparison`; exact actual prices do not make projected normal savings exact. Canonical descriptions use controlled offer copy, not seller prose. The Remotion consumer labels projected savings and states that they are not guaranteed.
- the public `/api/video/weekly-offers` payload carries `pricing_basis`; canonical offers use `consumptions`, while the explicit feature-off branch keeps the old `discount` / `costs` / `savings` shape
- legacy mode still reads `price_components.price` as API `OriginalPayment.Price`; use the discounted component's unit/type and do not assume an absolute discount is always `c/kWh`

### Orchestration readiness
Directory:
- `Orchestration/`

Purpose:
- read-only input readiness facts for the Temporal workflows (`orchestration:readiness`); the S forecast runs only when every input is ready

Read first:
- `Orchestration/AGENTS.md`

### Morning scheduled-job freshness
Directory:
- `MorningFreshness/`

Purpose:
- record same-date full contract-import and EEX-fetch facts
- fail closed before scheduled retail-premium and fixed-term forecast builders use incomplete, delayed, or stale inputs

Read first:
- `MorningFreshness/AGENTS.md`

### Contract import workflow
Directory:
- `ContractImport/`

Purpose:
- own the authoritative transactional contract import
- return typed acquisition/import results with completeness and changed snapshot IDs
- run required and optional post-import stages with separate failure boundaries and no nested Artisan calls

Read first:
- `ContractImport/AGENTS.md`

### Contract interpretation
Directory:
- `ContractInterpretation/`

Purpose:
- fingerprint and preserve complete upstream contract payloads
- run versioned strict-output LLM interpretations
- validate and automatically publish compatible canonical classifications without human review

Read first:
- `ContractInterpretation/AGENTS.md`

### Canonical phase-aware pricing
Directory:
- `CanonicalPricing/`

Purpose:
- consume validated `electricity_contracts.canonical_*` interpretation JSON to calculate accurate
  12-month prices across pricing phases (so promotional prices do not flatter contracts)
- assign a deterministic comparability verdict (list inclusion / sort key)
- derive the deterministic deceptive-pricing label ("Hinta nousee …")
- annualise monthly/quarterly/seasonal/other market-reset products with a shape-only forward-curve
  shift instead of holding one seasonal price flat; `other` uses the quarterly proxy
  (`CanonicalPricing/MarketReset/`)
- annualise narrowly eligible ordinary adjustable open-ended fixed General, Time, and Season tariffs through a
  separate observed-price-episode path (`CanonicalPricing/SupplierAdjusted/`)
- gated behind `CANONICAL_PRICING_ENABLED`; when off, `ContractPriceCalculator` behavior is unchanged.
  The market-reset shift has its own separate flag, `RESET_FORWARD_SHIFT_ENABLED`

Read first:
- `CanonicalPricing/AGENTS.md`
- `CanonicalPricing/MarketReset/AGENTS.md` before touching the market-reset estimator
- `CanonicalPricing/SupplierAdjusted/AGENTS.md` before touching adjustable open-ended estimates
- `CanonicalPricing/SpotForward/AGENTS.md` for local/legacy rolling evidence, coverage provenance, and complete-futures baseload estimates when historical shape is insufficient

### Contract card derivation
Directory:
- `ContractCard/`

Purpose:
- one server-side view model for both contract-card templates (normal + featured), which
  previously duplicated ~120 lines of Blade PHP and drifted apart
- resolve the three consumer-facing pricing categories (Kiinteä hinta / Markkinahinta /
  Kulutusvaikutus) and the type-band sentence that states them
- generate the estimate explanation, the itemised receipt rows, and the footer warnings/facts
  from typed fields only

Read first:
- `ContractCard/AGENTS.md`
- `../../../tasks/contract-card-redesign/spec.md`

### Contract detail SEO presentation
Directory:
- `ContractDetail/`

Purpose:
- present ContractDetail metadata and WebPage, Product, BreadcrumbList, and FAQPage JSON-LD from an immutable set of already-derived page facts
- keep ranking, calculations, queries, visible FAQ generation, and interactive state outside the presenter

Read first:
- `ContractDetail/AGENTS.md`

### Contract price development ("Näin hinta on kehittynyt")
Directory:
- `ContractPriceHistory/`

Purpose:
- build the contract detail page's price-development chart (server-rendered SVG),
  its seller-behaviour fact tags, and the copy that scopes both
- overlay the contract's own observed price on its `contract_price_daily_statistics`
  segment median; spot contracts instead get monthly realized market averages
  against the trailing-12-month average

Read first:
- `ContractPriceHistory/AGENTS.md`

### Contract replacement
Directory:
- `ContractReplacement/`

Purpose:
- detect high-confidence replacement contracts for inactive contracts
- persist replacement links for historical chains and SEO redirects

Read first:
- `ContractReplacement/AGENTS.md`

### Public page caching
Directory:
- `Caching/`

Purpose:
- shared cache fingerprint helpers for public contract listing/detail pages
- see `Caching/AGENTS.md` before changing cache invalidation behavior

### Contract market insights
Directory:
- `ContractMarketInsights/`

Purpose:
- build cached, low-prominence market trend/forecast teaser payloads for contract comparison page heroes from precomputed statistics and forecast tables

Read first:
- `ContractMarketInsights/AGENTS.md`

### Contract price statistics
Directory:
- `ContractStatistics/`

Purpose:
- calculate daily contract-price snapshots and aggregate statistics for the `/sahkosopimus/tilastot` trend page
- enrich spot contracts with stored spot-price history so spot totals are comparable with fixed/hybrid/open-ended contracts
- backfill historical statistics from `price_components.price_date`

Read first:
- `ContractStatistics/AGENTS.md`

Related files outside services:
- `../Models/ElectricityContract.php`
- `../Livewire/ContractDetail.php`
- `../Console/Commands/DetectReplacementContracts.php`
- `../Console/Commands/LinkReplacementContracts.php`
- `ContractImport/ContractImporter.php`
- `../Console/Commands/FetchContracts.php`

### Electricity futures
Directory:
- `ElectricityFutures/`

Purpose:
- fetch and normalize EEX electricity futures end-of-day settlement data for Voltikka's own futures history dataset
- currently configured for EEX Nordic System Price and Nordic zonal Base Year futures

Read first:
- `ElectricityFutures/AGENTS.md`

### Header spot price
File:
- `HeaderSpotPriceService.php`

Important semantics:
- the header badge should prefer current 15-minute `spot_prices_quarter` data, but must fall back to the current hourly `spot_prices_hour` row when quarter data is absent; otherwise the menu indicator can stay in its inactive placeholder state even though hourly spot data exists
- availability is based on whether a current row exists, never numeric truthiness; exactly zero and negative prices are valid active header values
- the layout fetches the Blade fragment through one shared desktop/mobile JavaScript coordinator, retries failures, and refreshes every 60 seconds; do not add `wire:poll` to the fragment injected through `innerHTML`

### Official Spot price import
Directory:
- `SpotPriceImport/`

Purpose:
- normalize and persist official hourly and quarter-hour ENTSO-E prices
- provide exact hourly coverage checks for backfills

Read first:
- `SpotPriceImport/AGENTS.md`

### Daily spot social publication
Directory:
- `SpotSocial/`

Purpose:
- verify complete hourly data for the Helsinki content date and next date
- own the durable first claim and explicit retry rules for daily PostFast publication

Read first:
- `SpotSocial/AGENTS.md`

### Fingrid open data
Directory:
- `Fingrid/`

Purpose:
- collect Fingrid system data (consumption, production by type, flows, flexibility, Datahub household profiles) as hourly values for the monthly market review
- keep append-only Fingrid 245 wind forecast vintages in `hourly_forecast_runs` (`fingrid:fetch-forecast-vintages`) for own spot price models

Read first:
- `Fingrid/AGENTS.md`

### ENTSO-E Transparency datasets
Directory:
- `EntsoeTransparency/`

Purpose:
- REMIT outage versions (A77/A78/A80) for FI, SE1–SE3 and the FI borders, neighbour generation per type (A75), weekly reservoir filling (A72) for the market review. Separate from `EntsoeService` (prices). The same event can appear in A77 and A80: never add the two

Read first:
- `EntsoeTransparency/AGENTS.md`

### JAO day-ahead capacity
Directory:
- `Jao/`

Purpose:
- collect JAO Nordic flow-based `maxBorderFlow` for the Finnish borders as hourly values for the market review. JAO terms forbid dissemination without approval: internal analysis only until the user decides

Read first:
- `Jao/AGENTS.md`

### NVE reservoirs
Directory:
- `Nve/`

Purpose:
- collect weekly Norwegian reservoir filling (total and NO1–NO5) and the proven 20-year min/median/max reference

Read first:
- `Nve/AGENTS.md`

### GIE gas storage
Directory:
- `GasStorage/`

Purpose:
- daily EU and German gas storage from GIE AGSI+ for the market review (`gas-storage:fetch`, needs `GIE_API_KEY`). The source credit "GIE AGSI" is mandatory

Read first:
- `GasStorage/AGENTS.md`

### Open-Meteo weather
Directory:
- `OpenMeteo/`

Purpose:
- observed ERA5 daily weather (normals, heating degree days, hydro precipitation and snow) and append-only ECMWF ensemble/EC46/SEAS5 outlook vintages for the market review
- for own spot price models: hourly ERA5 neighbour wind (`weather_hourly_observations`) and ECMWF HRES solar GHI forecast vintages (`hourly_forecast_runs`). User rule: prefer FMI/Syke/Fingrid; Open-Meteo only where they have no data

Read first:
- `OpenMeteo/AGENTS.md`

### FMI open data
Directory:
- `Fmi/`

Purpose:
- hourly FMI station temperature/wind and radiation observations (`fmi_hourly_observations`) and edited/ECMWF point-forecast vintages (`hourly_forecast_runs`, source `fmi`) for own spot price models

Read first:
- `Fmi/AGENTS.md`

### Syke hydrology
Directory:
- `Syke/`

Purpose:
- 5-day areal precipitation and snow water equivalent for 10 northern hydro catchments (`syke_hydrology_values`, `syke:fetch`), slow features for own spot price models. CC BY 4.0, credit Syke

Read first:
- `Syke/AGENTS.md`

### Spot forecasts
Directory:
- `SpotForecasts/`

Purpose:
- fetch and normalize third-party Finnish spot-price forecasts for display on `/spot-price`
- current MVP source is the public `vividfog/nordpool-predict-fi` `prediction.json` feed

Read first:
- `SpotForecasts/AGENTS.md`

### Retail premium observations
Directory:
- `RetailPremium/`

Purpose:
- preserve per-contract and per-company spread-over-wholesale observations by semantic price period and curve vintage
- store disclosed Spot premiums exactly and inferred premiums against every candidate futures reference

Read first:
- `RetailPremium/AGENTS.md`

### Price forecasting
Directory:
- `PriceForecasting/`

Purpose:
- calculate separate-term/quantile forecasts from the fixed-basket seven-day FI futures adjustment only (`fixed_term_futures_only_v1`; no historical drift term); curves and features are reused within each build
- evaluate matured forecasts against realized contract-price statistics so model performance can be tracked over time

Read first:
- `PriceForecasting/AGENTS.md`

### Bill comparison ("Maksatko liikaa")
Directory:
- `BillComparison/`

Purpose:
- compare a visitor's electricity bill against active market contracts for the same billing period and consumption
- rank the user's bill alongside market contracts by period cost and annualize savings with a seasonal consumption profile

Read first:
- `BillComparison/AGENTS.md`

Related files outside services:
- `../Livewire/BillComparison.php`
- `../../resources/views/livewire/bill-comparison.blade.php`
- `../DTO/BillComparisonRequest.php`, `BillComparisonResult.php`, `BillComparisonRow.php`

## Documentation rule for this subtree

If you touch files directly under `app/Services/` and they are becoming decision-heavy:
- move them into an appropriately named **feature/domain** subdirectory
- group related services together when they belong to the same area
- create/update a local `AGENTS.md` there
- add a short pointer section to this file
