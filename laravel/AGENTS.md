# AGENTS.md

Laravel-specific guidance for Voltikka agents.

See root `../AGENTS.md` for project overview and architecture. Keep implementation details here, close to the code.

## Annual statistics method

Production uses `annual_cost_as_of_v3` (`CONTRACT_STATISTICS_ANNUAL_METHOD_VERSION`). See
`../tasks/annual-statistics-history-continuity/production-rollout.md` for the rollout's backup and
preservation proof. No automatic rebuild is added. The configuration fallback is still
`annual_cost_legacy_v1`; rebuild/current factory defaults stay v2.

## Data investigation docs

Research/planning documents live in `data-investigation/`; read `data-investigation/AGENTS.md` first. The fixed-term contract price forecasting plan is `data-investigation/price-forecasting-plan.md`; local-only Python model exploration lives under `data-investigation/price-forecasting/`. The production implementation lives under `app/Services/PriceForecasting/`, persists forecasts, and serves `/sahkosopimus/sahkon-hintaennuste` through `app/Livewire/FixedContractPriceForecast.php`.

## Livewire form input boundary

Editable text, number, email, telephone, URL, date/time, and textarea controls use `wire:model.live.blur` (Livewire 4 sends no request for a plain `wire:model.blur`). They must not send requests, validate, recalculate, or normalize on each keystroke. Search and autocomplete controls are marked `data-search-input` and use `wire:model.live.debounce.Nms`; results must update while the visitor types. Discrete controls such as checkboxes, radio buttons, selects, ranges, files, and explicit preset/action buttons can react immediately. Numeric inputs define a non-negative `min` unless the domain is explicitly signed, and Livewire must reject or normalize invalid values before calculation with visible feedback. `tests/Unit/FormInputBlurPolicyTest.php` scans every Blade template and prevents accidental live editable bindings, non-live search bindings, and missing numeric minima. See `app/Livewire/AGENTS.md` for the detailed rule.

Livewire temporary file uploads are closed: `config/livewire.php` sets `temporary_file_upload.rules` to `['prohibited']`, so the signed upload endpoint rejects every file before it stores it. No page uses a Livewire upload (the CMS uploads in the admin panel are normal multipart forms, `app/Filament/AGENTS.md`, "CMS"), but Filament pages (also the public `/admin/login`) include `WithFileUploads`, and scanners used that path to try `.php` uploads (Sentry 154614966, 2026-10-28). A stored file cannot run (Caddy serves only `public/`), but by default one IP could write 60 × 12 MB per minute to the `/app/storage` volume. Do not open the rule for a new upload field: use a multipart form as the CMS does. `tests/Feature/LivewireTemporaryUploadTest.php` covers it.

## Contract replacement system

Voltikka keeps inactive contracts in `electricity_contracts` for historical continuity, SEO cleanup, and long-term price-history stitching.

### Behavior summary
- If a contract is active, `ContractDetail` renders the full contract detail page normally.
- If a contract is inactive and has a trusted replacement chain ending in an active contract, `ContractDetail` returns a **301** redirect to the latest active replacement.
- If a contract is inactive and no trusted replacement exists, `ContractDetail` still renders the normal contract detail page for historical reference with a `noindex` robots meta tag. Its history timeline includes a newest “no longer on sale” status node; because availability transitions are not persisted, the date shown is explicitly the last import date on which Voltikka observed that exact contract (`MAX(price_components.price_date)`), not an asserted expiry date.
- Inactive contract detail pages without a trusted replacement must not be included in the sitemap.
- On the current/live contract detail page, the visible contract history is built from the backward replacement chain so users can see older linked versions, newest first.
- Each link has `replaced_by_linked_on`, the Helsinki date from which it is effective. The linker writes it for new links and never changes it. Historical v3 annual statistics trust a link only from that date; null means not trusted in history. Current pricing, presenters and redirects ignore the date. See `app/Services/ContractReplacement/AGENTS.md`.

Primary implementation:
- `app/Livewire/ContractDetail.php`
- `app/Livewire/AGENTS.md`
- `app/Models/ElectricityContract.php`
- `app/Services/ContractReplacementMatcher.php`
- `app/Services/ContractReplacementLinker.php`

## Public page caching

High-traffic public contract pages use prepared view-data caching rather than full HTML caching.

Primary implementation:
- `app/Livewire/ContractsList.php`
- `app/Livewire/SeoContractsList.php`
- `app/Livewire/ContractDetail.php`
- `app/Services/Caching/ContractPageCacheVersion.php`

Important semantics:
- contract listing and detail pages cache only canonical/default GET payloads, not arbitrary query/filter/Livewire states
- prepared page entries expire at tomorrow and also bust through `ContractPageCacheVersion`, which includes the active `ContractListCacheService` version, current active source/publication identities, and cheap source-table aggregates. Annual list/company prices do not expire at midnight or after 48 hours; rankings reuse those retained prices
- after a complete import and successful required statistics, `ContractPostImportCoordinator` builds and verifies all eight preset payloads plus company/5,000 from that candidate's metrics before one atomic activation. A refresh failure is the required `price_cache_refresh` stage and leaves the prior pointer unchanged. Partial imports and statistics failures do not start replacement
- the coordinator forgets only the owned sitemap key, never flushes the cache store or truncates its table. Tracked prior-generation payloads receive a one-hour grace period after activation. `contracts:cleanup-price-cache` runs every five minutes and physically deletes at most 100 due tracked payload keys across at most 20 generations, with durable manifests/index retry state and an active-generation check under the transition lock. A TTL alone cannot release abandoned MySQL cache rows; failed cleanup cannot undo activation
- `cache:reclaim-expired-files` separately reclaims expired default-FileStore array/object payload bytes. It is dry-run by default; the per-instance minute schedule uses `--apply --scheduled` with a 30-second scan budget and rotating hash shards. It never flushes, deserializes, or unlinks files: locked truncation retains zero-byte inodes for waiting writers. Live/forever values and scalar lock owners stay unchanged. Other stores are no-ops. See `app/Services/Caching/AGENTS.md` for the header-only validation boundary and manual catch-up.
- `contracts:warm-cache --refresh` uses this same staged path. Interpretation/EEX/manual `bumpVersion()` records durable demand without changing the active pointer. A per-instance background `contracts:warm-cache --pending` consumes demand; private candidates bind the demand revision and producer lease before promotion. Retained verified prices survive a newer source/publication pointer, but current availability and compatible classification remain guarded. Strict current-source identity remains required for new builds; relational publication permission is never a canonical eligibility gate. Pure GET/HEAD and automatic initialization are cache-only. Exception (user decision 2026-12-02): ContractDetail prices its own active contract at a non-preset `?kulutus=` on GET and on later Livewire updates, one contract only; see `app/Livewire/AGENTS.md` (`ContractDetail`, "Pricing cache boundary"). Explicit user actions may calculate exact custom values; the consumption calculator prepares the profile before its GET redirect. See `app/Services/Caching/AGENTS.md`.
- only verified typed evidence/generation conflicts retry, with two total attempts and reset request-local calculation state. Automatic HTTP reads never use that budget to calculate prices. Company reads share the budget with their list dependency. Failed candidates require durable retirement; no retry reverses a promoted pointer or loses later demand. Exhausted HTTP conflicts and missing compatible preset caches render plain Finnish 503 with Retry-After and no-store; only those expected typed classes skip automatic reporting. Other exceptions keep normal failure/reporting behavior. See `app/Services/Caching/AGENTS.md`
- full response/HTML caching is intentionally not the first layer because Livewire snapshots/tokens should not be cached blindly
- the publicly cacheable routes in `routes/web.php` remove `StartSession`, `ShareErrorsFromSession` and `PreventRequestForgery`, so they send no cookies. Laravel 13 renamed the web-group CSRF middleware from `ValidateCsrfToken` to `PreventRequestForgery`; removing only the old name leaves the new one in place, and it then fails with "Session store not set on request" on every stateless page
- page-level prepared-data caching is disabled under `app()->runningUnitTests()` to avoid cross-test cache pollution
- contract detail redirects for inactive contracts still happen before view-data caching

### Edge HTML caching vs hashed assets (bounded compatibility)

`app/Http/Middleware/SetPublicCacheHeaders` marks the comparison/detail HTML
`public, max-age=300, s-maxage=3600, stale-while-revalidate=86400`, so a shared edge cache can serve
that HTML for an hour and serve it **stale for a further 24 hours** while it revalidates.

Vite filenames are content-hashed and the Docker image runs a clean `npm run build`. Without
explicit retention, prior assets disappear and stale HTML can lose its styling (observed in July
2026). `vite.config.js` now copies an explicit retained-asset list after the clean build through
`closeBundle`. The source directory is internal: `resources/retained-build-assets/`. Only listed
regular files are copied to `public/build/assets`; documentation is not copied. Existing names
with different bytes, or symlinks, fail the build. The current manifest is not changed.

Retained files: the earlier deployed `app-BE-AUgaZ.css` (110597 bytes; SHA-256
`e27279f29da59bdfc18093c71ee05e6d08d237bd673e9b618a58f4f9e5335528`), and `app-DjVQ2Ja9.css`
(308432 bytes; SHA-256 `762e60df9e096b2428b6c6608bdfd940aa7ff11c35c9c6f00510635f362b1f08`), the CSS
of image `deploy-000001-5ff86c292587`, added with the round 4 listing release (2026-10-23). Its
bytes were fetched from production and matched byte for byte against a clean rebuild of commit
5ff86c2 (with `vendor/` present, because Tailwind scans the vendor pagination views). The manager fetched
its public URL and verified its bytes against the deployed filesystem with read-only SSH for
release `917de212fdc4ef4862903268c3d33ba5cd886e73`. Both deployed JS files are unchanged
in this candidate. The page-feedback release (2026-10-28) adds `app-CSDxisPt.css` (308870 bytes;
SHA-256 `73f1e4adcc62fa0e0acae0d69d0d0ee5819f0eca49ebf2ecc171d59b41e2a3ba`) and `app-Pr_ebGQi.js`
(42427 bytes; SHA-256 `80ff016ecbb8e826212bf9885b0d3626fef63bd9f66873a64e0e1bba71d926e0`), fetched
from the production URLs the live HTML referenced before that release; the JS has no imports. The Google Tag Manager release (2026-10-30) adds `app-DEFJPEAb.css` (311732 bytes; SHA-256 `bfd9f99785376a6f3ada77386f3dfc2bbcfc7de8ddbf831a033e11c5d86b6e62`) and `app-D6-KcsGq.js` (47639 bytes; SHA-256 `3f2a80b570366602042e0da2e5d3158dfe0fadaad503ced2f7046055494743fa`), fetched the same way; the JS has no imports and `contract-price-statistics` assets are unchanged. The cookie consent release (VOL-76, 2026-12-11) adds `app-CNHZ5Os7.css` (330969 bytes; SHA-256 `291220888f753bad73e339c8ab83f8a3b4f52ab9cec28151231fbd482442d4c9`) and `app-NDNeBJ5h.js` (47711 bytes; SHA-256 `8cf0e1773e7c00304dd4c2a3bf859a21a42815e3c504f0d4769843bb2c7c3d82`), fetched the same way from the live production HTML; the JS has no imports. Releases between 2026-10-30 and this one changed the bundles without retaining them, so edge-cached HTML of those releases is not covered. The CMS release (VOL-62) adds `app-DhpHH3TP.css` (334791 bytes; SHA-256 `ee6d8896eb5e71c64288a2091a4f54d86ace40dd810b10520a4d130364a81f47`), fetched the same way on 2026-12-23. The other assets of the live HTML (`app-z3gFudB6.js`, both `contract-price-statistics` files, `market-review-charts-BI7M3hN_.js`) had the same names in a build of the branch, so nothing else is retained. **Another release can come first, so repeat this check just before the CMS release:** when the live HTML names a CSS or JS file that neither the new build nor the retained list has, add that file.
This is bounded compatibility, not automatic coverage for future releases:
retain any other changed prior assets and their needed files before a later release, including JS
imports when applicable. Keep the retained CSS indefinitely; no timed cleanup or cache purge is
part of this change. Never put new bytes behind an old immutable filename. Tests live in
`tests/JavaScript/retained-build-assets.test.js`; build evidence is in
`../tasks/source-validated-energy-rules/retained-assets.md`. Docker's existing `COPY laravel/ .`
and `npm run build` include this hook and source file without an extra command.

`Caddyfile` sends `Cache-Control: public, max-age=31536000, immutable` for `/build/assets/*` only.
Those names are content-hashed so the bytes behind one URL never change; **do not widen the matcher
to `/build/*`**, because `build/manifest.json` has a fixed name and changes on every build. Before
editing `Caddyfile`, validate it with the real runtime — plain `caddy` rejects the `frankenphp`
global option:

```bash
docker run --rm -v "$PWD/Caddyfile:/etc/caddy/Caddyfile:ro" dunglas/frankenphp:1-php8.4 \
  frankenphp validate --config /etc/caddy/Caddyfile --adapter caddyfile
```

## First-party analytics and private admin

Primary files:

- `app/Services/Analytics/AGENTS.md`
- `app/Filament/AGENTS.md`
- `app/Http/Controllers/Api/AnalyticsEventController.php`
- `database/migrations/2026_08_05_000001_create_contract_order_clicks_table.php`
- `database/migrations/2026_08_05_000002_add_is_admin_to_users_table.php`

ContractDetail has two direct seller CTAs. Both send the closed `contract_order_click` event through Beacon with a keepalive fetch fallback and keep the separate GTM data-layer event (forwarded to Plausible). Browser attribution has a strict 30-minute inactivity rule and no visitor or session ID. Server-derived contract, price, and live-rank facts use a versioned signed context with a 96-hour lifetime.

The typed event rows have indefinite retention at the initial release. There is no cleanup job. The private Filament panel is at `/admin`; `users.is_admin` defaults to false, and non-admin credentials cannot enter. The analytics resource is read-only and paginated. Its administrator-only CSV header action streams all stored click rows and every database column through a private, non-cacheable Filament route. Production admin provisioning is an explicit data mutation and never runs as part of deployment.

The installed compatible dependency set is Filament 5.10.2 and Livewire 4.4.7 on Laravel 13 (PHP 8.4). The Laravel 11 -> 12 -> 13 upgrade chain is tracked in `../tasks/laravel-upgrade-chain/`. Composer publishes Filament assets during the Docker build through `filament:upgrade`. Generated Filament public assets are not tracked source files.

## Public contract API

`GET /api/contracts` and `GET /api/contracts/{id}` use canonical-only current pricing when
`CANONICAL_PRICING_ENABLED=true`; they omit relational component resources and expose typed
`current_pricing` plus the canonical `calculated_cost` when consumption is requested. The
feature-off branch keeps the legacy response. See `app/Http/AGENTS.md` for the response and batch
query rules.

## Data model

### Contract source snapshots and automatic interpretation

`app/Services/ContractImport/ContractImporter.php` stores each distinct complete upstream contract payload in `contract_source_snapshots` and each contiguous observation episode in `contract_source_observations` inside one authoritative import transaction. `electricity_contracts.current_source_observation_id` is the only source-currentness rule. `CONTRACT_INTERPRETATION_ENABLED=true` is set in production, so the post-import coordinator sends each observed pointed episode through the fingerprint-idempotent dispatcher after commit, with one failure boundary per observation. An unchanged pointed episode extends. A transition, including A→B→A recurrence, creates a new point episode and atomically moves the pointer. Stored A output is revalidated at the recurrent episode date: valid output rematerializes without another LLM call, while date-sensitive invalid output is superseded and uses one date-scoped fallback fingerprint.

Primary implementation:
- `app/Services/ContractInterpretation/AGENTS.md`
- `app/Services/ContractInterpretation/ContractSourceCanonicalizer.php`
- `app/Models/ContractSourceSnapshot.php`

Important semantics:
- the SHA-256 fingerprint ignores object-key order, harmless string whitespace, and shared SpotFutures market data, but preserves list order
- unchanged payloads update the snapshot's aggregate `last_observed_at` and extend only the pointed episode; meaningful source changes create a new immutable snapshot and a point episode. Snapshot first/last timestamps are legacy aggregate evidence and never select currentness or day coverage
- each import refreshes existing relational contract fields from the current API payload without changing the local contract ID or replacement link
- same-day price components are replaced from the complete current payload, so corrected, removed, and new components do not leave stale rows; source snapshots retain each complete payload version
- before same-day `upsert()`, source components that resolve to the same relational key are collapsed deterministically: keep the first positive-price row, or the first row if none is positive. Same-type rows at *different* non-zero prices never reach this step: the publication gate blocks them (`ContractInterpretation/SourcePriceConflicts`, 2026-12-01). This prevents null-UUID duplicate placeholders from overwriting real prices while preserving valid zero-only package components
- postcode and DSO relationships for fetched contracts are replaced from the current payload instead of remaining additive
- optional legacy short/long descriptions are refreshed only when the API includes those keys; omission does not erase them
- `contract_interpretations` stores strict output, validation errors, schema/prompt/validator provenance, usage, execution state, and the complete initial/correction call history; validator version participates in idempotency so stricter rules cause reanalysis. A transport failure can start a new queue execution, but the job merges and renumbers all earlier persisted `llm_attempts` and recomputes full usage and latency instead of replacing the first execution's history
- deterministic validation failure can cause at most two automatic LLM correction calls before the interpretation fails; corrected output must pass the same full validator
- valid latest output publishes compatible classifications plus current `canonical_pricing`, `canonical_source_consistency`, and `canonical_calculation` JSON, and sets `electricity_contracts.published_interpretation_id`
- each interpretation records `published_fields`; later imports preserve only those canonical fields until a newer interpretation publishes
- new contracts stay inactive until first validation, and changed source prices for interpreted contracts wait for the new validation before relational publication
- durable `relational_pricing_published` gates later activation and relational price writes, so unsafe pricing cannot appear on the next import
- that gate asks only "can the structured components still be trusted as the current disclosed price?" — not "can we total the year from them". It blocks on a named reason: a detected deception, `conflicting` structured pricing, same-type source rows at different prices, or an issue code not classified as harmless (unknown codes block). Each contract withheld for conflicting prices is one Sentry warning Issue for review (`contract-pricing-withheld-conflicting`; see `app/Services/ContractInterpretation/AGENTS.md`). `calculation.status` does not gate at all. Conflating the two closed the gate permanently on all 49 Hybrid contracts on 2026-07-24 and blanked the `hybrid` segment of `/sahkosopimus/tilastot`, because a Hybrid's consumption effect is never quantified by the seller
- because the flag is decided once at publication and read by every later import, relaxing the gate reaches already-published contracts only through `php artisan contracts:republish-gated-pricing` (dry run by default; `--apply` lifts the flags and refills each lost day from its one covering source-observation episode; the selected snapshot must have its own stored valid safe interpretation, and unknown, ambiguous, absent-interpretation, or unsafe coverage stays empty)
- versioned interpretation output is the LLM-validated pricing history; `app/Services/CanonicalPricing/` consumes the published `canonical_*` JSON for phase-aware pricing and the deceptive-pricing label behind `CANONICAL_PRICING_ENABLED` (default off, **true in production** — see `app/Services/CanonicalPricing/AGENTS.md`)
- `CanonicalPricing/PricingMode` snapshots canonical and reset-shift flags once per request/command and owns the expected statistics basis and cache marker. All calculated-cost-dependent caches include `CalculatedCostPayloadSchema::VERSION`; their outer wrapper versions remain independent. Schema v16 invalidates annual-pricing semantic caches once, without rewriting stored interpretations, historical statistics, or old method evidence. A cache schema bump never rebuilds history; when it moves annual totals, plan the history rebuild separately
- annual estimates keep known phases exact and use an explicit latest applicable price or disclosed normal continuation for unknown segments. Unknown future prices alone do not exclude a contract. Gaps never become free energy or extended promo savings. Short terms retain real-term annualization and Hybrids retain all base phases without the consumption effect. No-overflow anniversaries govern relative dates, ordinary fees, and monthly bins; package fees and allowances stay calendar-month scoped. One default flat consumption profile applies across tariffs, with explicit heating/cooling shape. Reset/supplier annual equivalents reconcile with billed energy and costed kWh. See `app/Services/CanonicalPricing/AGENTS.md`
- canonical prices use Household/Both/null VAT-inclusive and Company VAT-excluded conventions. Explicit component VAT is normalized in calculation copies, unknown VAT assumes that target, and inclusive market curves convert once before offsets. Typed tax/estimate facts control copy; LLM summaries are never rendered
- market-reset products (monthly/quarterly/seasonal/other repricing) are annualised by `app/Services/CanonicalPricing/MarketReset/` with a shape-only FI forward-curve shift behind its own `RESET_FORWARD_SHIFT_ENABLED` flag (default off). Cadence `other` uses the quarterly calendar and reference proxy because exact phase boundaries are not published. It must stay a separate flag because `CANONICAL_PRICING_ENABLED` is already on in production; the flag also varies the list/ranking/page cache keys. See `app/Services/CanonicalPricing/MarketReset/AGENTS.md`
- use `php artisan contracts:interpret` to dispatch active contracts' pointed observations; add `--retry-failed`, `--contract=`, or `--include-inactive` when needed. The command can reuse stored output without an OpenRouter key
- historical interpretation backfill is a separate append-only system. `contracts:backfill-historical-interpretations` discovers exact snapshot+component episodes through the deliberate 2026-07-22 cutoff in deterministic 25-contract chunks. Semantic evidence and analysis fingerprints ignore storage IDs, but each episode also stores an exact manifest fingerprint over target dates, snapshot IDs, component composite IDs, and normalized target economic digests. The compact plan includes that fingerprint, apply verifies it before writes, the job recomputes it, and the batched AsOf resolver checks both exact IDs and exact target values. Backcast prose can recover stable classification/mechanism facts only. Addendum v3 and backcast validator v2 bind every numeric billed/package fact one-to-one to a cited exact source component by the normal validator's canonical type mapping, source unit, role, and scoped discount timing; recurring dates and consumption-effect numbers stay null, duplicate billed components fail, and backcast deception is never `detected`. Historical calls use a 300-second timeout and one HTTP attempt. Three model calls fit the 1,000-second historical job envelope, and queue retries handle transport failures. `--dispatch` still requires an API key and `--yes`; output stops at `validated` and never publishes. Eligible pre-cutoff episodes can align semantic methods across the rollout, but component-only dates and genuine evidence/method transitions remain unavailable or gaps. Later dates use immutable source chronology. The public annual method is `annual_cost_as_of_v3` as of 2026-09-22 (v2 was activated on 2026-09-12); retained historical rows keep their stored method. See `../tasks/annual-statistics-v2-rollout/apply-results.md`

### Legacy contract pricing

`app/Services/ContractPriceCalculator.php` owns both feature-off annual pricing and the typed exact-period path used by all bill-comparison surfaces. Both paths resolve rates, legacy Spot detection and the first non-monthly margin, component-scoped discount amounts, supported normalized/upstream units, and inclusive `UntilDate` timing in one place. Exact periods use flat local-day kWh, 85/15 Time and winter-day splits, actual winter dates, realized with-VAT Spot averages, and day/30 ordinary fees. `BillComparisonService` keeps queries, consumption-cap policy, annualization, and canonical fail-closed behavior, but does not calculate relational rates itself. Its legacy annual estimate anchors promotion timing at the bill start. The immutable constructor option `ContractPriceCalculator(uniformSeasonalConsumption: true)` is used only for the v2 historical relational fallback to select the flat default profile; default legacy and v1 behavior remain unchanged. V2 relational results remain observed evidence, never fabricated canonical results. Missing or unidentified energy is unavailable; fully disclosed zero energy remains valid.

### Contract price statistics

Voltikka stores daily contract-price trend data for `/sahkosopimus/tilastot`.

Primary tables:
- `contract_price_snapshots` — one daily row per included contract with normalized component prices and annual-cost estimates for 2000/5000/18000 kWh.
- `contract_price_annual_costs` — versioned annual-only rows by date, contract, consumption, and method; current canonical collection selects configured v3 beside retained v1/v2.
- `contract_price_daily_statistics` — aggregate daily min/p20/average/p80/max rows by segment, metric, and method version.

Primary implementation:
- `app/Services/ContractStatistics/ContractPriceStatisticsService.php`
- `app/Services/ContractStatistics/AGENTS.md`
- `app/Console/Commands/CalculateContractPriceStatistics.php`
- `app/Console/Commands/BackfillContractPriceStatistics.php`
- `app/Livewire/ContractPriceStatistics.php`

Commands:
```bash
php artisan contracts:calculate-price-statistics --overwrite
php artisan contracts:backfill-price-statistics --from=2025-01-01 --to=2026-04-29 --overwrite
php artisan contracts:rebuild-annual-cost-statistics --from=2025-01-01 --to=2026-04-29 --method=annual_cost_as_of_v2 --baseline=annual_cost_as_of_v1
# Planned full-date apply only after explicit approval and a verified full backup:
php artisan contracts:rebuild-annual-cost-statistics --date=2026-04-29 --method=annual_cost_as_of_v2 --baseline=annual_cost_as_of_v1 --apply
```

Important semantics:
- future daily calculations are run during `contracts:fetch` and use `active_contracts`; in canonical mode all current numeric metrics and measured offer state come from batched typed canonical outcomes and no `price_components` query runs
- `/sahkosopimus/tilastot` serves cached prepared view data per period + consumption. Its v22 key and source fingerprint include the configured active annual method. Production uses `annual_cost_as_of_v3`. V1 remains retained at 2026-09-11 with its snapshot joins preserved; historical snapshots and price components are unchanged. See `../tasks/annual-statistics-v2-rollout/apply-results.md` for the v2 apply proof. Current canonical collection selects v3 only when active-method configuration is exactly `annual_cost_as_of_v3`; all other configurations keep the existing v2 producer. The backup, reviewed-apply, and separate method-switch approval safeguards in `../tasks/annual-statistics-correction/rollout.md` still apply; a rollback selects dated retained v1. Deployment never applies a historical rebuild automatically. A rebuild is nevertheless a required, planned step of each annual method change: see "History follows the current method" in `app/Services/ContractStatistics/AGENTS.md`
- the contract post-import coordinator calls `ContractPriceStatisticsService::calculateForDate()` before optional percentile badge thresholds so `/sahkosopimus/tilastot` continues to advance even if percentile recalculation fails; it captures exact start and completion timestamps immediately around this call for the morning freshness checkpoint
- `contracts:warm-price-statistics-cache` queues `App\Jobs\WarmContractPriceStatisticsCache` by default; use `--sync` only for manual immediate warming/tests. The contract post-import coordinator dispatches that job directly for weekly/5 000 after successful statistics; `spot:fetch` also queues it after source data updates.
- Production containers start `php -d memory_limit=512M artisan queue:work --queue=default,historical-interpretation --timeout=1020 --tries=3 --max-time=3600 --memory=256` through root `supervisord.conf`. The worker has its own 512 MB PHP limit (`-d memory_limit=512M`; the web requests keep 128 MB) and `--memory=256` makes it exit after a job once it holds 256 MB, so Supervisor starts a fresh process before PHP's fatal limit. With the old 128 MB limit, which equalled Laravel's default `--memory=128`, the graceful check never fired: from 2026-11-19 the worker died almost every morning in the first `WarmContractPriceStatisticsCache` job after a long run of `AnalyzeContractSourceSnapshot` jobs in the same process, and the warm waited for `retry_after` (about 17 min; Sentry VOLTIKKA-5F). The same job finishes in about 7 s in a fresh process. Database queue `retry_after` has a code-enforced minimum of 1,050 seconds. A lower environment value cannot release a job while it still runs. Laravel checks `--max-time` between jobs, so the current job finishes before Supervisor starts a fresh worker. The default queue has priority, and historical interpretation uses its isolated queue. Historical model calls have a separate 300-second total timeout and one HTTP attempt. One initial call plus two repair calls stays below the 1,000-second historical job timeout. Other job-level timeouts stay unchanged. Queued cache warmers and contract interpretation depend on that worker running.
- historical backfills infer availability from `price_components.price_date` and always store observed seller evidence; `pricing_basis` distinguishes these rows from canonical forward calculations in the page and CSV
- the version-aware AsOf historical core uses the union of exact-date snapshot and component contract identities. A component-only identity has no safe historical classification, so it yields exactly three typed `missing_historical_snapshot_identity` exclusions under `unclassified`; snapshot-only canonical evidence remains eligible. It first uses one unambiguous covering source snapshot and a parser-valid interpretation completed by that date. Approved explicit v3 reconstruction instead selects the latest exact-source interpretation that passes full stored-profile validation against that payload and target date, independent of completion relative to target. Unsupported calendar/relative-date proof stays unresolved; rejected candidate IDs and target-validation flags are retained. Selected-time ties fail closed. Typed completion/retrospective provenance and explicit legacy NULL observation-binding flags remain. This supersedes the processing-dependent timely/first-later rule. It never imports later seller facts/prices, current peers, a later different source or future curves; missing output stays unresolved. V1/v2 and strict resolver defaults are unchanged. Explicit v3 uses dated left-censored exact-contract anchors and exact-date supplier/reset premium evidence with shared Current candidate/calculation semantics with explicit historical dates. V1/v2 stay Historical. No current pointer, company or premium-store reads supply v3 evidence. Exact historical payload campaign proof is shared through a pure extractor; V5 source rules fail closed until dated validation exists. Historical v3 builds anchors across trusted replacement lineage, using links dated on or before the target; older absent donors remain unsupported. No full-store amount equality or forecast improvement is claimed. V3 compares full dated energy signatures independent of fees, with no raw fallback over missing/invalid covering source output; see the statistics context for the exact boundaries. Only when no source observation covers the date can one current-builder dedicated historical episode supply canonical data. The episode must contain the exact target snapshot and sorted component composite identities, and exactly one validated current-contract historical analysis must pass a fresh parser check. It batches components, chronology, both interpretation stores, exact-target Spot assumptions, and supplier episode anchors. It does not read active contracts, current canonical columns, prose, or current interpretation pointers. `contracts:rebuild-annual-cost-statistics` selects snapshot/component dates plus retained baseline dates. It defaults to v2 preview against the stored active method and compares before any write, including baseline=target. Partial previews use the same deterministic contract universe for both sides; output reports matched/new/lost aggregates and contract-consumption coverage. Apply accepts v2 or explicit v3, replaces only that method, and rejects partial selectors, empty evidence, or incomplete three-consumption identity sets before replacement. The command default stays v2 while production active/public method is v3; the current producer selects v3 only under explicit active-v3 configuration. No automatic rebuild is added. V1 hold branches remain diagnostic, not frozen original mathematics. V2 uses canonical reset estimates and date-safe supplier seasonal inputs. Old null annual masks are recoverable only from selected immutable source payloads with proven bounds or explicit unrestricted bounds; unknown retrospective limits stay unavailable. A Company-only selected source produces a household conflict. Current contract fields cannot supply these dated proofs. Canonical current daily calculation instead adapts the exact already-calculated public canonical outcomes after snapshots exist, with one batched current-pointer provenance query and no `price_components` query, and writes the selected v2/v3 method. The factory defaults to v2 and accepts explicit v2/v3 only. The service captures v3 only for exact active-v3 configuration, otherwise v2, and shares that method with factory and writer inside the same date transaction. Inactive v1/v2 annual and aggregate financial rows remain byte-identical. The annual table has no compatibility-snapshot foreign key, but replacement can leave old snapshot IDs in provenance stale and remove company date/contract joins; avoid overwriting the last retained v1 date. Feature-off and historical observed calculations do not run the current adapter. Public readers remain method-isolated
- `ContractStatisticsSegmentClassifier` owns the one basis-aware segment rule and label map. Canonical card facts map quarterly resets to `quarterly` (`Kvartaalisähkö`) and monthly/seasonal/other resets to `market_reset` (`Jaksoittain vaihtuva hinta`), with Spot and reset-over-Hybrid precedence from `PricingBucket`. Observed rows keep the old text-first `quarterly` rule and are never rewritten
- all public annual-cost consumers explicitly select the configured active annual method. `annual_cost_as_of_v3` is active in production. Unit consumers explicitly select `unit_statistics_v1`; mixed queries use the model scope that combines those two branches. Canonical flag on still requires `canonical_calculation` for current unit data, while feature-off requires `observed_seller_data`. Annual panels use their own latest eligible active-method endpoint, no later than the unit endpoint, with the expected basis or `mixed_evidence`. Older retained annual values show their date and historical copy; feature-off cannot expose stale canonical AsOf rows. Stored compatibility stays strict for audit. Public aggregate median charts include the actual AsOf version in their display key and derive a display regime from the dominant estimate method family in valid AsOf basis counts, so minority changes and near ties between the own-reference and comparable-premium forward variants do not split a line, but dominant transitions to a real fallback still do. Weekly/monthly statistics series append the latest daily median at its exact date and show point markers. Daily charts mark only each series' latest non-null point, so a current isolated value remains visible without covering the dense history in dots. Company comparison branches by the active method: legacy keeps snapshot annual columns, while all AsOf versions read seller totals only from exact-active-method `contract_price_annual_costs` and require same-date market rows. A retained canonical company pair behind unit collection uses historical dated copy and no current Spot benchmarks. Both consumption-calculator queries also filter the active annual method
- one pricing basis owns each newly calculated date: inside the calculation transaction, the target date loses opposite-basis snapshots and the run's own prior snapshots before aggregates are rebuilt; this removes stale canonical exclusions without deleting other dates. The base legacy/current cleanup replaces only `unit_statistics_v1` and `annual_cost_legacy_v1` daily rows. The current canonical adapter separately replaces only its selected v2/v3 method within that transaction; inactive v1/v2 financial rows survive
- missing contract rows for a date are excluded; prices are not carried forward
- spot contracts store both supplier margin and total spot energy price (`stored spot average + margin`)
- current canonical collection also persists the seller-set energy-price index from national household direct General rates. It is consumption-independent, excludes Spot/Time/Season/packages from the overall value, keeps Hybrid base price separate, normalizes duplicate offers to one supplier observation per family, and combines fixed-term/open-ended/market-reset families with frozen launch weights. Feature-off ownership removes same-date index rows. See `app/Services/ContractStatistics/AGENTS.md`

### Fixed-term price forecasts

Voltikka stores fixed-term price forecasts for the public `/sahkosopimus/sahkon-hintaennuste` page and later accuracy evaluation.

Primary files:
- `app/Services/PriceForecasting/AGENTS.md`
- `app/Models/FixedContractPriceForecast.php`
- `app/Console/Commands/RunFixedContractPriceForecasts.php`
- `app/Console/Commands/EvaluateFixedContractPriceForecasts.php`

Commands:
```bash
php artisan forecasting:run-fixed-contracts --as-of=today --horizon=30
php artisan forecasting:evaluate-fixed-contracts --as-of=today
php artisan forecasting:report-fixed-contracts  # Read-only stored median evaluation summary
```
The Laravel scheduler fallback runs independent five-minute background `--scheduled` generation ticks from 07:30 through the 12:00 Europe/Helsinki deadline; retail collection starts at 07:15. The fallback evaluates at 07:45; in production the Temporal `ContractImport` workflow runs the evaluation right after the import and its completion checks. The cron window sets the fallback start: `MorningConsumerExecution` has no lower clock bound since phase 2, so after the morning cut-over the Temporal `MorningChain` starts both consumers when EEX and the contract import have ended. `MorningFreshness/MorningConsumerExecution` stores per-consumer/date owner UUIDs and terminal outcomes in the existing checkpoints. It shares exclusion with manual writers, never expires running ownership, keeps dependency waiting quiet, and records one deadline alert independently of a live writer. Output transactions check ownership; interrupted or failed work requires inspection. Dry runs never claim or write. Pure option/date validation runs before claims, so invalid manual arguments cannot block a corrected invocation. Same-episode retail republication can extend dates while retaining the original immutable interpretation ID, with source and economic compatibility still required. See `app/Services/MorningFreshness/AGENTS.md` for scope and recovery limits. EEX collection stays unchanged for its other consumers. Forecast freshness requires the full current contract checkpoint, relevant fixed-term observation/publication evidence, current expected-basis unit statistics and publication-before-statistics order. It again requires the same-day EEX checkpoint, current-run prior-date FI Base proof and recent prior-date FI Base data for the futures-adjusted model. Retail-premium freshness keeps exactly the same EEX requirements. Publication-order-only failure can trigger non-dry current statistics overwrite from all active contracts followed by the complete gate recheck; no new deployment-time generation is added.

Important semantics:
- `fixed_term_futures_only_v1` is the generation default (2026-10-16). For each 6/12/24-month term, quantile and horizon, add only the fixed-basket seven-day FI futures ridge-1 contribution to current price. The old expanding-mean drift term is saved as unapplied diagnostic metadata; see `app/Services/PriceForecasting/AGENTS.md` for why it was removed. Full and feature cohorts independently need max(20, configured minimum) unique starts, targets strictly before issue. Missing futures omits the row. No rolling-window tuning, extra predictors or legacy gap/fair-price calculation. Curves load once per build; feature reuse is build-local.
- Current and history use unit_statistics_v1 only. Current input requires PricingMode's basis on the issue date. Latest ID owns each date before finite validation. Canonical presence through issue, including invalid values, establishes each term's observed-prefix/canonical-continuation boundary. Both pair endpoints must share a basis; reject missing dates, seam crossings and current/future targets. No observed fallback after the boundary; no annual-method gate. Zero and negative finite values remain valid.
- Save full mean, full/feature cohort counts/bounds/basis, feature mean/population std/retail delta mean/slope/contribution, ridge/lag/VAT/policy, current/lag trade dates and basket bounds/coverage. Current retail provenance and transition remain. Confidence uses current-basis full pairs at unchanged 120/365 thresholds, not prediction probability.
- Legacy financial/futures database diagnostics remain null. Real fixed-basket facts live in clearly named feature metadata. Existing nullable columns suffice; this release adds no migration or backfill.
- Every non-current model name is rejected before freshness recovery. Reruns use exact calendar-date identity and skip existing rows unless overwrite is requested; completed rows remain unchanged even with overwrite. Old model rows remain intact.
- Evaluation retains saved basis/unit method/direction threshold, exact-date actuals, legacy defaults, same-basis provenance and unchanged-price error baseline. Completed rows are never relabelled. Dry run and ID-ordered chunks remain. The bounded read-only median report keeps compatible model/horizon/term/basis/method/threshold groups, valid n, unique issue days, named skips, four outcomes and unchanged-direction baseline. No current-statistics refetch or report write.
- Qualified public outlooks use ForecastOutlook saved directions, not consumer_signal timing advice. Visible uncertainty and stored dates/horizon remain. Copy/schema explain contract-price development and wholesale prices in plain Finnish, with one short visible uncertainty notice on the forecast page. Technical fitting details stay in service documentation, not main copy. Legacy financial diagnostics are omitted; crossed quantiles have an explicit notice and are never sorted. The article keeps its ordered-distribution guard; median teasers remain independent.
- Public eligibility/cache identity uses configured model and expected current basis. A switch hides old forecasts until eligible new rows exist. Offered-price history remains separate and complete. Previous gap/research results are historical evidence, not a score for the expanding production variant.
- Recheck environment pins and freshness before release. A model switch hides old forecasts until the next scheduled generation creates eligible rows. Switching the generation model is a production data change: the next scheduled `MorningChain` run writes the new model's forecasts. So the approval comes before the deploy, and the request carries a dry run for the target date. Until TB-63 configures Voltikka's release guard, that approval is the user's. See `../tasks/futures-adjusted-forecast-release/` for the 123-median/two-run isolated replay and independent nine-lane arithmetic checks. Export history starts April 8; production history starts January 21, so exact production values differ. Quantile formula tests do not establish measured quantile accuracy.

### `electricity_contracts.replaced_by_contract_id`
- Nullable FK to `electricity_contracts.id`
- Points forward from an old contract to the contract that replaced it
- Only high-confidence links are persisted automatically
- Existing links are preserved so chains can grow over time instead of being rewritten
- `replaced_by_linked_on` (nullable date, Europe/Helsinki): the day the link became effective. Set by the linker for new links; migration `2026_10_16_000001` derived existing dates (max(successor first seen, predecessor last seen) + 1 day). The shared lineage API takes an optional as-of date; only historical v3 statistics pass it

Typical chain:
- `A -> B -> C`
- if `C` is active, requests for `A` and `B` should resolve to `C`

Migration:
- `database/migrations/2026_04_21_000001_add_replaced_by_contract_id_to_electricity_contracts.php`

## Matching algorithm

The matcher is deliberately conservative.

### Hard candidate filters
A replacement candidate must match the inactive contract on:
- `company_name`
- `contract_type`
- `metering`
- `pricing_model`
- `target_group`
- `fixed_time_range` when `contract_type === 'FixedTerm'`

### Name scoring
After structural filtering, candidates are scored with normalized-name signals:
- base token overlap after stripping promo/noise text
- identity token overlap for core product labels like `duo`, `varma`, `joustosahko`, `vire`, `verraton`
- profile token overlap for important variant words like `tuuli`, `aurinko`, `vesi`, `fossiilivapaa`, `yrityksille`
- full-string similarity
- compact/base-string similarity

### Noise/promo tolerance
The matcher tolerates marketing differences such as:
- `0 € perusmaksu`
- `ensimmäiset 3 kk`
- `-50 %`
- similar campaign wording

It should **not** blindly collapse materially different product variants when variant/profile tokens diverge.

### Confidence levels
- `high`: safe to persist automatically
- `medium`: plausible candidate, review before persisting
- `low`: do not persist; contract should remain 410 unless manually linked

## Sitemap

- `/sitemap.xml` is generated by `app/Services/SitemapService.php` and cached by `SitemapController` with `SitemapService::CACHE_KEY`, together with the CMS `tree_version`; an entry of another version is built again. Clients revalidate it with an ETag (`max-age=0`), so a publication is visible at once.
- CMS articles and categories come from `app/Services/Cms/CmsSitemap.php`, not from the lists in `SitemapService`.
- `/sahkosopimus/tilastot` is a canonical statistics page and must remain in `getMainPageUrls()`.
- If production shows stale sitemap XML after adding/removing pages, clear or bump `SitemapService::CACHE_KEY`; `sitemap:generate` also forgets this cache key. It writes its copy to `storage/app/sitemap.xml`. Never write a `public/sitemap.xml`: the web server answers with that file before Laravel, so a publication would no longer change the sitemap.

## Time zone

`APP_TIMEZONE` is `UTC` in production, in local development (`.env.example`) and in tests
(`phpunit.xml` forces it), so `now()` and every datetime column hold the same UTC wall-clock time
everywhere (user decision 2026-11-21). Helsinki dates and times are computed explicitly with
`'Europe/Helsinki'`. Never pass a Helsinki Carbon value to a datetime column: Eloquent stores its
wall-clock time without converting it (the `recorded_at` defect fixed on 2026-11-21, see
`app/Services/MorningFreshness/AGENTS.md`). Before 2026-11-21 the local `.env.example` used
`Europe/Helsinki`, so a local database written by local runs before that date holds Helsinki times.

## Test isolation

`phpunit.xml` forces `CONTRACT_STATISTICS_ANNUAL_METHOD_VERSION=annual_cost_legacy_v1`, matching
the config default, alongside the two forced-off pricing flags. AsOf tests opt in through
`config()->set()`. This prevents a local `.env` with production's AsOf method from changing legacy
fixture results. It is test-only and does not change production configuration.

Tests whose fixtures or readers use today's date fix the clock (`Carbon::setTestNow()` in the test
or `setUp`, reset in `tearDown`). Five tests used the real clock and started to fail on 2026-11-28
and 2026-11-29, though no code had changed: the home trend's 180-day window dropped their June
fixtures, and on some dates the month fractions of a flat 5,000 kWh total add up to
`299.99999999999994`, not 300.

SQLite has no ALTER COLUMN: a `->change()` migration rebuilds the table and drops its triggers. A
column change on a table with SQLite triggers must recreate them in the same migration, as
`2026_11_19_000001` does for the consumption range triggers of `2026_07_31_000001` (MySQL keeps
its CHECK constraint through MODIFY).

## Frontend behavior

### Public methodology

`resources/views/livewire/about-page.blade.php#menetelma` explains the annual estimation policy.
The simple fixed-price formula divides snt/kWh × kWh by 100 to get euros. Copy distinguishes known
phases, unknown continuations, real-term annualization, Hybrid base-only costs, calendar packages,
audience VAT, and futures with a more uncertain equal day/night price fallback (not equal hourly
customer usage). The visible note directly after the heading explains unequal price certainty,
not a bill promise or a guaranteed cheapest ranking; fully known fixed-price arithmetic stays clear.
Default consumption is flat, not always winter-heavy; 85/15 belongs to basic Time-tariff usage only.
Reset copy describes a retail-price change with wholesale movement from the known period's pricing
context, not a wholesale replacement price or supplier profit. Short-term examples are illustrative;
savings compare the same contract's normal price and stay real-term for short contracts. Retrieval
schedules do not promise freshness. Futures are explained once; EEX covers Spot annual estimates too.
Reuse the existing layout and typed assumptions; do not render an LLM summary. Focused coverage is
in `tests/Feature/AboutPageMethodologyTest.php`, including visible-note order and optional history.

### Asset loading

`resources/views/layouts/app.blade.php` relies on Laravel Vite's generated CSS preload/modulepreload tags and Livewire's own versioned script tag. Do not add a manual `as="script"` preload for the Vite module: its request mode differs from the module request and can cause a duplicate download. Do not preload an unversioned `/vendor/livewire/livewire.min.js`; Livewire emits the versioned file it actually executes. `tests/Feature/LayoutAssetLoadingTest.php` guards both rules.

The Livewire JavaScript is published into git (`public/vendor/livewire/`), and the page loads that copy, not the package copy. It must match the installed Livewire PHP version: from August to 2026-10-20 it stayed at an older build while Livewire was updated, and the browser warned "The published Livewire assets are out of date". `composer.json` `post-update-cmd` now republishes the `livewire:assets` tag on each `composer update`; commit the changed files with the lock file. `public/vendor/livewire/manifest.json` must equal `vendor/livewire/livewire/dist/manifest.json`.

### Global page navigation feedback

`resources/views/layouts/app.blade.php` shows an immediate page-loading indicator for normal same-origin link navigation. Same-document hash links (for example `/sahkosopimus/tilastot?kulutus=5000#viittaa`) must not start or leave this indicator active, because no page or Livewire request is expected. Keep the hash-only `click`/`popstate`/`hashchange` guards in sync if changing navigation feedback.

Desktop dropdown menus live in `resources/views/components/site/topbar.blade.php` (redesign shell). They are Alpine children that open on hover and on keyboard focus (`focusin`; `focusout` to outside and Escape close them). Keep their absolute dropdown panels physically touching the trigger: the panel's transparent top padding (`.vk-nav-panel` in `resources/css/redesign-shell.css`) fills the space down from the trigger, with no margin gap. Otherwise moving the pointer from the trigger to secondary menu items can close the panel before click and make navigation feel like the first/top item was clicked.

### Site shell (redesign)

The layout renders `<x-site.topbar :tone="$heroTone ?? null" />` and `<x-site.footer />`. A page with a painted hero passes `heroTone` ('dark' | 'light', from `App\Support\Season::heroTone()`) in its layout data, never inside a prepared-data cache; the top bar is then transparent and absolute over the hero (z-40). Without `heroTone` the same bar sits in the flow on a night band with the dark tone. The phone bar is 64px high because redesigned hero content starts at 96px. Keep the ids `site-desktop-nav` / `site-mobile-nav` (nav-pending script) and both `<x-header-spot-price-shell />` instances (the loader fills every `[data-header-spot-price]`; spot price colours come from the tone variables). `<main>` uses `overflow-x: clip` so one wide page block cannot scroll the page sideways while `position: sticky` still works. The footer scene follows the season (`Season::art('footer')`) and loads lazily. The Preferred Sources strip keeps its Alpine/analytics/fallback contract; only its look changed (round 4, 2026-10-23, option A: a small notice-board picture 190 × 74, desktop only and never downloaded below 1024; a display title with the reason; an inked fox-deep text action with the same box in the loading, ready and fallback states; no heading element and no boxed button. `PreferredSourceActionStripTest` checks that it directly follows the hero `<section>` and keeps that shape). The listing hero shade is darker in the dark tone and adds a local shade behind the right-hand key figure, so its caption keeps 4.5:1 on bright sunset plates.

### Open Graph share images

`layouts/app.blade.php` renders `og:image` (+ type, 1200 × 630 size and a default alt text) and the `twitter:*` large-card tags for every page. By default the image URL is `App\Support\Season::ogImage($ogArt ?? null)`; a page with its own share image instead passes `ogImageUrl` (a 1200 × 630 JPEG) and `ogImageAlt` (used for both `og:image:alt` and `twitter:image:alt`), so far the song page (below) and CMS articles with a `social_image`. Seasonal default: a page puts `'ogArt' => '<hero art name>'` in its layout data next to `heroTone` (outside any prepared-data cache, because the season can change while a payload is cached). Pages whose art has no share image, and pages that pass none, get the home hero of the season; `og/default.jpg` is the last fallback. The default alt text stays fixed on purpose: the page title can contain a price, and the image never does. Files: `public/images/og/<art>-<season>.jpg`, built by `scripts/design-art/og.sh` (the list of art names lives there). Tests: `tests/Feature/OpenGraphImageTest.php` (its `assertShareImage()` is reused by the contract, company and city page tests) and `tests/Unit/SeasonTest.php`.

### Long-read pages and the 404 page (redesign)

`/tietoa`, `/tietosuoja`, `/kayttoehdot`, both `kannattaako-*` guides, every CMS article and the 404 page share `x-site.longread-hero` (variants tietoa | legal | article | 404), `x-site.longread-toc` (numbered, sticky section list with a small scroll check) and `resources/css/redesign-longread.css`. Rules that tests or behaviour depend on:

- `resources/views/errors/404.blade.php` renders `x-site.longread-404` inside `layouts.app`. The footer reads a cached contract count from the database, so the view renders the layout inside `try`; on any failure it returns the same content in a minimal page. Status stays 404 (`tests/Feature/NotFoundPageTest.php`). The lead's weather word follows the season (lumeen / sulamisveteen / saniaisiin / lehtien alle).
- On `/sahkosopimus/kannattaako-porssisahko` the drop-cap short answer comes before the section list in the DOM (the test asserts "Lyhyt vastaus" before "Tässä artikkelissa"); the grid (`.vk-lr-layout:has(> .vk-lr-lead)`) still draws the list at the left.
- The views of the fixed-term guide (`resources/views/guides/fixed-term/`) must contain no literal `<svg` (test): use `x-ink.*` components for marks.
- Article chart colours come from design tokens at runtime (`getComputedStyle`) because the canvas cannot read CSS variables. The uPlot comparison chart gets `leadStroke` (= `--color-cat-spot`) in `ArticleContractPriceComparisonChart::getLeadChartPayloadProperty()`, outside the prepared-data cache; its non-lead colours stay in `resources/js/contract-price-statistics.js` (shared with `/sahkosopimus/tilastot`).
- `x-methodology-byline` has an opt-in `inked` prop; without it the output is the original markup.
- Publisher identity (user decision 2026-10-31): the site names its maintainer, Seppo Puusa (LinkedIn link on `/tietoa#yllapito`), and the operating company Breezily OÜ. The earlier anonymous "yksityishenkilön ylläpitämä" copy is gone. The values live once as `AboutPage::MAINTAINER_*` / `COMPANY_*` constants; `x-site.company-details` renders the legal block on `/tietoa#yhteys`, `/tietosuoja#rekisterinpitaja` (GDPR controller identity) and `/kayttoehdot#yhteys`. `AboutPage::maintainerSchema()` is the Organization `founder` and the article JSON-LD `author`; `companySchema()` is the `parentOrganization`. The contact email stays the Gmail address. Test: `tests/Feature/PublisherIdentityTest.php`.
- `/tietosuoja#toimittajat` (VOL-58) is the privacy notice for journalists in press-db and the outreach email; every first outreach message's opt-out line links to that anchor, so keep the id. Its facts (data, sources, retention until an erasure request, no new conversation after 120 days without an article, 90-day address recheck, processors including DataForSEO, Firecrawl and Task Buddy, deletion, Gmail's 30-day trash, and backups) come from `../press-db/README.md` and `../press-db/AGENTS.md`; the backup period ("viimeistään noin kolmen vuoden") follows the `cleanup` block of `config/backup.php` plus the bucket's 30-day soft delete. Change the copy when those rules change. Test: `tests/Feature/PrivacyPolicyJournalistSectionTest.php`.
- Song page `/artikkeli/vartti-kerrallaan` (VOL-61; `/vartti-kerrallaan` is one 301 to it): the bundled CMS article `resources/cms/bundled/article-vartti-kerrallaan.json`. Its `video` block uses the market review's click-to-load `x-market-review.video`; its `lyrics` block feeds both the page and the `MusicRecording` JSON-LD. The video facts (YouTube id, upload date, length) match the upload of 2026-12-07; the poster and share image are bundled assets in `public/images/songs/vartti-kerrallaan/`. Figures in the notes were checked in the local database (5.1.2024 19–20 189,6 c/kWh alv 0; 27.12.2024 FI 0,26 / EE 14,1 c/kWh; 24.11.2023 ten hours at −50 c/kWh). Test: `tests/Feature/VarttiKerrallaanPageTest.php`.

### Monthly market review page (`/markkinakatsaus`)

Built from the Paper page "Markkinakatsaus · sivu" (desktop board; no phone board yet, so the ledgers stack below 768/1024px by CSS judgement). URL rules are user decisions of 2026-11-06 (`../market-review/decisions.md`, "URLs"):

- `/markkinakatsaus` renders the latest visible review in full (200, no redirect). `/markkinakatsaus/YYYY-MM` renders one review. **Both are self-canonical**, also while the dated review is the latest; the user accepts the one-month duplicate. `/markkinakatsaus/YYYY-MM.csv` downloads that review's frozen key figures. Unknown or malformed months return 404.
- **From December 2026 a review is a CMS document with an imported data bundle** (VOL-62); October and November 2026 stay in the code as the bullets below say, and their output must not change (`CmsReviewTest` pins the article and CSV of both). `App\Support\MarketReviews` is the one reader for the page, CSV, home row, menu, archive and sitemap: it merges the two sources, newest first, and a month in the config cannot be published from the CMS. How an edition is made: `../market-review/AGENTS.md`; rules: `app/Services/Cms/AGENTS.md`, "Market reviews".
- The list of the older reviews is `config/market_reviews.php`. A review with `draft => true` returns 404 (page and CSV), is not in the sitemap and is not in the Sähködata menu, unless `market_reviews.show_drafts` is on (`MARKET_REVIEW_SHOW_DRAFTS`, default only `APP_ENV=local`). `published()` never contains a draft, so the sitemap cannot list one even when drafts are shown. Publishing = set `draft` to false and deploy.
- Each older review is frozen: its body is its own Blade view `resources/views/market-reviews/<month>.blade.php` with literal copy and figures, its chart data is `resources/market-reviews/<month>/kuva-*.json` (written by `../market-review/tools/site_payloads.py`), and its CSV is `resources/market-reviews/<month>/luvut.csv`. Do not change a published figure without a dated correction note; `site_payloads.py` refuses to overwrite existing chart files (`--force` only before publication), and `MarketReviewPageTest` pins the October index range (30.9.–31.10., 1.10. a gap) and the four October changes. Live tables (Fingrid, Datahub) are corrected later, which is why nothing is read from the database at request time.
- Charts are interactive like the rest of the site, not static images. Bars (kuva 1 bill outlook, kuva 2 daily price + wind + temperature panels on one shared x axis) use Chart.js from the article CDN script and `resources/js/market-review-charts.js` (Vite input; colours from tokens at runtime; `grouped: false` on the stacked-panel bars, else Chart.js draws them side by side at a third of the width). The price index (kuva 3) uses the shared uPlot renderer `data-line-chart="seller-set-index"` with the ink skin and the same rows, filters and label-to-colour rule as `/sahkosopimus/tilastot`, but **daily values of the review month plus the last day of the previous month** (user decisions 2026-11-06): a monthly change on the page is measured from that start value (30.9.) to the last day of the month, from stored values, rounding only the result. A day without a value is a gap (2026-10-01, the quarterly reset day), so every day has a marker; the lone start value would be invisible otherwise. No `data-chart-now` label: a frozen chart has no "nyt". Legend labels pick the colours (`inkSeriesStyle()` / `x-ink.series-line`). Every figure has the same data as a table in a closed disclosure (`x-market-review.figure` slot `table`).
- Review video (user decision 2026-11-06): `x-market-review.video`, full content width directly after the Preferred Sources strip (the strip must stay directly after the hero). Settings in the review's `video` entry in `config/market_reviews.php` (`youtube_id`, `uploaded_on`, `duration`, poster files in `public/images/market-reviews/<month>/`). The page shows only our copy of the YouTube thumbnail; the player (`youtube-nocookie.com`, autoplay) is in an Alpine `<template x-if>` and loads only after a click, so there is no YouTube request or cookie before it. Without JavaScript the poster links to youtube.com. No `youtube_id`: no block (on a draft the poster shows with a "YouTube-tunnus puuttuu" note). `VideoObject` JSON-LD only with both `youtube_id` and `uploaded_on`.
- Home page row (user decision 2026-11-06): `x-market-review.home-feature` is the first block of the home page body, directly under the Preferred Sources strip, in the "Maksatko sähköstäsi liikaa?" row pattern (`.home-bill-row`). It reads `MarketReviews::latest()` (in production the latest published review), so each new edition replaces it; no review, no row. Its line is the edition's `teaser`; "Katso video" links to `/markkinakatsaus#video` (the video block has `id="video"`).
- The CSV must not hold EEX futures values (EEX terms allow only a few quoted values with source and date). The page quotes a few futures values in the text.
- SEO heading (user decision 2026-11-06): the one H1 is the keyword heading "Sähkömarkkinakatsaus <kuukausi vuosi>", drawn as the kicker line (`.mr-h1` inherits the kicker type; the "·" separators are CSS content, so the H1 text has none). The display title ("Halpa lokakuu, kallis talvi") is a `<p class="vk-lr-title">` with the same look. The `<title>` and Article headline also start with the keyword phrase.
- Shell: `App\Livewire\MarketReview` + `resources/views/livewire/market-review.blade.php` (the article long-read hero with the fireside fox, the Preferred Sources strip after it, breadcrumbs, and a one-line link to the latest review on an older review). Shared parts: `x-market-review.contents` (section list + "Aiemmat katsaukset" archive + next edition date), `.home`, `.advice` ("Neuvomme"), `.figure`, and the figures of the older and the CMS reviews in `resources/views/market-reviews/figures/`. CSS: `resources/css/redesign-market-review.css` (`mr-*`), reusing `redesign-longread.css`.
- Tests: `tests/Feature/MarketReviewPageTest.php`, `tests/Feature/Cms/CmsReviewTest.php`.

### Teleported Alpine panels inside Livewire components

`resources/views/components/info-popover.blade.php` (the card "Arvio" popover) and
`resources/views/components/info-tip.blade.php` both teleport their panel to `<body>` with
`x-teleport`, because the contract card sets `overflow-hidden` and applies a hover transform,
so neither an absolute nor a plain fixed child of the card can escape it. That puts the panel
outside the Livewire component root, and Livewire then reaches it only through the
`from._x_teleport <-> to._x_teleport` bridge inside its morph. Two rules follow, and both
already caused a visible defect once:

- **A teleported panel must have a morph key that is stable across renders.** Livewire's morph
  key is `wire:id`, then `wire:key`, then `el.id`. The popover panel's id was
  `Str::random(8)`, redrawn on every render, so the keys never matched and every Livewire
  update replaced the live panel with a scopeless `cloneNode(true)`. Alpine re-initialised
  that copy against an empty scope, so `x-show="open"` resolved `window.open` and the style
  binding wrote the string `"undefined"`, leaving the panel at the viewport origin. The panel
  now pins a constant `wire:key`; the tooltip bubble has no id and therefore needs none.
- **Do not position a teleported panel through a reactive `:style` binding.** The server
  markup inside `<template>` carries no `style`, so a morph strips whatever Alpine wrote and
  the binding does not re-run afterwards if the coordinates are unchanged. Both components
  write `style.top` / `style.left` imperatively each time the panel opens, and re-resolve the
  trigger at that moment instead of trusting a node cached at init.

## Content management (CMS)

Articles, categories and reviews as validated documents with immutable revisions, written by agents
through JSON Artisan commands (`cms:schema` lists them). `/artikkeli` and the paths below it
(`Http/Controllers/Cms/ContentPageController`) serve published content without a session; the views are
`resources/views/cms/`, the styles `resources/css/redesign-cms.css` on top of `redesign-longread.css`.
`cms:preview` and `/admin/cms-preview/{content}/{revision?}` show any revision as one self-contained page.
The song page and both `kannattaako-*` guides are bundled CMS articles (`resources/cms/bundled/`). Market
reviews from December 2026 are CMS reviews at `/markkinakatsaus/YYYY-MM`. Rules, the CLI contract and examples:
`app/Services/Cms/AGENTS.md`.

Chart.js is the npm package (`resources/js/chart-js.js`, its own Vite entry, version fixed by
`package-lock.json`) on CMS pages and on both `kannattaako-*` guides, loaded with `App\Support\PageAssets`.
`/spot-price` and the market reviews still load the CDN script.

## Local production database sync

Use the repository wrapper from the root:

```bash
scripts/sync-production-database.sh
scripts/sync-production-database.sh --yes
```

The wrapper creates a `.production-sync-*` temporary SQLite file in `laravel/database`. Each Artisan child uses a unique nonexistent config-cache path, local environment, an empty `DB_URL`, and the explicit SQLite target. A verification-only command proves the effective target before migration. The copy child also receives `PRODUCTION_MYSQL_URL`, which points to the local end of an SSH tunnel to the VPS database `voltikka-db` (see `app/Services/DevelopmentDatabase/AGENTS.md`, "Source transport"). The MySQL read uses one read-only consistent transaction and unbuffered PDO. The copy excludes local authentication and runtime tables, preserves the fresh target `migrations` table, and validates row counts, foreign keys, and SQLite integrity. Application-table drift fails in both directions, with one temporary production-schema-lag exception: if production lacks the local-derived `contract_source_observations` table, the fresh target reconstructs its rows and contract pointers with the unchanged `2026_07_30_000002` migration logic before final validation. If production has that table, the sync copies it normally.

The wrapper stops if `database/database.sqlite` or one of its WAL/shared-memory/journal sidecars is in use. It does not open or change the active database until the fresh target passes sync validation. It then uses `sqlite3` backup for a consistent timestamped backup in `/tmp`, validates that backup, checkpoints the active database, removes every old sidecar, makes the final possible `lsof` check, and atomically replaces the main file. `lsof` cannot prevent a process from opening the file after a check, so all local processes must stay stopped for the full operation. A migration, connection, copy, validation, backup, checkpoint, or lock failure stops replacement. See `app/Services/DevelopmentDatabase/AGENTS.md` for copy rules. Do not run the Artisan command directly; its target guards accept only the wrapper-shaped temporary file and reject an inode alias of the active database. Never print the source URL or the database password.

Prerequisites are PHP with `pdo_sqlite` and `pdo_mysql`, `ssh` access to `breezily-vps`, `sqlite3`, and `lsof`. Stop Laravel, queue workers, and database tools before you run the wrapper. Restart them after replacement.

## Backups and disaster recovery

Voltikka uses `spatie/laravel-backup` for first-pass production database backups. Configuration lives in `config/backup.php`. Scheduling: the nightly database backup is the Temporal Schedule `backup-nightly` (maintenance group, `orchestration/src/voltikka_orchestration/schedules.py`); the weekly files backup stays in `routes/console.php`, because it reads the web volume.

Current semantics:
- scheduled production database backup: `backup:run --only-db` daily at 03:00 Europe/Helsinki
- scheduled production public-storage backup: `backup:run --only-files --filename-suffix=files` weekly on Sunday at 02:30 Europe/Helsinki; this backs up `storage/app/public` only. Keep the suffix, also on a manual files-only run: `../scripts/release-check.sh` counts every other archive in the folder as a database backup
- `backup-nightly` runs cleanup and monitor right after the database backup, also after a failed one (in `console.php`, before the maintenance cut-over, they ran at 03:30 and 03:45)
- backups are written to `BACKUP_DISK` (production: `s3`) and encrypted with `BACKUP_ARCHIVE_PASSWORD`
- the `s3` disk in `config/filesystems.php` uses SDK `standard` retries (10 attempts, backoff up to 20 s) and multipart uploads with 16 MB parts and concurrency 2. The Railway bucket (until 2026-11-15) answered request bursts with `SlowDown`; with the SDK default (legacy, 4 attempts, about 1 s of backoff) all three tries of the 2026-10-25 database backup (79 MB, 16 parts at concurrency 5) failed. Do not remove these settings
- the schedule uses Helsinki times inside the 03:00–03:59 hour, which repeats on the last Sunday of October and does not exist on the last Sunday of March. On 2026-10-25 the backup, cleanup and monitor ran twice (the second backup succeeded); in March they are skipped for one day
- MySQL dumps use `useSingleTransaction` in `config/database.php` to avoid table locking for InnoDB tables and explicitly use `skip-ssl` so `mysqldump` does not fail on Railway's self-signed internal MySQL certificate
- the Docker image must include `default-mysql-client` because Spatie shells out to `mysqldump`
- backup success notifications are disabled; failure/unhealthy/cleanup-failure notifications go to `BACKUP_NOTIFICATION_EMAIL` or mail defaults

Do not expose backup S3 credentials or `BACKUP_ARCHIVE_PASSWORD` in chat/logs. Do not run restores, delete backup archives, reset bucket credentials, or trigger manual production backups without explicit user confirmation.

Restore drill outline:
1. On `breezily-vps`, download the selected encrypted archive from `gs://breezily-voltikka-backups` with the `s3` disk of a one-off container that has the web role's environment, without printing credentials.
2. Decrypt/unzip with `BACKUP_ARCHIVE_PASSWORD` from that environment (PHP `ZipArchive::setPassword`; the archives are AES-256).

   Archives made before the cut-over (2026-11-15 19:35 Helsinki, so including that day's 03:00 backup) are in the Railway bucket `voltikka-backups` (bucket ID `460e1b25-73fc-45e3-a43a-0473d2d2b86d`), not in GCS. The VPS `s3` disk cannot read them: use a one-off container whose `AWS_ENDPOINT`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_ACCESS_KEY_ID` and `AWS_SECRET_ACCESS_KEY` come from the Railway bucket credentials (Railway MCP `get-bucket-credentials` or the `voltikka` service variables), piped into an env file with mode 600 and never printed. Their passwords are Railway variables of `voltikka`: `BACKUP_ARCHIVE_PASSWORD_UNTIL_2026_10_22` for archives made before 2026-10-22 08:10 UTC, `BACKUP_ARCHIVE_PASSWORD` for later ones. Reading Railway credentials is allowed only while the project exists and with explicit user confirmation.
3. Restore into a throwaway MySQL container (`--network none`), not production.
4. Run sanity checks before considering any production restore.

## Compiled views in production

`VIEW_COMPILED_PATH=/app/bootstrap/cache/views` (`../Dockerfile`; both entrypoints create it before `config:cache`) keeps compiled Blade views, also Livewire's, inside one container. Never move them back to `storage/`: web and worker of two versions share that volume during a deploy. With the framework default, the `view:cache` of the new web replaced the files of the old web that still served, and its pages called classes that its image does not have. Images before VOL-62 still use `storage/framework/views`. They are safe beside a new container, because the new one neither writes nor clears that folder. Two such old images still share it. `../scripts/rehearse-release.sh` requests real pages on the old web after the new one has started, and on both after a rollback.

## Observability

### Sentry

Sentry is configured for Laravel exception capture and optional log forwarding. The log driver sends Sentry Logs, not Issues.

`App\Support\DataFetchFailureReporter` creates explicit message Issues for `spot:fetch`, `futures:fetch-eex`, and `contracts:fetch`. Each invocation creates a fresh reporter, accumulates controlled stage failure counts and numeric totals, and reports once at the command outcome boundary. Exit failures use error severity; incomplete acquisitions and empty responses that keep their existing success exit use warning severity. The fingerprint is `data-fetch-failure` plus the import name, so repeated failed runs group without suppressing later events. One aggregate Laravel log uses the same safe context. `spot:fetch --no-failure-issue` writes only that log line for a failed exit (warning outcomes keep their Issue): the Temporal `spot-hourly` job retries a failed fetch and sends the one Issue itself (`../orchestration/AGENTS.md`). The option is no staged data option, so a replay without it stores the same payload. The temporary Sentry scope is cleared first to exclude inherited HTTP breadcrumbs, tags, users, and contexts, then restored after capture. Never pass upstream strings, postcodes, URLs, response bodies, exception messages, traces, or tokens to this reporter; exception classes and closed typed cache-failure reason codes are permitted. Required post-import results retain caught Throwable objects only until the safe reporter extracts those fields; messages and traces never enter its context. See `app/Support/AGENTS.md`.

Spot reports only a wholly empty today-plus-tomorrow response, not a normal missing tomorrow. Its pricing and insert-only rules are unchanged. EEX counts discovery and maturity failures that remain after its in-run retry passes, without per-request warnings; empty out-of-range maturities stay normal, but a full run without complete month/quarter/year current-run prior-date FI proof reports one aggregate failure. Contracts count exhausted HTTP and connection failures per postcode, keep partial-import safeguards and exits, and include required post-import/checkpoint failures in the same Issue. Optional interpretations, logo work, and cache warming do not create import Issues. Unexpected thrown failures are caught at the command boundary, return failure, and add a safe `unexpected` reason instead of a second automatic exception event. The scheduler's own exit-code-1 exception for these three commands is not reported (`App\Support\SelfReportedScheduledImportFailure`), so one failed run is one Issue. Scheduler listeners remain log-only and unchanged.

Primary files:
- `bootstrap/app.php` — registers `Sentry\Laravel\Integration::handles($exceptions)`.
- `config/sentry.php` — SDK configuration published by `sentry/sentry-laravel`; reads `SENTRY_LARAVEL_DSN`, `SENTRY_RELEASE` (the full source commit, baked into the production image; empty means no release), trace/profiling sample rates, and log settings from env. It uses `App\Support\SentryProfilesSampler` to keep console/queue profiling disabled by default under the 128 MB worker limit. It ignores `Psy\Exception\ParseErrorException` and `Symfony\Component\Console\Exception\RuntimeException` because malformed local `tinker --execute` smoke commands and invalid Artisan options fail before application code runs and otherwise create Sentry noise.
- `config/logging.php` — defines the `sentry_logs` channel using the Sentry log driver.

**Reported exceptions carry no values** (VOL-62): a failed save must not put a private CMS draft into `laravel.log`, a Sentry Issue or a Sentry Log. Five settings do this. `tests/Feature/Cms/CmsErrorReportPrivacyTest.php` sends a failed command save and a failed panel save through the real reporting path, and it fails without any one of them:
- `mask_bindings_in_exception_messages` on the `mysql`, `sqlite` and `press` connections: the message of a `QueryException` keeps the SQL with `?`. The driver's own message stays, because `DatabaseConnectionLost` and `isUniqueConstraintError` read it. MySQL quotes the key value there for a duplicate entry (an id, a path, a hash), never a document.
- `zend.exception_ignore_args = On` in `../php-uploads.ini` (the PHP settings of the image, for web, Artisan and worker): stack traces have no arguments, so Sentry shows no frame variables in production. A local PHP still shows them.
- `max_request_body_size` `none` in `config/sentry.php`: the body of a Livewire request holds the snapshot and the typed fields.
- `breadcrumbs.livewire` false: that breadcrumb holds all public properties of a component, also `data.password` of the login form.
- `breadcrumbs.command_info` false: that breadcrumb holds the command line, also the title, alt text and actor in `cms:media-upload --request=…`. The event keeps its `command` tag.

### Database unavailability

A MySQL restart or upgrade (for example the Railway-initiated `vuln-remediation` redeploy on 2026-10-10, about 100 seconds of downtime) must fail fast and stay one Issue:
- `config/database.php` sets `PDO::ATTR_TIMEOUT` (`DB_CONNECT_TIMEOUT`, default 3 s) on `mysql`. The pdo_mysql default is 30 s, equal to `max_execution_time`, so a hanging connect became a fatal timeout. Laravel can try four connects for one query (connector retry, then reconnect retry), so keep 4 × timeout well below 30 s.
- `App\Support\DatabaseConnectionLost::matches()` accepts only a `QueryException`/`PDOException` in the previous-exception chain whose message Laravel's `DetectsLostConnections` recognizes. The PDO restriction is deliberate: the framework phrase list also matches generic socket text from HTTP clients.
- `bootstrap/app.php` renders those exceptions as a plain Finnish 503 with `Retry-After: 30` and `no-store`. They are still reported.
- `config/sentry.php` `before_send` gives those events the fingerprint `database-connection-lost`, so one outage groups into one Issue instead of one Issue per query. Queue-worker lost-connection exits are unchanged; Supervisor restarts the worker.

Production env guidance:
```bash
SENTRY_LARAVEL_DSN=...
# Keep performance spans/profiles off by default to preserve Sentry span quota.
# Exception capture and sentry_logs forwarding still work with trace/profile sample rates at 0.0.
SENTRY_TRACES_SAMPLE_RATE=0.0
SENTRY_PROFILES_SAMPLE_RATE=0.0
SENTRY_PROFILE_CONSOLE_ENABLED=false
SENTRY_PROFILE_QUEUE_ENABLED=false
SENTRY_ENABLE_LOGS=true
LOG_CHANNEL=stack
LOG_STACK=single,sentry_logs
```

The production Docker image installs and enables the Excimer PHP extension for profiling. Console/queue profiling is disabled by default because long-running `queue:work` transactions can accumulate large profiling logs and exhaust the worker's memory limit while Sentry serializes the profile; temporarily enable `SENTRY_PROFILE_CONSOLE_ENABLED` / `SENTRY_PROFILE_QUEUE_ENABLED` only for short diagnostic runs.

`AppServiceProvider::boot()` centrally listens for Laravel scheduler lifecycle events. It logs a `ScheduledTaskFinished` error only for a non-zero exit code, logs a `ScheduledTaskFailed` error with the exception class but never its message, and logs a `ScheduledTaskSkipped` error only when `withoutOverlapping` is active. Deliberate filter skips and secondary-replica `onOneServer` decisions do not create alerts. Context is limited to the public task display summary, cron expression, timezone, and applicable exit code/runtime or exception class. Do not add repeated callbacks to each schedule.

Verification:
```bash
cd laravel
php artisan sentry:test
php artisan tinker --execute="\\Illuminate\\Support\\Facades\\Log::channel('sentry_logs')->info('Sentry log test'); \\Sentry\\logger()->flush();"
```

When using `tinker --execute` from a single-quoted shell string, PHP namespace separators should be written with a single backslash (for example `use Livewire\Livewire;`). Double-escaping them (`use Livewire\\Livewire;`) sends two literal backslashes to PsySH and causes `unexpected T_NAME_FULLY_QUALIFIED` parse errors before any application code runs.

## Staged external API imports

Every scheduled import from an external API (`contracts:fetch`, `futures:fetch-eex`, `futures:fetch-eex-europe`, `spot:fetch`, `spot:fetch-neighbours`, `spot:fetch-forecast`, `entsoe:fetch`, `fingrid:fetch`, `fingrid:fetch-forecast-vintages`, `fmi:fetch`, `syke:fetch`, `weather:fetch`, `gas-storage:fetch`, `jao:fetch`, `nve:fetch-reservoirs`) uses the `App\Console\Concerns\StagedImport` trait: fetch writes a payload file with `ImportPayloadWriter`, store reads it with `ImportPayloadReader` inside one transaction (a chunked backfill and `contracts:fetch` own their transactions). Modes: default, `--fetch-only`, `--from-payload=<path> [--payload-sha256=<hex>]`; the store refuses a payload whose data options differ from the command line (`options_mismatch`). `contracts:fetch` and the two EEX commands refuse a payload from another Helsinki date. `import-payloads:cleanup --apply` deletes files older than 14 days. Format, classes, result line and the rule that every new external import follows this pattern: `app/Services/ImportPayload/AGENTS.md`; per-source units and facts: each service directory's `AGENTS.md`.

## Spot price imports

Primary files:
- `app/Services/EntsoeService.php`
- `app/Services/SpotPriceImport/SpotPriceImporter.php`
- `app/Services/SpotPriceImport/AGENTS.md`
- `app/Console/Commands/FetchSpot.php`
- `app/Console/Commands/BackfillSpot.php`
- `app/Models/SpotPriceForecast.php`
- `app/Services/SpotForecasts/AGENTS.md`
- `app/Console/Commands/FetchSpotForecast.php`
- `app/Console/Commands/FetchNeighbourSpot.php`

Important semantics:
- `SpotPriceImporter` is the source of truth for official record normalization, Helsinki-local historical VAT, direct hourly persistence, and region+UTC-hour arithmetic aggregation from quarter-hour records. It uses insert-only `insertOrIgnore()` chunks of 500.
- Backfill skips a half-open UTC chunk only when every exact expected FI hourly timestamp exists. Partial data and off-hour rows do not satisfy coverage. Exhausted request/connection failures do not stop later chunks, but any failed chunk makes the command return failure after averages are calculated for records imported by other chunks.
- Phase 2 (`../tasks/temporal-orchestration/phase2-plan.md`): the market-review and own-model collectors below (`fingrid:*`, `fmi:fetch`, `syke:fetch`, `weather:fetch`, `entsoe:fetch`, `jao:fetch`, `nve:fetch-reservoirs`, `gas-storage:fetch --if-configured`, `futures:fetch-eex-europe`) run as Temporal Schedules in `voltikka-worker` (`../orchestration/src/voltikka_orchestration/schedules.py`), not in `routes/console.php`. The other groups move in later releases.
- `spot:fetch` only persists spot prices, calculates averages, and warms the statistics cache. Manual or repeated imports never invoke social publication. On the VPS since the spot cut-over (2026-11-16) it runs as the Temporal Schedule `spot-hourly` (overlap skip; until 2026-11-26 followed by `social:publish-daily-spot`). When the spot group runs in the web scheduler instead, its hourly Europe/Helsinki entry uses one-server execution and a 60-minute overlap-lock expiry so an interrupted run does not block the next day of imports.
- `spot:check-freshness` is a read-only independent check at minute 10 of each Helsinki hour. It has no overlap mutex. It writes one Laravel error log when the latest official FI UTC hour is older than the current Helsinki hour start, so the configured log stack sends the error to Sentry.
- `social:publish-daily-spot` has no schedule since 2026-11-26 (user decision: the Remotion videos are no longer used); since the same day the production image has no Remotion project and no Chromium, so the command renders only from a local checkout (`social:weekly-offers-video` likewise). It defers until exact hourly rows exist for both the Helsinki content date and next date.
- Real PostFast publication is disabled by default through `SPOT_SOCIAL_PUBLISHING_ENABLED=false`. Dry-run, skip-post, and draft modes do not use the `spot_social_publications` ledger. Draft still requires the enable setting because it calls PostFast.
- The durable ledger permits one first claim per Helsinki `content_date`. Normal calls never retry. `--retry --date=YYYY-MM-DD` permits only failed or processing attempts that are at least 30 minutes old. Published rows never retry.
- A PostFast timeout has an uncertain external result. Some posts can already exist. The command records failure and tells the operator to inspect PostFast before an explicit retry. Partial success (`posted_count > 0`) is published and skipped platforms are metadata, not automatic retry work.
- Detailed rules are in `app/Services/SpotSocial/AGENTS.md`.
- ENTSO-E fetches use an explicit 5-second connection timeout and 30-second total request timeout by default, configurable under `services.entsoe`, then retry every failed attempt (any error response and connection failures/timeouts, including cURL 28; three attempts) before failing. In October 2026 about 1 to 3 hourly runs per day failed: ENTSO-E held one request for 18-30 s and then sent a non-5xx error of about 1.6 KB (Railway network-flow logs), and the old 5xx-only rule did not retry it. The exhausted failure Issue now carries the HTTP status as reason `http_<status>`.
- Spot fetch/backfill commands catch exhausted HTTP request/connection failures so scheduled jobs fail or continue gracefully instead of leaking raw exception stack traces.
- Do not log raw ENTSO-E exception messages without redacting `securityToken`, because Guzzle/Laravel exception text can include the full query string.
- Third-party spot forecasts are stored in `spot_price_forecasts`, never in `spot_prices_hour` or `spot_prices_quarter`, so forecasts cannot block later official ENTSO-E rows that use `insertOrIgnore()`.
- ENTSO-E A03 points are expanded to every slot, and DE-LU keeps only sequence 1 (SDAC). DE-LU quarter-hours that ENTSO-E sequence 1 does not cover are filled from SMARD via Energy-Charts (Bundesnetzagentur | SMARD.de, CC BY 4.0); ENTSO-E stays primary. Neighbour zones SE1, SE3, EE and DE-LU are stored in the same spot tables with their own region and `vat_rate` 0 (`spot:fetch-neighbours`, window Helsinki yesterday through the day after tomorrow; `spot:backfill --region=`). Every public reader filters `region = 'FI'`. Stored FI history before 2026-11-01 still has the old A03 gaps and, in 2022–2024, every second month holds only one day. `spot:repair-history` (dry run unless `--apply`) repairs both; a production apply needs explicit approval. See `app/Services/SpotPriceImport/AGENTS.md`.
- `spot:fetch-forecast` also keeps each distinct feed as an append-only vintage in `spot_price_forecast_runs` for later forecast scoring.
- Fingrid open data for market reviews: `fingrid:fetch` stores hourly means in `fingrid_hourly_values`; see `app/Services/Fingrid/AGENTS.md`.
- `futures:fetch-eex-europe` stores DE power, TTF gas and EUA carbon reference futures in `electricity_futures_eod_prices` (config `europe_instruments`). It never writes the `eex_futures` checkpoint. Every existing reader filters `area = 'FI'`; keep that rule. EEX terms do not allow publication without EEX approval, also for the Nordic rows.
- Other market-review collectors (no public reader yet): `entsoe:fetch` (`app/Services/EntsoeTransparency/`), `gas-storage:fetch` (`app/Services/GasStorage/`), `jao:fetch` (`app/Services/Jao/`), `nve:fetch-reservoirs` (`app/Services/Nve/`), `weather:fetch` (`app/Services/OpenMeteo/`). Each directory has its own AGENTS.md with source terms and limits.
- Inputs for own spot price models (no public reader; `../tasks/own-forecast-model-data/`): `fmi:fetch` (`app/Services/Fmi/`), `syke:fetch` (`app/Services/Syke/`), `fingrid:fetch-forecast-vintages`, and the `observed_hourly`/`solar_ghi`/`ecmwf_00z` parts of `weather:fetch` (`ecmwf_00z` is the S model `s_v1` weather: the exact 00 UTC ECMWF run from the Open-Meteo Single Runs API). Every hourly forecast vintage goes append-only to `hourly_forecast_runs` (one row per source, product, point and distinct payload); never upsert a rolling forecast. Finnish holidays: `App\Support\FinnishHolidays`.
- `spot:fetch-forecast` imports the public `vividfog/nordpool-predict-fi` feed. Its values are c/kWh including VAT; Voltikka derives VAT0 values for display metadata and the VAT0 column of `/spot-price.csv` (`app/Http/AGENTS.md`, "Spot price CSV").
- The `/spot-price` forecast section must remain visually and textually separate from official prices and must cite `nordpool-predict-fi` by vividfog with the GitHub URL.

## Electricity futures imports

Primary files:
- `app/Services/ElectricityFutures/EexFuturesService.php`
- `app/Services/ElectricityFutures/AGENTS.md`
- `app/Console/Commands/FetchEexFutures.php`
- `app/Console/Commands/BackfillEexFutures.php`
- `config/eex_futures.php`

Important semantics:
- `futures:fetch-eex` collects EEX electricity futures end-of-day settlement prices into `electricity_futures_eod_prices`.
- Only the default non-dry scheduled scope writes the global `eex_futures` freshness checkpoint. Custom dates, maturities, areas, tenors, range counts, history windows, and dry runs never claim global readiness. A full run first writes a `running` start marker with a UUID, then becomes ready only with no remaining fetch failures and prior-date FI Base points for month, quarter and year on the run's latest prior FI trade date, all extracted by that current run. After the main pass it retries only failed discovery tenors and EOD requests (at most 2 passes after a 60 s pause, only when at most 25 units failed); recovered failures do not alert. See `app/Services/ElectricityFutures/AGENTS.md`. An old database row cannot supply this proof; the dependent gate separately checks database presence and age. Final checkpoint writes compare the UUID under a row lock; a superseded run cannot replace new facts. Confirmed unexpected exceptions mark the owned checkpoint failed.
- The command defaults to EEX Nordic System Price and Nordic zonal Base Month, Quarter, and Year futures (DK1, DK2, FI, NO1-NO5, SE1-SE4).
- EEX maturity strings are `YYYYMM`: month delivery month, quarter start month, and year January (`YYYY01`). The command probes the `price-ticker` endpoint first because out-of-bounds delivery dates return HTTP 200 with empty data; it discovers maturities once per tenor using a representative market, then fetches EOD data for those same maturity values across all configured markets.
- The public EEX chart endpoint requires `Referer: https://www.eex.com/` and only returns about 45 days of history; `futures:backfill-eex` fetches all history available from that public endpoint, and normal fetches cap requested ranges and safely upsert reruns.
- EEX API calls are deliberately slow-throttled by `EexFuturesService` with about 15 seconds plus/minus jitter between calls by default. Keep this polite throttle unless there is a strong reason to change it.
- The scheduled fetch runs overnight at 04:00 Europe/Helsinki instead of shortly after evening settlement because FI rows have been observed to lag the evening run; this gives the polite-throttled import more time, but does not guarantee readiness by 07:30. Bounded consumer ticks can wait until noon without rerunning EEX.
- Baltic power futures are not configured until verified EEX `area` + `shortCode` combinations exist in the EEX product-code file/API.

## Commands

### Refresh data and auto-link replacements
```bash
cd laravel
php artisan contracts:fetch --skip-logos
```
This uses `app/Services/ContractImport/` to import current contracts, refresh `active_contracts`, link high-confidence replacements, and run typed post-import work. Available contracts from a partial postcode acquisition are imported and the command reports the incomplete acquisition. Active rows absent from a partial response are preserved, and replacement linking waits for a complete acquisition. Only the default full scope writes the global `contract_import` freshness checkpoint; postcode-scoped runs never overwrite it. A full run first writes a `running` start marker with a run UUID so a crash cannot preserve an old ready fact; all later checkpoint writes compare that owner. Acquisition/import/genuine required-stage failures are `failed`, partial acquisition is `incomplete`, and a complete successful post-import is `ready` with exact source/target, current active IDs, statistics times and cache proof. Successful initial statistics/invalidation can instead leave `pending_completion` while exact interpretations wait or typed cache conflicts persist. Since the 2026-10-01 incident, a complete full import also defers when the active set changes during its initial statistics (`evidence_changed` from the statistics fence, for example month-start activations); that pending row has no statistics times until the completion tick calculates them. Exact failed targets with nonempty validation errors settle for active and inactive contracts without publication. The cache and current canonical statistics exclude unsafe older publication facts, while forecast and retail publication gates retain their existing scope. `contracts:complete-import` checks this proof each minute, with 60-check/two-hour same-day bounds and durable claims. It never refetches or redispatches. Required statistics lock the checkpoint row inside their existing transaction before any deletion; scoped calls lock an existing same-date row without ever inserting or replacing global readiness. Completion proof is checked at its write boundary only. Later morning readers retain existing forecast scope and publication-only statistics recovery for both new manifests and legacy facts; they do not pin the all-market cache UUID. General/historical statistics are unchanged. EEX start/final checkpoints now also use running status and UUID ownership. See `app/Services/ContractImport/AGENTS.md` for the ownership proof.

### Inspect matcher output
```bash
php artisan contracts:detect-replacements --min-score=70 --limit=100
php artisan contracts:detect-replacements --confidence=medium --limit=100
php artisan contracts:detect-replacements --json=storage/app/replacement-matches.json
```

### Persist high-confidence matches manually
```bash
php artisan contracts:link-replacements
```

## Chain querying

Use the helpers on `ElectricityContract`:
- `replacedBy()` — direct forward replacement
- `replacements()` — direct predecessors
- `getReplacementChainForward()` — follow replacements forward
- `getReplacementChainBackward()` — collect all known predecessors
- `resolveLatestReplacement()` — get the latest reachable replacement in the chain

Example:
```php
$contract = ElectricityContract::find($id);
$latest = $contract->resolveLatestReplacement();
$historyContracts = $latest?->getReplacementChainBackward() ?? collect();
```

For long price history, start from the current/live contract and merge `priceComponents` across its backward chain.

## Guardrails
- Do not delete inactive contracts just to fix SEO.
- Do not auto-link medium-confidence matches during import.
- Do not overwrite existing `replaced_by_contract_id` links in bulk imports; allow forward chains to accumulate.
- If you change matching rules, run `contracts:detect-replacements` and inspect medium/low results before enabling broader auto-linking.

## Documentation maintenance

After changing replacement behavior, import flow, or chain semantics:
- update root `../AGENTS.md` with the high-level summary
- update this file with implementation details, commands, and guardrails
- if you add a new source-of-truth file closer to the implementation, move detailed notes there and leave pointers here
