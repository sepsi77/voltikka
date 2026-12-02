<?php

namespace App\Livewire;

use App\Http\Middleware\SetPublicCacheHeaders;
use App\Livewire\Concerns\BillComparisonInputs;
use App\Models\ElectricityContract;
use App\Models\SpotPriceAverage;
use App\Services\Analytics\ContractOrderClickContextSigner;
use App\Services\BillComparison\BillComparisonService;
use App\Services\Caching\ContractPageCacheVersion;
use App\Services\Caching\PublicPriceCalculationPolicy;
use App\Services\CanonicalPricing\CanonicalContractPricingService;
use App\Services\CanonicalPricing\MarketReset\ResetEstimateCopy;
use App\Services\CanonicalPricing\PricingMode;
use App\Services\CanonicalPricing\SupplierAdjusted\SupplierAdjustedEstimateCopy;
use App\Services\CO2EmissionsCalculator;
use App\Services\ContractCard\ContractCardCopy;
use App\Services\ContractCard\ContractCardPresenter;
use App\Services\ContractCard\DTO\ContractCardView;
use App\Services\ContractCard\DTO\PricingCategoryFacts;
use App\Services\ContractCard\Enums\PricingBucket;
use App\Services\ContractCard\PricingCategoryResolver;
use App\Services\ContractDetail\ContractDetailPresentationInput;
use App\Services\ContractDetail\ContractDetailSeoPresenter;
use App\Services\ContractListCacheService;
use App\Services\ContractPriceCalculator;
use App\Services\ContractPriceHistory\ContractHistoryPresenter;
use App\Services\ContractPriceHistory\PriceDevelopmentPresenter;
use App\Services\ContractPricing\ContractMetricSet;
use App\Services\ContractPricing\ContractPricingViewData;
use App\Services\ContractRankingService;
use App\Services\DTO\EnergyUsage;
use App\Support\ContractContentSanitizer;
use App\Support\ContractInternalLinks;
use App\Support\Season;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class ContractDetail extends Component
{
    use BillComparisonInputs;

    protected ?ElectricityContract $contractCache = null;

    /**
     * Derived bill-module result. Protected on purpose: it is per-user state and
     * must stay out of both the Livewire snapshot and the page's prepared
     * view-data cache.
     */
    protected ?array $billResultCache = null;

    protected ?array $latestPricesCache = null;

    protected ?array $historyPresentationCache = null;

    protected ?array $seoPresentationCache = null;

    protected ?ContractRankingService $rankingServiceCache = null;

    protected ?string $contractPageCacheVersionHashCache = null;

    /** @var array<int, ContractPricingViewData|null> */
    protected array $pricingViewDataCache = [];

    /**
     * Shared metric sets read for this render, by consumption. Null until the first read.
     *
     * @var array<int, ContractMetricSet|null>|null
     */
    protected ?array $cachedMetricSets = null;

    /**
     * Request-scoped computed value cache. Livewire computed properties can be
     * read several times while preparing layout SEO data and the Blade view;
     * keep ranking lookups from repeating the same large target-group queries.
     *
     * @var array<string, mixed>
     */
    protected array $computedValueCache = [];

    /**
     * The contract ID.
     */
    public string $contractId;

    /**
     * Current consumption value in kWh.
     */
    public int $consumption = 5000;

    /**
     * The free "oma kulutus" kWh field beside the preset chips.
     *
     * Deliberately `int|string|null` for the same reason as the listing pages'
     * `directConsumption`: Livewire and mobile browsers send an empty string
     * while the visitor clears a number input, and a strict `int` property then
     * fails hydration.
     */
    public int|string|null $directConsumption = null;

    /**
     * Bounds for the free kWh field. Below the lower bound a household annual
     * total is not a plausible yearly consumption, and above the upper bound the
     * comparison stops describing a household at all (the largest preset on the
     * site is 18 000 kWh/v).
     */
    public const MIN_FREE_CONSUMPTION = 1000;

    public const MAX_FREE_CONSUMPTION = 30000;

    /**
     * Above this a seller's consumption cap cannot bind a household, so the terms
     * grid does not print it. Same threshold as
     * `ContractCard\CardFooterItems::CAP_RELEVANCE_THRESHOLD_KWH`, so the card
     * warning and the terms row agree about which caps matter.
     */
    protected const CAP_RELEVANCE_THRESHOLD_KWH = 30000;

    /**
     * Default consumption presets (before filtering).
     *
     * @var array<string, int>
     */
    protected array $defaultPresets = [
        'Yksiö' => 2000,
        'Kerrostalo' => 5000,
        'Pieni talo' => 10000,
        'Suuri talo' => 18000,
    ];

    /**
     * The consumptions the static crawlable cost table prices, with the plain
     * Finnish household each one describes.
     *
     * @var array<int, string>
     */
    public const COST_TABLE_CONSUMPTIONS = [
        2000 => 'yksiö',
        5000 => 'kerrostalo',
        10000 => 'pieni omakotitalo',
        18000 => 'sähkölämmitteinen talo',
    ];

    /**
     * Mount the component.
     */
    public function mount(string $contractId): void
    {
        $this->contractId = $contractId;

        // Handle legacy UUID redirect
        if ($this->shouldRedirectLegacyUuid($contractId)) {
            return; // Redirect was initiated, stop further processing
        }

        // Adjust default consumption if it falls outside the contract's limits
        $contract = $this->contract;
        if ($contract) {
            $this->redirectToLatestReplacementIfAvailable($contract);

            // Honor an optional ?kulutus= deep link so the price shown matches
            // the consumption the visitor was using on the listing they came
            // from. The canonical URL stays param-free (getCanonicalUrlProperty),
            // so these query-string variants are not indexed.
            $requestedConsumption = (int) request()->query('kulutus', 0);
            if ($requestedConsumption > 0) {
                $this->consumption = $requestedConsumption;
            }

            $this->consumption = $this->clampConsumption($this->consumption, $contract);
            $this->directConsumption = $this->consumption;

            // Track contract view
            $this->dispatch('track',
                eventName: 'Contract Viewed',
                props: [
                    'contract_id' => $contract->id,
                    'company' => $contract->company?->name,
                    'pricing_model' => $contract->pricing_model,
                ]
            );
        }
    }

    /**
     * Lifecycle hook (runs every request after mount/hydrate). Keeps the bill
     * module's period preset labels current and seeds its default dates.
     */
    public function booted(): void
    {
        $this->syncBillInputDefaults();
    }

    /**
     * Set the consumption to a preset value.
     * Clamps the value to be within the contract's limits.
     */
    public function setConsumption(int $value): void
    {
        $contract = $this->contract;
        if ($contract) {
            $value = $this->clampConsumption($value, $contract);
        }
        app(PublicPriceCalculationPolicy::class)->allowUserAction();
        $this->pricingViewDataCache = [];
        $this->cachedMetricSets = null;
        $this->consumption = $value;
        $this->directConsumption = $value;
    }

    /**
     * Commit the free kWh field (Enter or blur).
     *
     * A blank or zero value is ignored so a cleared field never zeroes the
     * consumption, exactly as `ContractsList::updatedDirectConsumption()` does.
     * A real value is clamped into the supported range and then into the
     * contract's own limits, and the field is written back so the input shows
     * the value that is actually in effect.
     */
    public function updatedDirectConsumption(mixed $value = null): void
    {
        $raw = $value ?? $this->directConsumption;

        if ($raw === null || $raw === '' || ! is_numeric($raw)) {
            app(PublicPriceCalculationPolicy::class)->allowUserAction();
            $this->directConsumption = $this->consumption;

            return;
        }

        $requested = (int) round((float) $raw);

        if ($requested <= 0) {
            app(PublicPriceCalculationPolicy::class)->allowUserAction();
            $this->directConsumption = $this->consumption;

            return;
        }

        $clamped = max(self::MIN_FREE_CONSUMPTION, min(self::MAX_FREE_CONSUMPTION, $requested));

        $contract = $this->contract;
        if ($contract) {
            $clamped = $this->clampConsumption($clamped, $contract);
        }

        app(PublicPriceCalculationPolicy::class)->allowUserAction();
        $this->pricingViewDataCache = [];
        $this->cachedMetricSets = null;
        $this->consumption = $clamped;
        $this->directConsumption = $clamped;
    }

    /**
     * Clamp consumption value to be within the contract's allowed range.
     */
    protected function clampConsumption(int $value, ElectricityContract $contract): int
    {
        $min = $contract->consumption_limitation_min_x_kwh_per_y;
        $max = $contract->consumption_limitation_max_x_kwh_per_y;

        if ($min !== null && $value < $min) {
            return (int) $min;
        }

        if ($max !== null && $value > $max) {
            return (int) $max;
        }

        return $value;
    }

    /**
     * Get filtered consumption presets based on contract limits.
     *
     * @return array<string, int>
     */
    public function getPresetsProperty(): array
    {
        $contract = $this->contract;

        if (! $contract || ! $contract->hasConsumptionLimits()) {
            return $this->defaultPresets;
        }

        return array_filter(
            $this->defaultPresets,
            fn (int $value) => $contract->isConsumptionInRange($value)
        );
    }

    /**
     * Why a consumption chip is missing.
     *
     * A capped contract silently lost chips, so the picker looked broken rather
     * than restricted. The cap is a fact about the product, so it is stated.
     */
    public function getPresetNoticeProperty(): ?string
    {
        $contract = $this->contract;

        if (! $contract || count($this->presets) === count($this->defaultPresets)) {
            return null;
        }

        $min = $contract->consumption_limitation_min_x_kwh_per_y;
        $max = $contract->consumption_limitation_max_x_kwh_per_y;

        $range = match (true) {
            $min > 0 && $max > 0 => $this->formatKwh((int) $min).' ja '.$this->formatKwh((int) $max).' välillä',
            $max > 0 => 'enintään '.$this->formatKwh((int) $max),
            $min > 0 => 'vähintään '.$this->formatKwh((int) $min),
            default => null,
        };

        if ($range === null) {
            return null;
        }

        return "Osa kulutusvaihtoehdoista puuttuu, koska myyjä myy tätä sopimusta vain, kun vuosikulutus on {$range}.";
    }

    /**
     * The consumption the rank, the cheaper-contract list and the counterfactual
     * are calculated at.
     *
     * Those figures need every active contract priced at the same consumption,
     * which `ContractListCacheService` only precomputes for its preset
     * consumptions. Building that market-wide payload for an arbitrary number a
     * visitor types would put an uncached full-market calculation behind a text
     * field and give the cache unbounded cardinality, so a free value snaps to
     * the nearest supported preset instead. The contract's own price, receipt,
     * cost-table highlight and emissions still use the exact number, and
     * `rankBasisNotice` states the snap whenever it happens.
     */
    protected function rankConsumption(): int
    {
        if (array_key_exists('rankConsumption', $this->computedValueCache)) {
            return $this->computedValueCache['rankConsumption'];
        }

        $listCache = app(ContractListCacheService::class);

        if ($listCache->supportsConsumption($this->consumption)) {
            return $this->computedValueCache['rankConsumption'] = $this->consumption;
        }

        $nearest = $this->consumption;
        $bestDistance = null;

        foreach (ContractListCacheService::PRESET_CONSUMPTIONS as $preset) {
            $distance = abs($preset - $this->consumption);

            if ($bestDistance === null || $distance < $bestDistance) {
                $bestDistance = $distance;
                $nearest = $preset;
            }
        }

        return $this->computedValueCache['rankConsumption'] = $nearest;
    }

    /**
     * One sentence naming the comparison consumption when it is not the selected
     * one. Null when the two agree, which is every preset chip.
     */
    public function getRankBasisNoticeProperty(): ?string
    {
        $basis = $this->rankConsumption();

        if ($basis === $this->consumption) {
            return null;
        }

        return 'Sijoitus ja vaihtoehtojen hinnat on laskettu lähimmällä vertailukulutuksella '
            .$this->formatKwh($basis).'/v. Sopimuksen oma hinta-arvio käyttää tarkkaa kulutustasi '
            .$this->formatKwh($this->consumption).'/v.';
    }

    /**
     * Check if this is a legacy UUID and redirect if so.
     * Returns true if redirect was initiated.
     */
    protected function shouldRedirectLegacyUuid(string $contractId): bool
    {
        // Check if this looks like a legacy UUID (36 chars with hyphens)
        if (! preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/i', $contractId)) {
            return false;
        }

        // Look up by api_id
        $contract = ElectricityContract::where('api_id', $contractId)->first();

        if ($contract) {
            // Create a proper Laravel redirect response (not Livewire's redirector)
            $url = route('contract.detail', ['contractId' => $contract->id]);
            $response = new RedirectResponse($url, 301);

            throw new HttpResponseException($response);
        }

        return false;
    }

    /**
     * Redirect inactive contracts to the latest known replacement when available.
     */
    protected function redirectToLatestReplacementIfAvailable(ElectricityContract $contract): void
    {
        if ($contract->isActive()) {
            return;
        }

        $latestReplacement = $this->resolveLatestReplacementForRedirect($contract);

        if (! $latestReplacement || ! $latestReplacement->isActive()) {
            return;
        }

        $url = route('contract.detail', ['contractId' => $latestReplacement->id]);
        $response = new RedirectResponse($url, 301);

        throw new HttpResponseException($response);
    }

    /**
     * Resolve the latest forward replacement for redirects without lazy-loading
     * `replacedBy` / `activeContract` one link at a time. Bots commonly hit old
     * contract URLs, so keep this path bounded to fixed bulk queries.
     */
    protected function resolveLatestReplacementForRedirect(ElectricityContract $contract): ?ElectricityContract
    {
        $replacementIds = $this->getForwardReplacementChainIds($contract->id);

        if ($replacementIds->isEmpty()) {
            return null;
        }

        $depthById = $replacementIds->pluck('depth', 'id');

        return ElectricityContract::query()
            ->with('activeContract')
            ->whereIn('id', $replacementIds->pluck('id'))
            ->get()
            ->sortByDesc(fn (ElectricityContract $replacement) => $depthById[$replacement->id] ?? 0)
            ->first();
    }

    /**
     * Get the contract with all relations.
     */
    public function getContractProperty(): ?ElectricityContract
    {
        if ($this->contractCache !== null) {
            return $this->contractCache;
        }

        if ($this->isDefaultContractLookupCacheable()) {
            return $this->contractCache = Cache::remember(
                $this->contractLookupCacheKey(),
                Carbon::tomorrow(),
                fn () => $this->loadContract(),
            );
        }

        return $this->contractCache = $this->loadContract();
    }

    protected function loadContract(): ?ElectricityContract
    {
        return ElectricityContract::query()
            ->with(['company', 'electricitySource', 'activeContract'])
            ->find($this->contractId);
    }

    protected function isDefaultContractLookupCacheable(): bool
    {
        return ! app()->runningUnitTests()
            && request()->isMethod('GET')
            && request()->query() === [];
    }

    protected function contractLookupCacheKey(): string
    {
        return 'contract-detail:contract:v1:'.md5(json_encode([
            'contract_id' => $this->contractId,
            'version' => $this->contractPageCacheVersionHash(),
        ]));
    }

    protected function contractPageCacheVersionHash(): string
    {
        return $this->contractPageCacheVersionHashCache ??= app(ContractPageCacheVersion::class)->hash();
    }

    /**
     * Check if the contract is currently active (present in active_contracts table).
     */
    public function getIsActiveProperty(): bool
    {
        return $this->contract?->isActive() ?? false;
    }

    /**
     * The consumption the SEO surfaces (title, OG title, meta description) rank
     * at. Fixed so the title does not change when a visitor moves the
     * consumption chip.
     */
    protected const SEO_RANK_CONSUMPTION = 5000;

    /**
     * Get the contract's price rank for the SEO surfaces.
     */
    public function getPriceRankProperty(): ?int
    {
        return $this->seoRankSummary()['rank'];
    }

    /**
     * Get the size of the comparison the SEO surfaces quote.
     */
    public function getTotalContractsProperty(): int
    {
        return $this->seoRankSummary()['total'];
    }

    /**
     * Rank plus comparison size for the SEO surfaces, read from the SAME
     * eligible universe as the hero verdict box (`liveRank`/`liveTotalContracts`),
     * only pinned to the default consumption instead of the selected one.
     *
     * The two used to come from different scopes: the global 5 000 kWh rankings
     * count every active household contract whose limits allow 5 000 kWh, while
     * the hero universe is scoped to the viewed contract's own audience. On one
     * page the title said 291 contracts and the hero said 299. The global
     * rankings also always count HOUSEHOLD contracts, so a business contract's
     * title quoted a market its own hero was not ranked in.
     *
     * @return array{rank: ?int, total: int}
     */
    protected function seoRankSummary(): array
    {
        if (array_key_exists('seoRankSummary', $this->computedValueCache)) {
            return $this->computedValueCache['seoRankSummary'];
        }

        $contract = $this->contract;
        if (! $contract) {
            return $this->computedValueCache['seoRankSummary'] = ['rank' => null, 'total' => 0];
        }

        $consumption = $this->clampConsumption(self::SEO_RANK_CONSUMPTION, $contract);
        $rank = $this->rankingService()->getRankForConsumption($contract->id, $consumption);
        $total = $this->rankingService()->getTotalContractsForConsumption($contract->id, $consumption);

        if ($rank !== null && $total !== null) {
            return $this->computedValueCache['seoRankSummary'] = ['rank' => $rank, 'total' => $total];
        }

        // The per-consumption universe is unavailable, typically because the
        // contract's own limits push the basis off the cached preset
        // consumptions. Take both numbers from the global rankings together so
        // the pair still describes one comparison.
        return $this->computedValueCache['seoRankSummary'] = [
            'rank' => $this->rankingService()->getContractRank($contract->id),
            'total' => $this->rankingService()->getTotalActiveContracts(),
        ];
    }

    /**
     * Rank at the currently-selected consumption. Updates live when user
     * changes the consumption chip, unlike priceRank which is fixed at 5000 kWh
     * for SEO title stability.
     */
    public function getLiveRankProperty(): ?int
    {
        $contract = $this->contract;
        if (! $contract) {
            return null;
        }
        $basis = $this->rankConsumption();
        $cacheKey = 'liveRank:'.$contract->id.':'.$basis;
        if (array_key_exists($cacheKey, $this->computedValueCache)) {
            return $this->computedValueCache[$cacheKey];
        }

        return $this->computedValueCache[$cacheKey] = $this->rankingService()
            ->getRankForConsumption($contract->id, $basis);
    }

    public function getLiveTotalContractsProperty(): ?int
    {
        $contract = $this->contract;
        if (! $contract) {
            return null;
        }
        $basis = $this->rankConsumption();
        $cacheKey = 'liveTotalContracts:'.$contract->id.':'.$basis;
        if (array_key_exists($cacheKey, $this->computedValueCache)) {
            return $this->computedValueCache[$cacheKey];
        }

        return $this->computedValueCache[$cacheKey] = $this->rankingService()
            ->getTotalContractsForConsumption($contract->id, $basis);
    }

    /**
     * Cheaper alternatives at current consumption. Empty if the contract
     * is #1 (nothing is cheaper) or if consumption isn't cache-supported.
     */
    public function getCheaperContractsProperty(): Collection
    {
        $contract = $this->contract;
        if (! $contract) {
            return collect();
        }
        $basis = $this->rankConsumption();
        $cacheKey = 'cheaperContracts:'.$contract->id.':'.$basis;
        if (array_key_exists($cacheKey, $this->computedValueCache)) {
            return $this->computedValueCache[$cacheKey];
        }

        return $this->computedValueCache[$cacheKey] = $this->rankingService()
            ->getCheaperContracts($contract->id, $basis, 4);
    }

    /**
     * The contract directly behind this one in the ranking.
     *
     * The rank-1 hero verdict has no cheaper contract to compare against, so it
     * states the gap to the runner-up by name instead of an empty state.
     *
     * @return array{contract: ElectricityContract, total_cost: float, extra_cost: float}|null
     */
    public function getNextCheapestContractProperty(): ?array
    {
        $contract = $this->contract;
        if (! $contract) {
            return null;
        }

        $basis = $this->rankConsumption();
        $cacheKey = 'nextCheapestContract:'.$contract->id.':'.$basis;
        if (array_key_exists($cacheKey, $this->computedValueCache)) {
            return $this->computedValueCache[$cacheKey];
        }

        return $this->computedValueCache[$cacheKey] = $this->rankingService()
            ->getNextCheapestContract($contract->id, $basis);
    }

    protected function rankingService(): ContractRankingService
    {
        return $this->rankingServiceCache ??= app(ContractRankingService::class);
    }

    /**
     * One plain-Finnish sentence under the hero price stating what that figure
     * is, per pricing category: the spot estimate basis, the market-reset
     * current-price-plus-estimate split, or fixed-price certainty.
     *
     * It lives here and not in the Blade template for the same reason card copy
     * lives in `ContractCard\ContractCardCopy`: a sentence written in a template
     * drifts away from the numbers beside it. Phase 2 of the detail-page
     * overhaul moves this onto `ContractCardPresenter`; until then keep every
     * sentence generated from typed fields only, never from seller or LLM text.
     */
    public function getPriceQualifierProperty(): ?string
    {
        $contract = $this->contract;

        if (! $contract || $this->isPricingExcluded) {
            return null;
        }

        if (array_key_exists('priceQualifier', $this->computedValueCache)) {
            return $this->computedValueCache['priceQualifier'];
        }

        $pricing = $this->pricingViewDataFor($this->consumption);
        $facts = $this->pricingFacts();
        $package = $pricing?->energyPackage();

        // Division of labour with the hero's `Arvio` popover, which is built by
        // ContractCard\ContractCardCopy::estimate() from the same cost payload:
        //
        //   the popover  = HOW the estimate was calculated (the figures, the basis)
        //   the qualifier = WHAT KIND of price this is (the mechanism)
        //
        // They used to say the same thing twice, six lines apart. For a
        // consumption-effect contract the two were near verbatim, and the popover
        // was the better copy of the two (it also names what the effect depends
        // on); for a market reset the popover additionally states the cadence.
        // Where the popover exists, the qualifier now says only what the popover
        // cannot. Where it does NOT exist, the qualifier is the sole carrier and
        // keeps its full form: a fully fixed 12-month contract is not an estimate,
        // so `estimate()` returns null and there is no popover to defer to.
        $hasEstimateExplainer = $this->card?->estimate !== null;

        $qualifier = match (true) {
            $package !== null => 'Kuukausimaksu '.$this->formatEurosPerMonth((float) $package->number('monthly_fee_eur'))
                .' sisältää '.$this->formatKwh((int) round((float) $package->number('included_kwh'))).' sähköä kalenterikuukaudessa. '
                .'Ylittävä kulutus maksaa '.$this->formatCents((float) $package->number('excess_rate_cents_per_kwh')).' c/kWh.',
            $pricing?->energyRuleComparison() !== null => ContractCardCopy::energyRulePriceExplanation($pricing),
            $facts->isSpot => $this->spotPriceQualifier(),
            // Market wins over the consumption effect, exactly as the card
            // category does, so a reset contract that also has an effect is
            // described by its reset mechanism.
            $facts->isReset => $hasEstimateExplainer ? null : $this->resetPriceQualifier($pricing, $facts),
            $facts->hasConsumptionEffect => $hasEstimateExplainer ? null : $this->consumptionEffectPriceQualifier($pricing),
            $pricing?->supplierAdjustedEstimate() !== null => $this->supplierAdjustedPriceQualifier($pricing, $contract),
            default => $this->fixedPriceQualifier($pricing, $contract, $hasEstimateExplainer),
        };

        return $this->computedValueCache['priceQualifier'] = $qualifier;
    }

    /**
     * The mechanism, and only the mechanism.
     *
     * This is the hero's one plain-language explanation of what pörssisähkö is,
     * and the `Arvio` popover never says it, so it stays. What it no longer says
     * is the arithmetic: it used to name the trailing 12-month spot average and
     * the contract's margin, which the popover already carries (split into day and
     * night, so its version is strictly better) and which the itemised receipt
     * rows in Hintatiedot carry again. Three places for one pair of figures, six
     * lines apart in the case of the first two.
     *
     * A spot contract always has the popover: `ContractCardCopy::estimate()` falls
     * back to `rolling_365_spot` whenever the cost payload is a spot total, so
     * there is no branch here for its absence.
     */
    protected function spotPriceQualifier(): string
    {
        return 'Pörssisähkössä maksat sähkön tuntihinnan, joten vuosihinta on arvio.';
    }

    protected function resetPriceQualifier(?ContractPricingViewData $pricing, PricingCategoryFacts $facts): string
    {
        $reset = $pricing?->resetEstimate();
        $current = $this->qualifierCents($reset?->number('current_period_energy_price') ?? $pricing?->generalKwhPrice());
        $annual = $this->qualifierCents($reset?->number('annual_equivalent_energy_price'));
        $until = $facts->nextReset?->subDay();

        $head = $current !== null
            ? "Nykyinen energianhinta {$current} c/kWh"
            : 'Nykyisen hintajakson energianhinta';
        $head .= $until !== null
            ? ' on voimassa '.$until->format('j.n.Y').' asti'
            : ' on tiedossa';

        // "Sähköfutuurit" never appears without its plain-language gloss.
        $basis = match ($reset?->string('basis')) {
            'forward_premium' => 'nykyisistä sähköfutuureista eli tukkumarkkinan ennakkohinnoista ja vertailukelpoisista sopimuksista arvioidusta vähittäishinnan lisästä',
            'forward_curve_shift' => 'tukkumarkkinan ennakkohinnoista eli sähköfutuureista',
            'spot_seasonal_index' => 'pörssisähkön usean vuoden kausivaihtelusta',
            default => null,
        };

        if ($basis === null) {
            $cadence = ContractCardCopy::cadenceAdverb($facts->cadence);

            return "{$head}. Myyjä tarkistaa hinnan {$cadence}, joten koko vuoden hinta on arvio.";
        }

        // Two sentences, not one three-clause chain: the known figure is a fact and
        // the rest of the year is an estimate, and the reader should be able to
        // stop after the fact. The annual equivalent closes on a colon for the
        // same reason as the spot variant.
        $estimate = $annual !== null ? ": koko vuoden keskihinta noin {$annual} c/kWh" : '';

        return "{$head}. Seuraavat jaksot ovat arvio {$basis}{$estimate}.";
    }

    protected function consumptionEffectPriceQualifier(?ContractPricingViewData $pricing): string
    {
        $base = $this->qualifierCents(
            $pricing?->generalKwhPrice() ?? $pricing?->daytimeKwhPrice() ?? $pricing?->seasonalWinterDayKwhPrice()
        );

        $head = $base !== null
            ? "Arvio on laskettu sopimuksen kiinteällä perushinnalla {$base} c/kWh"
            : 'Arvio on laskettu sopimuksen kiinteällä perushinnalla';

        return "{$head}, ja lopullista hintaa nostaa tai laskee kulutusvaikutus, jonka suuruutta myyjä ei julkaise etukäteen.";
    }

    protected function supplierAdjustedPriceQualifier(
        ContractPricingViewData $pricing,
        ElectricityContract $contract,
    ): string {
        $estimate = $pricing->supplierAdjustedEstimate();
        $current = $this->qualifierCents($estimate?->number('current_energy_price'));
        $annual = $this->qualifierCents($estimate?->number('annual_equivalent_energy_price'));

        $fact = match ($contract->metering) {
            'Time' => $this->publishedTariffQualifier(
                'Nykyiset päivä- ja yöhinnat',
                $pricing->daytimeKwhPrice(),
                $pricing->nighttimeKwhPrice(),
            ),
            'Season' => $this->publishedTariffQualifier(
                'Nykyiset talvi- ja muun ajan hinnat',
                $pricing->seasonalWinterDayKwhPrice(),
                $pricing->seasonalOtherKwhPrice(),
            ),
            default => $current !== null
                ? "Nykyinen energianhinta {$current} c/kWh on myyjän julkaisema hinta."
                : 'Nykyinen energianhinta on myyjän julkaisema hinta.',
        };
        $comparison = $annual !== null
            ? " Vertailun 12 kuukauden vastaava keskihinta {$annual} c/kWh on Voltikan arvio."
            : ' Vertailun 12 kuukauden vastaava hinta on Voltikan arvio.';

        return $fact.$comparison;
    }

    protected function publishedTariffQualifier(string $label, ?float $first, ?float $second): string
    {
        $firstPrice = $this->qualifierCents($first);
        $secondPrice = $this->qualifierCents($second);

        return $firstPrice !== null && $secondPrice !== null
            ? "{$label} {$firstPrice} ja {$secondPrice} c/kWh ovat myyjän julkaisemia hintoja."
            : "{$label} ovat myyjän julkaisemia hintoja.";
    }

    protected function fixedPriceQualifier(?ContractPricingViewData $pricing, ElectricityContract $contract, bool $hasEstimateExplainer = false): string
    {
        $price = $this->qualifierCents($pricing?->generalKwhPrice());
        $subject = $price !== null ? "Energian hinta {$price} c/kWh" : 'Energian hinta';

        $termMonths = $pricing?->termMonths();

        // The comparison annualizes the real term, not a post-term continuation.
        if ($termMonths !== null && $termMonths > 0 && $termMonths < 12) {
            $basis = "Vertailuhinta perustuu ilmoitettuihin hintoihin {$termMonths} kuukauden sopimuskauden aikana.";

            return $hasEstimateExplainer
                ? $basis
                : $basis.' Vertailuhinta on sopimuskauden kustannus muunnettuna vuositasolle.';
        }

        if (in_array($contract->contract_type, ['FixedTerm', 'Fixed'], true)) {
            return 'Määräaikaisuus kertoo sopimuksen kestosta. Tarkista energian hinnat, hintajaksot ja hinnanmuutosehdot.';
        }

        return "{$subject} ei seuraa pörssin tuntihintaa, ja myyjän on ilmoitettava hinnanmuutoksesta etukäteen.";
    }

    protected function qualifierCents(mixed $value): ?string
    {
        return is_numeric($value) ? $this->formatCents((float) $value) : null;
    }

    /**
     * The contract name as Voltikka prints it.
     *
     * Sellers submit shouted names ("Hehku KIINTEÄ 12 kk - 0€ KUUKAUSIMAKSU ENSIMMÄISET
     * 3 KK!"). Printing that verbatim in the H1 and the title tag reads as spam, so
     * every user-visible surface goes through the shared sanitizer. The stored
     * `$contract->name` is untouched, because matching, imports and the price history
     * key off it.
     */
    public function getDisplayNameProperty(): string
    {
        $name = (string) ($this->contract?->name ?? '');

        return ContractContentSanitizer::displayName($name) ?: $name;
    }

    /**
     * Any contract name as Voltikka prints it, for the alternative-contract tiles and the
     * runner-up named in the verdict box. Same rule as the H1 and as both card templates.
     */
    public function displayNameFor(?string $name): string
    {
        return ContractContentSanitizer::displayName($name) ?: (string) $name;
    }

    /**
     * The shared contract-card view model for this page's pricing surfaces.
     *
     * The detail page is the third consumer of `ContractCard\ContractCardPresenter`, after
     * the two card templates. It exists so the page cannot show less truth than the listing
     * card that links to it: the page used to print "Energiahinta 0,00 c/kWh" on a Hybrid
     * with no consumption-effect row, label a spot contract's flat intro price "Marginaali",
     * and compute an energy price from a null margin as if it were zero. Category band,
     * receipt rows, warning pills and the seller CTA all come from here now.
     *
     * `calculated_cost` / `pricing_integrity` are set on the model because that is the shape
     * the presenter reads on listings, where the batch metric cache attaches them. Neither is
     * a database column, so nothing is persisted.
     */
    public function getCardProperty(): ?ContractCardView
    {
        $contract = $this->contract;

        if (! $contract) {
            return null;
        }

        $cacheKey = 'card:'.$this->consumption;
        if (array_key_exists($cacheKey, $this->computedValueCache)) {
            return $this->computedValueCache[$cacheKey];
        }

        $contract->calculated_cost = $this->calculatedCost;
        $contract->pricing_integrity = $this->pricingIntegrity;
        $contract->comparability = $this->pricingComparability;
        $contract->exceeds_consumption_limit = ! $contract->isConsumptionInRange($this->consumption);

        return $this->computedValueCache[$cacheKey] = app(ContractCardPresenter::class)
            ->present(
                contract: $contract,
                prices: app(PricingMode::class)->enabled() ? [] : $this->latestPrices,
                consumption: $this->consumption,
                detailed: true,
            );
    }

    /**
     * The seller's own description, cleaned for display. Null when nothing readable is
     * left, so the section is dropped rather than rendered with an empty body.
     */
    public function getDescriptionHtmlProperty(): ?string
    {
        return ContractContentSanitizer::descriptionHtml($this->contract?->extra_information_fi);
    }

    public function getDescriptionTextProperty(): ?string
    {
        return ContractContentSanitizer::descriptionText($this->contract?->long_description);
    }

    /**
     * Billing intervals with the upstream language duplicates collapsed.
     *
     * `billing_frequency` is stored as the raw localized map (`EN`/`FI`/`SV`/`Default`),
     * and every observed contract repeats the same Finnish string in all three language
     * slots, so the terms row printed "1 kk, 1 kk, 1 kk, ". A bare "12" is expanded and
     * an explicit "Ei ilmoitettu" is dropped, so the terms grid never carries a row that
     * says nothing.
     *
     * @return list<string>
     */
    public function getBillingFrequencyLabelsProperty(): array
    {
        return ContractContentSanitizer::billingFrequencyLabels($this->contract?->billing_frequency);
    }

    /**
     * Get SEO page title.
     */
    public function getPageTitleProperty(): string
    {
        return $this->seoPresentation()['pageTitle'];
    }

    /**
     * Get OG title for social sharing.
     */
    public function getOgTitleProperty(): string
    {
        return $this->seoPresentation()['ogTitle'];
    }

    /**
     * Get SEO meta description.
     */
    public function getMetaDescriptionProperty(): string
    {
        return $this->seoPresentation()['metaDescription'];
    }

    protected function formatEuro(float $value): string
    {
        return number_format((int) round($value), 0, ',', ' ').' €';
    }

    protected function formatCents(float $value): string
    {
        return number_format($value, 2, ',', ' ');
    }

    protected function formatEurosPerMonth(float $value): string
    {
        return number_format($value, 2, ',', ' ').' €/kk';
    }

    protected function formatKwh(int $value): string
    {
        return number_format($value, 0, ',', ' ').' kWh';
    }

    /**
     * Get the calculated cost for the contract.
     */
    public function getCalculatedCostProperty(): array
    {
        return $this->pricingViewDataFor($this->consumption)?->toArray() ?? [];
    }

    /**
     * Signed server facts for the two seller-order CTA events.
     *
     * The displayed annual price uses the exact selected consumption. The live
     * rank can use the nearest supported comparison consumption. Keep both
     * bases in the context and do not use the fixed 5,000 kWh SEO rank.
     */
    public function getContractOrderClickContextProperty(): string
    {
        $contract = $this->contract;
        $calculatedCost = $this->calculatedCost;
        $annualPrice = $calculatedCost['total_cost'] ?? null;
        $pricingBasis = $calculatedCost['pricing_basis'] ?? null;

        return app(ContractOrderClickContextSigner::class)->sign(
            contractId: (string) $contract->id,
            contractName: (string) $contract->name,
            companyName: (string) ($contract->company?->name ?? $contract->company_name),
            annualPriceEur: is_numeric($annualPrice) ? (float) $annualPrice : null,
            consumptionKwh: $this->consumption,
            priceRank: $this->liveRank,
            rankTotal: $this->liveTotalContracts,
            rankConsumptionKwh: $this->rankConsumption(),
            isEstimate: ($calculatedCost['is_estimate'] ?? false) === true,
            pricingBasis: is_string($pricingBasis) && $pricingBasis !== '' ? $pricingBasis : null,
        );
    }

    /**
     * The same calculation path as the hero price, at any consumption.
     *
     * The static per-consumption cost table reads it for 2 000 / 5 000 / 10 000 /
     * 18 000 kWh, so the table can never disagree with the figure above it.
     * This compatibility adapter keeps the existing public array shape.
     *
     * @return array<string, mixed>
     */
    protected function calculatedCostFor(int $consumption): array
    {
        return $this->pricingViewDataFor($consumption)?->toArray() ?? [];
    }

    /**
     * Resolve one typed pricing view per consumption for this request.
     */
    protected function pricingViewDataFor(int $consumption): ?ContractPricingViewData
    {
        if (array_key_exists($consumption, $this->pricingViewDataCache)) {
            return $this->pricingViewDataCache[$consumption];
        }

        $contract = $this->contract;

        if (! $contract || (! $contract->isActive() && ! app(PublicPriceCalculationPolicy::class)->allowsCalculation())) {
            return $this->pricingViewDataCache[$consumption] = null;
        }

        $cachedMetric = $this->cachedMetricSetFor($consumption)?->metric($contract->id);
        if ($contract->isActive() && $cachedMetric !== null
            && ! in_array('cached_source_evidence_is_not_current', $cachedMetric->pricing()->assumptions(), true)) {
            $this->computedValueCache['pricingIntegrity:'.$consumption] = $cachedMetric->integrity()?->toArray();

            return $this->pricingViewDataCache[$consumption] = $cachedMetric->pricing();
        }

        if (! app(PublicPriceCalculationPolicy::class)->allowsCalculation()
            && ! $this->calculatesCustomConsumptionOnRead($contract, $consumption)) {
            return $this->pricingViewDataCache[$consumption] = null;
        }

        $usage = new EnergyUsage(
            total: $consumption,
            basicLiving: $consumption,
        );

        $canonicalPricing = app(CanonicalContractPricingService::class);
        if ($canonicalPricing->enabled()) {
            $evaluation = $canonicalPricing->evaluate($contract, $usage);
            $this->computedValueCache['pricingIntegrity:'.$consumption] = $evaluation['integrity']->toArray();

            return $this->pricingViewDataCache[$consumption] = ContractPricingViewData::fromCanonicalOutcome($evaluation['outcome']);
        }

        $calculator = app(ContractPriceCalculator::class);
        $priceComponents = $this->getNormalizedPriceComponents($contract);

        $contractData = [
            'contract_type' => $contract->contract_type,
            'pricing_model' => $contract->pricing_model,
            'metering' => $contract->metering,
        ];

        $spotPriceAvg = SpotPriceAverage::latestRolling365Days();
        $spotPriceDay = $spotPriceAvg?->day_avg_with_tax;
        $spotPriceNight = $spotPriceAvg?->night_avg_with_tax;

        return $this->pricingViewDataCache[$consumption] = ContractPricingViewData::fromLegacyResult(
            $calculator->calculate($priceComponents, $contractData, $usage, $spotPriceDay, $spotPriceNight),
        );
    }

    /**
     * Whether a render without action permission may price this one contract at a custom consumption.
     *
     * This covers the GET and later Livewire updates of the same page: bill inputs grant no
     * permission, and a GET-only rule would drop the price as soon as the visitor typed a bill.
     *
     * User decision 2026-12-02: listing, company and bill-mode cards deep-link `?kulutus=N`, and a
     * cache-only GET left the visitor's own consumption without an annual price. Pricing one
     * contract is cheap; the expensive work the cache policy guards is the market-wide build. So a
     * GET prices this contract alone at a non-preset consumption, while rank, alternatives and the
     * counterfactual stay on the cached nearest preset (`rankConsumption()`). Presets stay
     * cache-only, because a missing preset means a cold or broken generation, and inactive
     * contracts keep their explicit-action rule.
     */
    protected function calculatesCustomConsumptionOnRead(ElectricityContract $contract, int $consumption): bool
    {
        return $contract->isActive()
            && ! app(ContractListCacheService::class)->supportsConsumption($consumption);
    }

    /**
     * The shared metric set for one consumption.
     *
     * The first read also loads the selected consumption and the in-range cost-table levels in
     * one batch: each metrics read checks current contract availability with a database query,
     * and a batch makes that check once instead of once per level (Sentry 154033205).
     */
    protected function cachedMetricSetFor(int $consumption): ?ContractMetricSet
    {
        if ($this->cachedMetricSets !== null && array_key_exists($consumption, $this->cachedMetricSets)) {
            return $this->cachedMetricSets[$consumption];
        }

        $levels = [$consumption];
        if ($this->cachedMetricSets === null) {
            $levels[] = $this->consumption;
            foreach (array_keys(self::COST_TABLE_CONSUMPTIONS) as $level) {
                if ($this->contract?->isConsumptionInRange($level)) {
                    $levels[] = $level;
                }
            }
        }

        $this->cachedMetricSets = ($this->cachedMetricSets ?? [])
            + app(ContractListCacheService::class)->getCachedMetricsForConsumptions($levels);

        return $this->cachedMetricSets[$consumption];
    }

    /**
     * The deterministic pricing-integrity verdict for this contract, or null when
     * canonical pricing is disabled or the contract is not assessed.
     *
     * @return array<string, mixed>|null
     */
    public function getPricingIntegrityProperty(): ?array
    {
        $contract = $this->contract;
        $canonicalPricing = app(CanonicalContractPricingService::class);

        if (! $contract || ! $canonicalPricing->enabled()) {
            return null;
        }

        $this->pricingViewDataFor($this->consumption);

        return $this->computedValueCache['pricingIntegrity:'.$this->consumption] ?? null;
    }

    /**
     * The comparison verdict (comparability enum value) for this contract, or null
     * when canonical pricing is disabled.
     */
    public function getPricingComparabilityProperty(): ?string
    {
        $contract = $this->contract;
        $canonicalPricing = app(CanonicalContractPricingService::class);

        if (! $contract || ! $canonicalPricing->enabled()) {
            return null;
        }

        return $this->pricingViewDataFor($this->consumption)?->comparability()?->value;
    }

    /**
     * Explain an unavailable annual price without displaying a fabricated zero.
     *
     * @return array{heading: string, body: string}|null
     */
    public function getPriceAvailabilityNoticeProperty(): ?array
    {
        if ($this->pricingViewDataFor($this->consumption)?->total() !== null || $this->isPricingExcluded) {
            return null;
        }

        return [
            'heading' => 'Vuosihinta ei ole vielä saatavilla tällä kulutuksella',
            'body' => 'Valitse kulutusvalinta tai syötä vuosikulutuksesi, niin laskemme hinnan. Puuttuva hinta ei tarkoita maksutonta sähköä.',
        ];
    }

    /**
     * Whether canonical pricing excludes this contract from comparison.
     */
    public function getIsPricingExcludedProperty(): bool
    {
        $comparability = $this->pricingComparability;

        return in_array($comparability, ['excluded_incomplete', 'excluded_unknown_future'], true);
    }

    /**
     * The static per-consumption cost table.
     *
     * It renders server-side for every visitor regardless of the interactive
     * selection, because the query it answers ("paljonko tämä sopimus maksaa
     * 18 000 kWh kulutuksella?") is a search query and the answer has to be in
     * the initial HTML. It does not depend on the selected consumption, only the
     * highlighted row does, so it stays inside the cached canonical payload.
     *
     * A row outside the contract's own consumption limits is kept and marked
     * unavailable rather than dropped: a missing row reads as missing data.
     *
     * @return list<array{consumption: int, hint: string, in_range: bool, total_cost: ?float, monthly_cost: ?float}>
     */
    public function getConsumptionCostTableProperty(): array
    {
        $contract = $this->contract;

        if (! $contract || $this->isPricingExcluded) {
            return [];
        }

        $rows = [];

        foreach (self::COST_TABLE_CONSUMPTIONS as $consumption => $hint) {
            $inRange = $contract->isConsumptionInRange($consumption);
            $total = null;

            if ($inRange) {
                $total = $this->pricingViewDataFor($consumption)?->total();
            }

            $rows[] = [
                'consumption' => $consumption,
                'hint' => $hint,
                'in_range' => $inRange,
                'total_cost' => $total,
                'monthly_cost' => $total !== null ? $total / 12 : null,
            ];
        }

        return $rows;
    }

    /**
     * The one line under the cost table that prices the alternative the visitor
     * is really deciding against: a fixed or market-reset contract is compared
     * with a typical pörssisähkö contract, a spot contract with the cheapest
     * fully fixed one. It is the "price of certainty" both ways round.
     *
     * The sentence lives in PHP, generated from typed fields only, for the same
     * reason as `getPriceQualifierProperty()`: a Finnish sentence written in a
     * template drifts away from the numbers beside it.
     *
     * Both sides are read at `rankConsumption()`, so the figure it quotes and
     * the figure it compares against are always priced at the same consumption,
     * and the sentence names that consumption itself.
     *
     * @return array{text: string, url: string, label: string, self_cost: float, reference_cost: float, reference_name: string, reference_bucket: string}|null
     */
    public function getSpotCounterfactualProperty(): ?array
    {
        $contract = $this->contract;

        if (! $contract || $this->isPricingExcluded) {
            return null;
        }

        $basis = $this->rankConsumption();
        $memoKey = 'spotCounterfactual:'.$basis;
        if (array_key_exists($memoKey, $this->computedValueCache)) {
            return $this->computedValueCache[$memoKey];
        }

        return $this->computedValueCache[$memoKey] = $this->buildSpotCounterfactual($contract, $basis);
    }

    /**
     * @return array{text: string, url: string, label: string, self_cost: float, reference_cost: float, reference_name: string, reference_bucket: string}|null
     */
    protected function buildSpotCounterfactual(ElectricityContract $contract, int $basis): ?array
    {
        $selfCost = $this->pricingViewDataFor($basis)?->total();

        if ($selfCost === null) {
            return null;
        }
        $bucket = PricingBucket::fromFacts($this->pricingFacts());
        $isSpot = $bucket === PricingBucket::Spot;

        $reference = $isSpot
            ? PricingBucket::Fixed
            : PricingBucket::Spot;

        $summary = $this->rankingService()->getBucketCostSummary($contract->id, $basis, $reference);

        // A spot contract is compared with the CHEAPEST fixed price, because
        // certainty is something the visitor buys deliberately and they would
        // buy the cheapest of it. A fixed or reset contract is compared with the
        // MEDIAN spot contract, because "what if I had taken pörssisähkö" is a
        // question about the typical outcome, not the best one on the market.
        $referenceCost = $isSpot ? ($summary['cheapest_cost'] ?? null) : ($summary['median_cost'] ?? null);

        if (! is_numeric($referenceCost) || ! is_finite((float) $referenceCost)) {
            return null;
        }

        $referenceCost = (float) $referenceCost;
        $difference = abs($referenceCost - $selfCost);
        $consumptionLabel = $this->formatKwh($basis);
        $referenceEuro = $this->formatEuro($referenceCost);

        if ($isSpot) {
            $head = "Vertailun vuoksi: halvin kiinteähintainen sopimus maksaisi samalla {$consumptionLabel} kulutuksella arviolta {$referenceEuro} vuodessa.";

            $tail = match (true) {
                $difference < 1 => 'Ero tämän sopimuksen 12 kuukauden arvioon on alle euron vuodessa.',
                $referenceCost > $selfCost => 'Hintavarmuudesta maksaisit siis arviolta '.$this->formatEuro($difference).' vuodessa.',
                default => 'Kiinteä hinta olisi siis arviolta '.$this->formatEuro($difference).' vuodessa edullisempi.',
            };

            return [
                'text' => "{$head} {$tail}",
                'url' => '/sahkosopimus/kiintea-hinta',
                'label' => 'Katso kiinteähintaiset sopimukset',
                // Read-only figures for the redesign's two-bar comparison. The sentence
                // above states the same facts in text.
                'self_cost' => $selfCost,
                'reference_cost' => $referenceCost,
                'reference_name' => 'Halvin kiinteä hinta',
                'reference_bucket' => PricingBucket::Fixed->value,
            ];
        }

        $spotBasis = ($summary['estimate_method'] ?? null) === 'forward_curve_spot'
            ? 'seuraavan 12 kuukauden tukkumarkkinan ennakkohintoja sekä toteutuneiden päivä- ja yöhintojen eroa'
            : 'viimeisen 12 kuukauden toteutunutta pörssikeskihintaa';
        $head = "Vertailun vuoksi: tyypillinen pörssisähkösopimus maksaisi samalla {$consumptionLabel} kulutuksella arviolta {$referenceEuro} vuodessa, kun laskennassa käytetään {$spotBasis}.";

        $tail = match (true) {
            $difference < 1 => 'Ero tämän sopimuksen 12 kuukauden arvioon on alle euron vuodessa.',
            $selfCost > $referenceCost => 'Hintavarmuudesta maksat siis arviolta '.$this->formatEuro($difference).' vuodessa.',
            default => 'Tämä sopimus on siis arviolta '.$this->formatEuro($difference).' vuodessa edullisempi.',
        };

        return [
            'text' => "{$head} {$tail}",
            'url' => '/sahkosopimus/porssisahko',
            'label' => 'Katso pörssisopimukset',
            'self_cost' => $selfCost,
            'reference_cost' => $referenceCost,
            'reference_name' => 'Tyypillinen pörssisähkö',
            'reference_bucket' => PricingBucket::Spot->value,
        ];
    }

    /**
     * The cheapest contract of the same pricing type, for the alternatives
     * module.
     *
     * The two cheapest contracts on the page are almost always pörssisähkö,
     * because ranking puts spot on top. A visitor who came for a fixed price is
     * then offered nothing they would actually buy, so one same-type option sits
     * beside them.
     *
     * @return array{contract: ElectricityContract, total_cost: float, savings: float, label: string}|null
     */
    public function getSameTypeAlternativeProperty(): ?array
    {
        $contract = $this->contract;

        if (! $contract || $this->isPricingExcluded) {
            return null;
        }

        $basis = $this->rankConsumption();
        $memoKey = 'sameTypeAlternative:'.$basis;
        if (array_key_exists($memoKey, $this->computedValueCache)) {
            return $this->computedValueCache[$memoKey];
        }

        $facts = $this->pricingFacts();
        $bucket = PricingBucket::fromFacts($facts);
        $summary = $this->rankingService()->getBucketCostSummary($contract->id, $basis, $bucket);

        $alternativeId = $summary['cheapest_id'] ?? null;
        $alternativeCost = $summary['cheapest_cost'] ?? null;

        if ($alternativeId === null || ! is_numeric($alternativeCost)) {
            return $this->computedValueCache[$memoKey] = null;
        }

        $alternative = ElectricityContract::query()->with('company')->find($alternativeId);

        if (! $alternative) {
            return $this->computedValueCache[$memoKey] = null;
        }

        $selfCost = $this->pricingViewDataFor($basis)?->total();

        return $this->computedValueCache[$memoKey] = [
            'contract' => $alternative,
            'total_cost' => (float) $alternativeCost,
            'savings' => $selfCost !== null ? $selfCost - (float) $alternativeCost : 0.0,
            'label' => $facts->category->label(),
        ];
    }

    /**
     * The hero's fused price + verdict statement.
     *
     * Phase 4 dissolved the boxed "verdict card" (a tier strip plus two labelled
     * cells) into one sentence beside the price, because the box competed with the
     * price it was supposed to qualify and its tier strip carried emerald/amber/red
     * price semantics that DESIGN.md reserves for measured emissions.
     *
     * Every string here is generated from typed fields, for the same reason as
     * `getPriceQualifierProperty()`: a Finnish sentence written in Blade drifts away
     * from the numbers beside it. Every figure is read at `rankConsumption()`, so
     * the whole statement moves with the consumption picker.
     *
     * @return array{rank: int, total: int, marker_percent: float, comparison: ?string, show_cheaper_link: bool, note: string}|null
     */
    public function getHeroVerdictProperty(): ?array
    {
        $contract = $this->contract;

        if (! $contract || $this->isPricingExcluded) {
            return null;
        }

        $basis = $this->rankConsumption();
        $memoKey = 'heroVerdict:'.$basis;
        if (array_key_exists($memoKey, $this->computedValueCache)) {
            return $this->computedValueCache[$memoKey];
        }

        $rank = $this->liveRank;
        $total = $this->liveTotalContracts;

        if ($rank === null || $total === null || $total < 1) {
            return $this->computedValueCache[$memoKey] = null;
        }

        // Keep the marker inside the rail so rank 1 and the last rank are both visible.
        $markerPercent = $total > 1 ? (($rank - 1) / ($total - 1)) * 100 : 0.0;
        $markerPercent = max(2.0, min(98.0, $markerPercent));

        return $this->computedValueCache[$memoKey] = [
            'rank' => $rank,
            'total' => $total,
            'marker_percent' => round($markerPercent, 1),
            'comparison' => $this->heroVerdictComparison($rank),
            'show_cheaper_link' => $rank > 1 && $this->cheaperContracts->isNotEmpty(),
            'note' => $this->heroVerdictNote(),
        ];
    }

    /**
     * The money half of the verdict line.
     *
     * Rank 1 compares against the runner-up by name, never against nothing: the page
     * with the strongest claim to make must not fall silent, and `cheaperContracts`
     * is empty by definition at rank 1.
     */
    protected function heroVerdictComparison(int $rank): ?string
    {
        if ($rank === 1) {
            $next = $this->nextCheapestContract;

            if ($next === null) {
                // A standalone statement rather than a comparison clause, so it keeps
                // its capital after the separator.
                return 'Ainoa vertailukelpoinen sopimus tällä kulutuksella';
            }

            $name = $this->displayNameFor($next['contract']->name ?? null);
            $gap = (float) ($next['extra_cost'] ?? 0);

            return $gap >= 1
                ? 'n. '.$this->nonBreakingMoney($this->formatEuro($gap).'/v').' halvempi kuin seuraavaksi halvin ('.$name.')'
                : 'yhtä edullinen kuin seuraavaksi halvin ('.$name.')';
        }

        $cheapest = $this->cheaperContracts->first();

        if ($cheapest === null) {
            return null;
        }

        $gap = (float) ($cheapest['savings'] ?? 0);
        $cheapestCost = $cheapest['total_cost'] ?? null;

        if ($gap < 1) {
            return 'yhtä edullinen kuin vertailun halvin sopimus';
        }

        $line = $this->nonBreakingMoney($this->formatEuro($gap).'/v').' kalliimpi kuin halvin';

        return is_numeric($cheapestCost)
            ? $line.' ('.$this->nonBreakingMoney($this->formatEurosPerMonth((float) $cheapestCost / 12)).')'
            : $line;
    }

    /**
     * Glue a figure to its unit with a non-breaking space.
     *
     * The verdict line is the one place on the page where a money figure sits inside
     * parentheses in running text, and at 390 px a normal space let "(34,05" and
     * "€/kk)" land on two lines. Mid-parenthetical wraps were a Phase 4 defect.
     */
    protected function nonBreakingMoney(string $value): string
    {
        return str_replace(' €', "\u{00A0}€", $value);
    }

    /**
     * The small print under the verdict line: the date, and why the contracts at
     * the top of the comparison are what they are.
     *
     * It used to restate the basis as well ("perustuu 12 kuukauden hinta-arvioon
     * 5 000 kWh vuosikulutuksella"), which made the hero say the comparison
     * consumption three times and the word "arvio" four times. Both facts are
     * already on screen: the line under the price states the consumption and the
     * VAT basis, the `Arvio` popover is the page's single estimate marker, and
     * when the rank basis genuinely differs from the selected consumption
     * `getRankBasisNoticeProperty()` names both figures. The date is what only
     * this sentence carries, so the date is what it keeps.
     */
    protected function heroVerdictNote(): string
    {
        $calculatedAt = $this->cachedMetricSetFor($this->rankConsumption())?->toArray()['calculated_at'] ?? null;
        $note = $calculatedAt === null
            ? ''
            : 'Sijoitus laskettu '.Carbon::parse($calculatedAt)->setTimezone('Europe/Helsinki')->format('j.n.Y').'.';

        if ($this->pricingFacts()->isSpot) {
            return $note;
        }

        $cheapest = $this->cheaperContracts;

        if ($cheapest->isEmpty()) {
            return $note;
        }

        $spotCount = $cheapest->filter(fn (array $row): bool => ($row['contract']->pricing_model ?? null) === 'Spot')->count();

        if ($spotCount * 2 <= $cheapest->count()) {
            return $note;
        }

        return trim($note.' Vertailun halvimmat sopimukset ovat pääosin pörssisähköä, jonka vuosihinta on arvio.');
    }

    /**
     * Quiet notes under the itemised price rows.
     *
     * Both replace a block that used to duplicate something else on the page: the
     * market-reset facts repeated the hero qualifier inside a boxed notice, and the
     * promotion had a "TARJOUS" mini-hero with its own price, strikethrough normal
     * price and green savings chip, which restated the hero price in sales-page
     * visual language.
     *
     * @return list<string>
     */
    public function getReceiptNotesProperty(): array
    {
        if (! $this->contract || $this->isPricingExcluded) {
            return [];
        }

        $pricing = $this->pricingViewDataFor($this->consumption);
        $notes = [];
        $floorNote = ContractCardCopy::modelFloorNote($pricing);
        if ($floorNote !== null) {
            $notes[] = $floorNote;
        }

        $reset = ResetEstimateCopy::receiptNote(
            $pricing?->resetEstimate()?->toArray()
        );

        if ($reset !== null) {
            $notes[] = $reset;
        }

        $supplierAdjusted = SupplierAdjustedEstimateCopy::receiptNote($pricing?->supplierAdjustedEstimate());
        if ($supplierAdjusted !== null) {
            $notes[] = $supplierAdjusted;
        }

        $savings = $pricing?->discountSaving();
        $period = 'ensimmäisenä vuonna';

        $term = $pricing?->contractTerm();
        if (app(PricingMode::class)->enabled() && $term !== null) {
            $termSavings = $term->number('discount_savings_total');
            $termMonths = $term->integer('months');
            if ($termSavings !== null && $termMonths !== null) {
                $savings = $termSavings;
                $period = $termMonths.' kuukauden sopimuskauden aikana';
            }
        }

        if ($pricing?->includesDiscounts() && $savings !== null && $savings > 0) {
            $notes[] = $pricing->benefitIsEstimate()
                ? 'Arvioitu säästö '.$this->formatEuro($savings).' '.$period.'. Normaalihinta voi muuttua. Säästö ei ole taattu.'
                : 'Tarjous on huomioitu arviossa vain voimassaoloajaltaan: säästät noin '
                    .$this->formatEuro($savings).' '.$period.' verrattuna normaalihintaan.';
        }

        return $notes;
    }

    /**
     * Whether the hero's pricing-category label can link to the FAQ item that
     * explains the mechanism. The item is dropped when its facts are missing, and a
     * link to an anchor that does not exist is worse than a plain label.
     */
    public function getHasPricingMechanismFaqProperty(): bool
    {
        foreach ($this->faqItems as $item) {
            if (($item['id'] ?? null) === 'faq-miten') {
                return true;
            }
        }

        return false;
    }

    /**
     * The "Kannattaako X?" verdict paragraphs.
     *
     * Two generated paragraphs: where the contract sits in the comparison at the
     * selected consumption, and what its pricing type means for the buyer. Both
     * are assembled from typed fields only, never from seller or LLM text, for
     * the same reason as `getPriceQualifierProperty()` and the counterfactual.
     *
     * Every figure in it is read at `rankConsumption()`, so the paragraph moves
     * with the consumption picker instead of quoting a frozen 5 000 kWh market.
     *
     * @return array{heading: string, paragraphs: list<string>, basis: string, show_cheaper_link: bool}|null
     */
    public function getVerdictProperty(): ?array
    {
        $contract = $this->contract;

        if (! $contract || $this->isPricingExcluded) {
            return null;
        }

        $basis = $this->rankConsumption();
        $memoKey = 'verdict:'.$basis;
        if (array_key_exists($memoKey, $this->computedValueCache)) {
            return $this->computedValueCache[$memoKey];
        }

        $rank = $this->liveRank;
        $total = $this->liveTotalContracts;

        if ($rank === null || $total === null || $total < 1) {
            return $this->computedValueCache[$memoKey] = null;
        }

        return $this->computedValueCache[$memoKey] = [
            'heading' => 'Kannattaako '.$this->displayName.'?',
            'paragraphs' => [
                $this->verdictPositionParagraph($rank, $total, $basis),
                $this->verdictCharacterParagraph($contract),
            ],
            'basis' => 'Arvio perustuu sopimuksen hintasijoitukseen, hintatyyppiin ja 12 kuukauden hinta-arvioon '
                .$this->formatKwh($basis).' vuosikulutuksella.',
            'show_cheaper_link' => $rank > 1 && $this->cheaperContracts->isNotEmpty(),
        ];
    }

    /**
     * Where the contract sits in the comparison, and how big the money gap is.
     *
     * Rank 1 states the lead over the runner-up, exactly as the hero verdict box
     * does, because `cheaperContracts` is empty by definition at rank 1 and the
     * page with the strongest claim must not fall silent.
     */
    protected function verdictPositionParagraph(int $rank, int $total, int $basis): string
    {
        $name = $this->displayName;
        $consumption = $this->formatKwh($basis);
        $totalLabel = number_format($total, 0, ',', ' ');

        if ($rank === 1) {
            $head = "{$name} on 12 kuukauden hinta-arviolla vertailun halvin: {$totalLabel} vertaillusta sopimuksesta "
                ."yksikään ei ole edullisempi {$consumption} vuosikulutuksella.";

            $next = $this->nextCheapestContract;

            if ($next === null) {
                return $head.' Tällä kulutuksella vertailussa ei ole muita sopimuksia.';
            }

            $nextName = $this->displayNameFor($next['contract']->name ?? null);
            $gap = (float) ($next['extra_cost'] ?? 0);

            return $gap >= 1
                ? $head." Seuraavaksi halvin sopimus ({$nextName}) maksaa arviolta ".$this->formatEuro($gap).' vuodessa enemmän.'
                : $head." Seuraavaksi halvin sopimus ({$nextName}) maksaa arviolta saman verran.";
        }

        $cheaper = $rank - 1;
        $pricier = max(0, $total - $rank);
        $percentile = $rank / $total;

        // The absolute top-25 tier also needs the percentile guard the hero verdict
        // does not: in a small universe rank 2 of 2 is the most expensive contract
        // there is, and calling it "kärkipäässä" would contradict the counts in the
        // same sentence.
        $tier = match (true) {
            $rank <= 25 && $percentile <= 0.33 => 'vertailun kärkipäässä',
            $percentile <= 0.33 => 'vertailun edullisemmassa kolmanneksessa',
            $percentile <= 0.66 => 'markkinoiden keskitasoa',
            default => 'vertailun kalliimmassa päässä',
        };

        $counts = $cheaper === 1 ? '1 on halvempi' : number_format($cheaper, 0, ',', ' ').' on halvempia';
        if ($pricier > 0) {
            $counts .= $pricier === 1 ? ' ja 1 kalliimpi' : ' ja '.number_format($pricier, 0, ',', ' ').' kalliimpia';
        }

        $head = "{$name} on hinnaltaan {$tier}: {$totalLabel} vertaillusta sopimuksesta {$counts} {$consumption} vuosikulutuksella.";

        $cheapest = $this->cheaperContracts->first();

        if ($cheapest === null) {
            return $head;
        }

        $gap = (float) ($cheapest['savings'] ?? 0);

        if ($gap < 1) {
            return $head.' Ero vertailun halvimpaan sopimukseen on alle euron vuodessa.';
        }

        return $head.' Vertailun halvimpaan sopimukseen verrattuna maksat arviolta '.$this->formatEuro($gap)
            .' vuodessa enemmän, eli noin '.$this->formatEurosPerMonth($gap / 12).'.';
    }

    /**
     * What the pricing type means for the buyer, and who the contract suits.
     *
     * Same decision order as the card band and the hero qualifier: spot, then
     * market reset, then consumption effect, then fixed.
     */
    /**
     * The contract's fixed-term length in months, when it is an exact number.
     *
     * `calculated_cost.term_months` is the primary source, but it is null whenever
     * another branch of the calculator claimed the contract first (a Hybrid is costed
     * base-only and reports no term), so `fixed_time_range` is the fallback. Only its
     * exact buckets are used; a range like `Between711` is not a number.
     */
    protected function termMonths(): ?int
    {
        $months = $this->pricingViewDataFor($this->consumption)?->termMonths();

        if ($months !== null && $months > 0) {
            return $months;
        }

        return match ($this->contract?->fixed_time_range) {
            'Fixed6' => 6,
            'Fixed12' => 12,
            'Fixed24' => 24,
            default => null,
        };
    }

    protected function verdictCharacterParagraph(ElectricityContract $contract): string
    {
        $pricing = $this->pricingViewDataFor($this->consumption);
        if ($pricing?->energyRuleComparison() !== null) {
            return ContractCardCopy::energyRulePriceExplanation($pricing);
        }
        $facts = $this->pricingFacts();

        if ($facts->isSpot) {
            return 'Pörssisähkössä hinta muuttuu joka tunti, joten vuosihinta on aina arvio. Sopimus sopii, jos siedät '
                .'hintavaihtelua tai voit siirtää kulutustasi halvoille tunneille. Jos haluat tasaisen ja ennustettavan '
                .'laskun, kiinteähintainen sopimus on turvallisempi valinta.';
        }

        if ($facts->isReset) {
            $cadence = ContractCardCopy::cadenceAdverb($facts->cadence);

            return "Hinta tarkistetaan {$cadence}, joten se on pörssisähköä tasaisempi mutta seuraa markkinaa kiinteää "
                .'hintaa nopeammin. Sopimus sopii, jos haluat pörssisähköä tasaisemman hinnan sitoutumatta kiinteään '
                .'vuosihintaan. Jos haluat tietää vuosihinnan tarkasti etukäteen, valitse kiinteähintainen sopimus.';
        }

        if ($facts->hasConsumptionEffect) {
            return 'Perushinta on kiinteä, mutta lopullista hintaa nostaa tai laskee kulutusvaikutus, jonka suuruutta '
                .'myyjä ei julkaise etukäteen. Sopimus sopii, jos hyväksyt, että lopullinen hinta riippuu siitä, mihin '
                .'aikaan käytät sähköä. Jos haluat tietää hinnan tarkasti etukäteen, valitse sopimus ilman '
                .'kulutusvaikutusta.';
        }

        $termMonths = $this->termMonths();

        if ($termMonths !== null) {
            return "Energian hinta ei muutu {$termMonths} kuukauden sopimusjakson aikana, joten lasku on ennustettava. "
                .'Sopimus sopii, jos haluat tietää hinnan etukäteen etkä halua seurata markkinahintaa. Vastineeksi et '
                .'hyödy siitä, jos markkinahinta laskee sopimuskauden aikana.';
        }

        return 'Energian hinta ei seuraa markkinaa, mutta myyjä voi muuttaa sitä ilmoittamalla siitä etukäteen. Sopimus '
            .'sopii, jos haluat tasaisen laskun ilman määräaikaa. Vastineeksi hinta ei laske automaattisesti, vaikka '
            .'markkinahinta laskisi.';
    }

    /**
     * The "Usein kysyttyä" items, and the only source for the FAQPage JSON-LD.
     *
     * One list drives both the visible block and the schema, exactly as
     * `ConsumptionCalculator::getFaqItemsProperty()` does, so the two can never
     * drift. Every answer is generated from typed fields; an item whose facts
     * are missing is dropped rather than answered with "ei tietoa".
     *
     * @return list<array{id: string, question: string, answer: string}>
     */
    public function getFaqItemsProperty(): array
    {
        $contract = $this->contract;

        if (! $contract) {
            return [];
        }

        $memoKey = 'faqItems:'.$this->consumption;
        if (array_key_exists($memoKey, $this->computedValueCache)) {
            return $this->computedValueCache[$memoKey];
        }

        $facts = $this->pricingFacts();
        $pricing = $this->pricingViewDataFor($this->consumption);

        return $this->computedValueCache[$memoKey] = array_values(array_filter([
            $this->faqCostItem($pricing, $facts),
            $this->faqMechanismItem($contract, $pricing, $facts),
            $facts->isSpot ? $this->faqSpotVariationItem($pricing) : null,
            $this->faqCancellationItem($contract),
            $this->faqMethodItem(),
        ]));
    }

    /**
     * @return array{id: string, question: string, answer: string}|null
     */
    protected function faqCostItem(?ContractPricingViewData $pricing, PricingCategoryFacts $facts): ?array
    {
        if ($this->isPricingExcluded) {
            return null;
        }

        $total = $pricing?->total();

        if ($total === null) {
            return null;
        }

        return [
            'id' => 'faq-hinta',
            'question' => 'Paljonko '.$this->displayName.' maksaa '.$this->formatKwh($this->consumption).' vuosikulutuksella?',
            'answer' => 'Arviolta '.$this->formatEurosPerMonth($total / 12).' eli '.$this->formatEuro($total)
                .' vuodessa. '.($this->pricesExcludeVat()
                    ? 'Luku on sähköenergian hinta ilman arvonlisäveroa, eikä siihen sisälly sähkön siirtoa. '
                    : 'Luku on sähköenergian hinta, joka sisältää arvonlisäveron 25,5 % mutta ei sähkön siirtoa. ')
                .$this->faqCostBasisSentence($pricing, $facts),
        ];
    }

    /**
     * Company prices exclude VAT, the same rule as the hero's "ilman ALV:tä" line.
     */
    protected function pricesExcludeVat(): bool
    {
        return $this->contract?->target_group === 'Company';
    }

    protected function faqCostBasisSentence(?ContractPricingViewData $pricing, PricingCategoryFacts $facts): string
    {
        if ($pricing?->energyRuleComparison() !== null) {
            return ContractCardCopy::energyRulePriceExplanation($pricing);
        }
        if ($facts->isSpot) {
            if ($pricing?->estimateMethod()?->value === 'forward_curve_spot') {
                return 'Arvio perustuu seuraavan 12 kuukauden tukkumarkkinan ennakkohintoihin, toteutuneiden päivä- ja '
                    .'yöhintojen eroon sekä sopimuksen tarkkaan marginaaliin. '
                    .($this->pricesExcludeVat()
                        ? 'Hinnat ovat ilman arvonlisäveroa, ja toteutunut vuosihinta voi poiketa arviosta.'
                        : 'Hinnat sisältävät arvonlisäveron 25,5 %, mutta toteutunut vuosihinta voi poiketa arviosta.');
            }

            return 'Arvio perustuu viimeisen 12 kuukauden toteutuneeseen pörssikeskihintaan ja sopimuksen marginaaliin, '
                .'joten toteutunut vuosihinta voi poiketa arviosta.';
        }

        if ($facts->isReset) {
            $cadence = ContractCardCopy::cadenceAdverb($facts->cadence);

            return 'Nykyisen hintajakson energianhinta on tiedossa, ja tulevat jaksot ovat arvio, koska myyjä tarkistaa '
                ."hinnan {$cadence}.";
        }

        if ($facts->hasConsumptionEffect) {
            return 'Arviossa ei ole mukana kulutusvaikutusta, jonka suuruutta myyjä ei julkaise etukäteen.';
        }

        $termMonths = $pricing?->termMonths();

        if ($termMonths !== null && $termMonths > 0 && $termMonths < 12) {
            return "Vertailuhinta on {$termMonths} kuukauden sopimuskauden kustannus muunnettuna vuositasolle. Se ei kuvaa määräajan jälkeistä hintaa.";
        }

        return 'Energian hinta on kiinteä, joten luku muuttuu vain jos vuosikulutuksesi poikkeaa vertailussa käytetystä.';
    }

    /**
     * The pricing-mechanism explainer. It carries a stable anchor because the
     * hero's pricing-category label links here: the mechanism is the single most
     * important thing a visitor needs explained, and it used to be a dead label.
     *
     * @return array{id: string, question: string, answer: string}|null
     */
    protected function faqMechanismItem(
        ElectricityContract $contract,
        ?ContractPricingViewData $pricing,
        PricingCategoryFacts $facts,
    ): ?array {
        if ($pricing?->energyRuleComparison() !== null) {
            return [
                'id' => 'faq-miten',
                'question' => 'Miten tämän sopimuksen hinta määräytyy?',
                'answer' => ContractCardCopy::energyRulePriceExplanation($pricing),
            ];
        }
        $margin = $this->qualifierCents($pricing?->spotPriceMargin());
        $fee = $pricing?->monthlyFixedFee();
        $feeAmount = $fee !== null && $fee > 0 ? $this->formatEurosPerMonth($fee) : null;
        $package = $pricing?->energyPackage();

        if ($package !== null) {
            return [
                'id' => 'faq-miten',
                'question' => 'Miten kuukausipaketin hinta muodostuu?',
                'answer' => 'Kuukausimaksu '.$this->formatEurosPerMonth((float) $package->number('monthly_fee_eur'))
                    .' sisältää '.$this->formatKwh((int) round((float) $package->number('included_kwh'))).' sähköä kalenterikuukaudessa. '
                    .'Sen ylittävä kulutus maksaa '.$this->formatCents((float) $package->number('excess_rate_cents_per_kwh')).' c/kWh. '
                    .'Käyttämätön osuus ei siirry seuraavaan kuukauteen.',
            ];
        }

        if ($facts->isSpot) {
            $marginPhrase = $margin !== null
                ? "myyjän oman lisän eli marginaalin {$margin} c/kWh"
                : 'myyjän oman lisän eli marginaalin';
            $feePhrase = $feeAmount !== null ? " sekä perusmaksun {$feeAmount}" : '';

            return [
                'id' => 'faq-miten',
                'question' => 'Miten pörssisähkön hinta muodostuu?',
                'answer' => "Maksat sähköstä pörssin tuntihinnan sellaisenaan ja sen päälle {$marginPhrase}{$feePhrase}. "
                    .'Hinta vaihtelee joka tunti: yöllä ja tuulisina päivinä sähkö on usein halpaa, kylminä ja tyyninä '
                    .'talvipäivinä kallista. Siksi vuosihinta on aina arvio, joka perustuu toteutuneeseen keskihintaan.',
            ];
        }

        if ($facts->isReset) {
            $cadence = ContractCardCopy::cadenceAdverb($facts->cadence);
            $until = $facts->nextReset?->subDay();
            $periodPhrase = $until !== null
                ? ' Nykyinen hintajakso päättyy '.$until->format('j.n.Y').'.'
                : '';

            return [
                'id' => 'faq-miten',
                'question' => 'Miten tämän sopimuksen hinta määräytyy?',
                'answer' => "Myyjä tarkistaa energianhinnan {$cadence} tukkumarkkinan hintatason perusteella, ja hinta "
                    ."pysyy samana yhden jakson ajan.{$periodPhrase} Hinta on siis pörssisähköä tasaisempi mutta seuraa "
                    .'markkinaa kiinteää hintaa nopeammin. Tulevien jaksojen hintoja ei tiedetä etukäteen, joten koko '
                    .'vuoden hinta on arvio.',
            ];
        }

        if ($facts->hasConsumptionEffect) {
            $base = $this->qualifierCents(
                $pricing?->generalKwhPrice() ?? $pricing?->daytimeKwhPrice() ?? $pricing?->seasonalWinterDayKwhPrice()
            );
            $basePhrase = $base !== null ? " {$base} c/kWh" : '';

            return [
                'id' => 'faq-miten',
                'question' => 'Mikä kulutusvaikutus on?',
                'answer' => "Sopimuksessa on kiinteä perushinta{$basePhrase}, jonka päälle lisätään tai josta vähennetään "
                    .'kulutusvaikutus. Kulutusvaikutus riippuu siitä, mihin aikaan käytät sähköä verrattuna muihin '
                    .'asiakkaisiin. Myyjä ei julkaise vaikutuksen suuruutta etukäteen, joten vertailuhinta lasketaan '
                    .'ilman sitä.',
            ];
        }

        $price = $this->qualifierCents($pricing?->generalKwhPrice());
        $pricePhrase = $price !== null ? " {$price} c/kWh" : '';
        $termMonths = $this->termMonths();

        $feeSentence = $feeAmount !== null ? " Lisäksi maksat perusmaksun {$feeAmount}." : '';

        $tail = $termMonths !== null
            ? "Hinta on voimassa koko {$termMonths} kuukauden sopimuskauden ajan."
            : 'Sopimus on voimassa toistaiseksi, joten myyjä voi muuttaa hintaa ilmoittamalla siitä etukäteen.';

        return [
            'id' => 'faq-miten',
            'question' => 'Miten kiinteä hinta toimii?',
            'answer' => "Energian hinta on sovittu etukäteen{$pricePhrase} eikä se seuraa pörssin tai tukkumarkkinan "
                ."liikkeitä.{$feeSentence} {$tail}",
        ];
    }

    /**
     * How much a spot price actually moves. The realized monthly averages are
     * the honest answer; without them the item is dropped rather than guessed.
     *
     * @return array{id: string, question: string, answer: string}|null
     */
    protected function faqSpotVariationItem(?ContractPricingViewData $pricing): ?array
    {
        $range = $this->spotMonthlyPriceRange();

        if ($range === null) {
            return null;
        }

        $margin = $this->qualifierCents($pricing?->spotPriceMargin());
        $marginSentence = $margin !== null
            ? " Näiden päälle tulee sopimuksen marginaali {$margin} c/kWh."
            : '';

        return [
            'id' => 'faq-vaihtelu',
            'question' => 'Kuinka paljon pörssisähkön hinta vaihtelee?',
            'answer' => 'Viimeisen 12 kuukauden aikana pörssisähkön kuukausikeskihinta on vaihdellut välillä '
                .$this->formatCents($range['min']).' ja '.$this->formatCents($range['max']).' c/kWh.'.$marginSentence
                .' Yksittäisten tuntien vaihtelu on paljon suurempaa. Jos voit siirtää kulutusta halvoille tunneille, '
                .'oma keskihintasi voi jäädä markkinan keskiarvoa matalammaksi.',
        ];
    }

    /**
     * Realized monthly spot averages for the last twelve months, incl. VAT.
     *
     * @return array{min: float, max: float}|null
     */
    protected function spotMonthlyPriceRange(): ?array
    {
        if (array_key_exists('spotMonthlyPriceRange', $this->computedValueCache)) {
            return $this->computedValueCache['spotMonthlyPriceRange'];
        }

        $averages = SpotPriceAverage::query()
            ->forRegion('FI')
            ->ofType(SpotPriceAverage::PERIOD_MONTHLY)
            ->whereNotNull('avg_price_with_tax')
            ->orderByDesc('period_start')
            ->limit(12)
            ->pluck('avg_price_with_tax')
            ->map(fn ($value) => (float) $value)
            ->all();

        // Fewer than three months is not a variation range, it is two data points.
        if (count($averages) < 3) {
            return $this->computedValueCache['spotMonthlyPriceRange'] = null;
        }

        return $this->computedValueCache['spotMonthlyPriceRange'] = [
            'min' => min($averages),
            'max' => max($averages),
        ];
    }

    /**
     * @return array{id: string, question: string, answer: string}|null
     */
    protected function faqCancellationItem(ElectricityContract $contract): ?array
    {
        $terms = $this->cancellationTerm($contract);

        if ($terms === null) {
            return null;
        }

        if ($contract->contract_type === 'OpenEnded') {
            return [
                'id' => 'faq-irtisanominen',
                'question' => 'Voiko sopimuksen irtisanoa milloin vain?',
                'answer' => 'Kyllä. Sopimus on voimassa toistaiseksi, ja kuluttajan irtisanomisaika on kaksi viikkoa. '
                    .'Käytännössä uusi sähköyhtiö hoitaa irtisanomisen puolestasi, kun teet uuden sopimuksen. Tarkista '
                    .'silti ehdot myyjän sivuilta ennen tilausta.',
            ];
        }

        $termMonths = $this->termMonths();
        $termPhrase = $termMonths !== null ? " {$termMonths} kuukauden" : ' sovitun';

        $afterTerm = $termMonths !== null && $termMonths > 0 && $termMonths < 12
            ? ' Vuositasolle muunnettu vertailuhinta koskee vain tätä sopimuskautta.'
            : '';

        return [
            'id' => 'faq-irtisanominen',
            'question' => 'Voiko määräaikaisen sopimuksen irtisanoa kesken kauden?',
            'answer' => "Määräaikainen sopimus sitoo molempia osapuolia{$termPhrase} sopimuskauden ajan, eikä sitä yleensä "
                ."voi irtisanoa kesken kauden.{$afterTerm} Tarkista ehdot myyjän sivuilta ennen tilausta.",
        ];
    }

    /**
     * @return array{id: string, question: string, answer: string}
     */
    protected function faqMethodItem(): array
    {
        return [
            'id' => 'faq-menetelma',
            'question' => 'Mistä Voltikan hinta-arvio tulee?',
            'answer' => 'Laskemme kaikille sopimuksille vertailukelpoisen 12 kuukauden hinnan samalla menetelmällä: '
                .'tiedossa olevat hinnat käytetään sellaisenaan ja tuntemattomat hintajaksot merkitään arvioksi. '
                .'Luvussa on mukana energian hinta ja perusmaksu valitulla vuosikulutuksella, mutta ei sähkön siirtoa. '
                .'Sama menetelmä koskee kaikkia myyjiä.',
        ];
    }

    /**
     * The structured "Sopimusehdot lyhyesti" grid.
     *
     * Only rows whose data exists are returned; a terms grid full of "ei tietoa"
     * teaches the visitor nothing and reads as missing data. Everything here
     * used to be scattered across the old "Laskutus ja ehdot" box, which printed
     * "Alueellinen" for a NULL availability flag because it tested truthiness.
     *
     * @return list<array{label: string, value: string}>
     */
    public function getContractTermsProperty(): array
    {
        $contract = $this->contract;

        if (! $contract) {
            return [];
        }

        $rows = [];

        $duration = ContractCardCopy::durationLabel(
            $contract->contract_type,
            $contract->fixed_time_range,
        );

        if ($duration !== null) {
            $rows[] = ['label' => 'Sopimuskausi', 'value' => $duration];
        }

        $cancellation = $this->cancellationTerm($contract);

        if ($cancellation !== null) {
            $rows[] = $cancellation;
        }

        $termMonths = $this->pricingViewDataFor($this->consumption)?->contractTerm()?->integer('months');
        if ($termMonths !== null && $termMonths > 0 && $termMonths < 12) {
            $rows[] = ['label' => 'Vertailuhinnan peruste', 'value' => $termMonths.' kk sopimuskausi muunnettuna vuositasolle'];
        }

        if ($this->billingFrequencyLabels) {
            $rows[] = ['label' => 'Laskutusväli', 'value' => implode(', ', $this->billingFrequencyLabels)];
        }

        $limits = $this->consumptionLimitTerm($contract);

        if ($limits !== null) {
            $rows[] = ['label' => 'Vuosikulutusrajat', 'value' => $limits];
        }

        if ($contract->availability_is_national !== null) {
            $rows[] = [
                'label' => 'Saatavuus',
                'value' => $contract->availability_is_national ? 'Koko Suomi' : 'Alueellinen',
            ];
        }

        if ($contract->available_for_existing_users !== null) {
            $rows[] = [
                'label' => 'Nykyisille asiakkaille',
                'value' => $contract->available_for_existing_users ? 'Kyllä' : 'Ei',
            ];
        }

        return $rows;
    }

    /**
     * The cancellation row, derived from `contract_type` only.
     *
     * The two-week consumer notice period on an open-ended electricity contract
     * is a market-wide fact the site already states in its editorial pages; it
     * is not a per-contract field, so it is stated only for the contract type
     * that has it and the grid tells the visitor to check the seller's terms.
     *
     * @return array{label: string, value: string}|null
     */
    protected function cancellationTerm(ElectricityContract $contract): ?array
    {
        if ($contract->contract_type === 'OpenEnded') {
            return ['label' => 'Irtisanomisaika', 'value' => '14 vrk'];
        }

        if (in_array($contract->contract_type, ['FixedTerm', 'Fixed'], true)) {
            return ['label' => 'Irtisanominen', 'value' => 'Sitoo sopimuskauden loppuun'];
        }

        return null;
    }

    /**
     * The consumption-limit row.
     *
     * A cap far above any household is noise, so the same relevance threshold the
     * card footer uses applies here: a maximum is stated only when it could bind a
     * household, or when the selected consumption actually exceeds it. Every real
     * minimum is stated, because a minimum can exclude a small apartment.
     */
    protected function consumptionLimitTerm(ElectricityContract $contract): ?string
    {
        $min = $contract->consumption_limitation_min_x_kwh_per_y;
        $max = $contract->consumption_limitation_max_x_kwh_per_y;
        $format = fn (float $value): string => number_format($value, 0, ',', ' ');

        if ($max > self::CAP_RELEVANCE_THRESHOLD_KWH && $this->consumption <= $max) {
            $max = null;
        }

        return match (true) {
            $min > 0 && $max > 0 => $format((float) $min).'–'.$format((float) $max).' kWh/v',
            $max > 0 => 'Enintään '.$format((float) $max).' kWh/v',
            $min > 0 => 'Vähintään '.$format((float) $min).' kWh/v',
            default => null,
        };
    }

    // ===== "Vertaa nykyiseen sähkölaskuusi" (per-user, never cached) =====

    /**
     * Whether the bill module renders at all.
     *
     * Only for a contract a visitor can actually buy: an inactive historical
     * page would answer "what would this have cost you" about a product that is
     * no longer on sale, and an excluded contract has no trustworthy price.
     */
    public function getShowBillComparisonProperty(): bool
    {
        return $this->contract !== null
            && $this->isActive
            && ! $this->isPricingExcluded;
    }

    protected function billInputsEnabled(): bool
    {
        return $this->showBillComparison;
    }

    /**
     * Drop the derived result and re-evaluate whether a usable bill is present.
     * Mirrors `ContractsList::recomputeBill()`, including the one-shot analytics
     * event on the inactive → active transition.
     */
    protected function recomputeBill(): void
    {
        app(PublicPriceCalculationPolicy::class)->allowUserAction();
        $wasActive = $this->billActive;

        $this->billActive = $this->isBillInputValid();
        $this->billResultCache = null;

        if (! $wasActive && $this->billActive) {
            $this->dispatch('track',
                eventName: 'Bill Comparison Completed',
                props: [
                    'source' => 'contract_detail',
                    'contract_id' => $this->contractId,
                    'period_preset' => $this->billPeriodPreset,
                    'includes_vat' => $this->billIncludesVat,
                ]
            );
        }
    }

    public function clearBill(): void
    {
        app(PublicPriceCalculationPolicy::class)->allowUserAction();
        $this->billActive = false;
        $this->billKwh = null;
        $this->billTotalEur = null;
        $this->billResultCache = null;
    }

    /**
     * The module's answer, or null while the inputs are incomplete.
     *
     * Deliberately derived per request and kept in a `protected` cache: it is a
     * per-user calculation that must never enter the page's prepared view-data
     * cache (see `buildContractDetailViewData()`), and syncing it into the
     * Livewire snapshot would buy nothing because it is rebuilt from the inputs
     * on every request anyway.
     *
     * @return array<string, mixed>|null
     */
    public function getBillComparisonProperty(): ?array
    {
        if ($this->billResultCache !== null) {
            return $this->billResultCache;
        }

        return $this->billResultCache = $this->buildBillComparison();
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function buildBillComparison(): ?array
    {
        $contract = $this->contract;

        if ($contract === null || ! $this->isBillInputValid()) {
            return null;
        }

        $request = $this->buildBillRequest();

        // One-contract set through the same entry point the listing uses, so the
        // detail answer and the listing card can never disagree about the period.
        $data = app(BillComparisonService::class)
            ->periodRowsForContracts([$contract], $request);

        $result = [
            'period_label' => $this->billPeriodLabel(),
            'kwh' => $this->billKwhValue(),
            'user_total' => (float) $data['user_period_cost'],
            'annual_kwh' => (int) $data['annual_kwh'],
            'contract_name' => $this->displayName,
        ];

        $row = $data['rows'][$contract->id] ?? null;

        if ($row === null) {
            $reason = $data['unavailable'][$contract->id] ?? 'no_pricing';

            return $result + [
                'available' => false,
                'reason' => $reason,
                'message' => $this->billUnavailableMessage($reason, $contract, (int) $data['annual_kwh']),
            ];
        }

        $contractCost = round($row->periodCostEur, 2);
        // Period basis only. The bill total is the anchor and the annualization
        // of one bill's implied unit rate is biased for spot/seasonal/time
        // contracts, so no annual figure is derived here (same rule as the
        // in-listing mode).
        $delta = round($result['user_total'] - $contractCost, 2);

        return $result + [
            'available' => true,
            'contract_cost' => $contractCost,
            'delta' => $delta,
            'verdict' => match (true) {
                $delta >= 0.5 => 'saves',
                $delta <= -0.5 => 'costs_more',
                default => 'about_the_same',
            },
            'delta_label' => match (true) {
                $delta >= 0.5 => 'Olisit säästänyt n. '.$this->formatEuro(abs($delta)),
                $delta <= -0.5 => 'Olisit maksanut n. '.$this->formatEuro(abs($delta)).' enemmän',
                default => 'Kustannus olisi ollut suunnilleen sama',
            },
            'implied_cents' => round($row->impliedCentsPerKwh, 2),
            'is_spot' => $row->isSpot,
            'basis' => $this->billBasisSentence($row->isSpot, $data['spot_avg_cents_per_kwh']),
        ];
    }

    /**
     * "1.6.–30.6.2026" for the entered period.
     */
    protected function billPeriodLabel(): string
    {
        $start = $this->billParseDate($this->billStartDate);
        $end = $this->billParseDate($this->billEndDate);

        if ($start === null || $end === null) {
            return '';
        }

        return $start->format('j.n.').'–'.$end->format('j.n.Y');
    }

    /**
     * Why the period cost cannot be calculated. Every branch states a fact; the
     * module never renders an empty result.
     */
    protected function billUnavailableMessage(string $reason, ElectricityContract $contract, int $annualKwh): string
    {
        if ($reason === 'no_spot_history') {
            return 'Tälle jaksolle ei ole vielä pörssihintatietoja, joten vertailua ei voi laskea tälle sopimukselle.';
        }

        if ($reason === 'consumption_cap') {
            $min = $contract->consumption_limitation_min_x_kwh_per_y;
            $max = $contract->consumption_limitation_max_x_kwh_per_y;

            $range = match (true) {
                $min > 0 && $max > 0 => 'vuosikulutuksen ollessa '.$this->formatKwh((int) $min).' ja '.$this->formatKwh((int) $max).' välillä',
                $max > 0 => 'vuosikulutuksen ollessa enintään '.$this->formatKwh((int) $max),
                $min > 0 => 'vuosikulutuksen ollessa vähintään '.$this->formatKwh((int) $min),
                default => null,
            };

            $basis = 'Laskusi vastaa noin '.$this->formatKwh($annualKwh).' vuosikulutusta.';

            return $range === null
                ? $basis.' Myyjä ei myy tätä sopimusta sillä kulutuksella, joten jakson hintaa ei voi laskea.'
                : $basis.' Myyjä myy tätä sopimusta vain '.$range.', joten jakson hintaa ei voi laskea.';
        }

        if ($reason === 'not_comparable') {
            return 'Tämän sopimuksen hintaa ei voi laskea luotettavasti, joten laskujaksosi vertailua ei näytetä.';
        }

        return 'Tämän sopimuksen hinnoittelutiedoista ei voi laskea jakson hintaa.';
    }

    protected function billBasisSentence(bool $isSpot, ?float $spotAvgCents): string
    {
        if ($isSpot) {
            $sentence = 'Laskettu jakson toteutuneilla tuntihinnoilla, ilman siirtomaksuja.';

            if ($spotAvgCents !== null) {
                $sentence .= ' Jakson toteutunut pörssin keskihinta oli '
                    .number_format($spotAvgCents, 2, ',', ' ').' c/kWh.';
            }

            return $sentence.' Hinnat sisältävät alv 25,5 %.';
        }

        return 'Laskettu tämän sopimuksen voimassa olevilla hinnoilla samalle jaksolle ja kulutukselle, '
            .'ilman siirtomaksuja. Hinnat sisältävät alv 25,5 %.';
    }

    /**
     * The bill module's view data, passed to the view **beside** the prepared
     * payload so it can never be written into the shared page cache.
     *
     * @return array<string, mixed>
     */
    protected function billModuleViewData(): array
    {
        return [
            'showBillComparison' => $this->showBillComparison,
            'billComparison' => $this->showBillComparison ? $this->billComparison : null,
        ];
    }

    /**
     * The pricing-mechanism facts for the viewed contract, resolved once.
     */
    protected function pricingFacts(): PricingCategoryFacts
    {
        return $this->computedValueCache['pricingFacts'] ??= app(PricingCategoryResolver::class)
            ->resolve($this->contract);
    }

    /**
     * Current values for receipt-adjacent SEO surfaces.
     *
     * Canonical mode reads only `calculated_cost`. A missing value stays missing, including
     * when a relational observation exists. Feature-off mode keeps the old latest-component
     * behavior until the legacy path is retired.
     *
     * @return array{general: ?float, day: ?float, night: ?float, winter: ?float, other: ?float, margin: ?float, fee: ?float, package_included_kwh: ?float, package_excess_rate: ?float}
     */
    protected function currentDisplayValues(): array
    {
        $memoKey = 'currentDisplayValues:'.(app(PricingMode::class)->enabled() ? 'canonical' : 'legacy');
        if (array_key_exists($memoKey, $this->computedValueCache)) {
            return $this->computedValueCache[$memoKey];
        }

        if (app(PricingMode::class)->enabled()) {
            if ($this->isPricingExcluded) {
                return $this->computedValueCache[$memoKey] = [
                    'general' => null,
                    'day' => null,
                    'night' => null,
                    'winter' => null,
                    'other' => null,
                    'margin' => null,
                    'fee' => null,
                    'package_included_kwh' => null,
                    'package_excess_rate' => null,
                ];
            }

            $pricing = $this->pricingViewDataFor($this->consumption);
            $package = $pricing?->energyPackage();

            return $this->computedValueCache[$memoKey] = [
                // A package's excess-use rate is not the ordinary price of every kWh.
                'general' => $package === null ? $pricing?->generalKwhPrice() : null,
                'day' => $pricing?->daytimeKwhPrice(),
                'night' => $pricing?->nighttimeKwhPrice(),
                'winter' => $pricing?->seasonalWinterDayKwhPrice(),
                'other' => $pricing?->seasonalOtherKwhPrice(),
                'margin' => $pricing?->spotPriceMargin(),
                'fee' => $pricing?->monthlyFixedFee(),
                'package_included_kwh' => $package?->number('included_kwh'),
                'package_excess_rate' => $package?->number('excess_rate_cents_per_kwh'),
            ];
        }

        $latest = $this->latestPrices;
        $price = static fn (string $type): ?float => is_numeric($latest[$type]['price'] ?? null)
            ? (float) $latest[$type]['price']
            : null;
        $general = $price('General');

        return $this->computedValueCache[$memoKey] = [
            'general' => $this->contract?->pricing_model === 'Spot' ? null : $general,
            'day' => $price('DayTime'),
            'night' => $price('NightTime'),
            'winter' => $price('SeasonalWinterDay') ?? $price('SeasonalWinter'),
            'other' => $price('SeasonalOther'),
            'margin' => $this->contract?->pricing_model === 'Spot' ? $general : null,
            'fee' => $price('Monthly'),
            'package_included_kwh' => null,
            'package_excess_rate' => null,
        ];
    }

    /**
     * Get the latest price components for the contract.
     *
     * This property is relational observed evidence. Current canonical surfaces must use
     * `currentDisplayValues()` instead. The history chart and version timeline continue to
     * use the relation deliberately.
     *
     * @return array<string, array{price: float, unit: string}>
     */
    public function getLatestPricesProperty(): array
    {
        if ($this->latestPricesCache !== null) {
            return $this->latestPricesCache;
        }

        $contract = $this->contract;

        if (! $contract) {
            return [];
        }

        $prices = [];

        foreach ($contract->priceComponents->sortByDesc('price_date')->groupBy('price_component_type') as $type => $components) {
            $latest = $components->sortByDesc('price_date')->first(fn ($item) => $item->price > 0) ?? $components->sortByDesc('price_date')->first();
            $prices[$type] = [
                'price' => $latest->price,
                'unit' => $latest->payment_unit,
            ];
        }

        return $this->latestPricesCache = $prices;
    }

    /**
     * Get the price history for the contract.
     *
     * @return array<string, array<array{date: string, price: float}>>
     */
    public function getPriceHistoryProperty(): array
    {
        return $this->historyPresentation()['priceHistory'] ?? [];
    }

    /**
     * Get the contract version history using the replacement chain.
     *
     * @return array<int, array{
     *     id: string,
     *     name: string,
     *     company: string|null,
     *     is_current: bool,
     *     is_active: bool,
     *     latest_price_date: ?Carbon,
     *     last_seen_on_sale_date: ?Carbon,
     *     prices: array<int, array{type: string, label: string, price: float, unit: string}>,
     *     promotion: ?string
     * }>
     */
    public function getContractHistoryProperty(): array
    {
        return $this->historyPresentation()['contractHistory'] ?? [];
    }

    /**
     * Display labels per price component type for the rendered contract.
     *
     * @return array<string, string>
     */
    public function getPriceTypeLabelsProperty(): array
    {
        return $this->historyPresentation()['priceTypeLabels'] ?? [];
    }

    /**
     * Resolve the relational history presenter once per component request.
     *
     * @return array<string, mixed>
     */
    protected function historyPresentation(): array
    {
        if ($this->historyPresentationCache !== null) {
            return $this->historyPresentationCache;
        }

        $contract = $this->contract;

        if (! $contract) {
            return [];
        }

        return $this->historyPresentationCache = app(ContractHistoryPresenter::class)->present($contract);
    }

    /**
     * "Näin hinta on kehittynyt": the chart payload, the seller-behaviour fact
     * tags and the copy that scopes both.
     *
     * Deliberately consumption-independent. The module describes the contract's
     * own observed c/kWh prices and the market it sits in, so nothing in it
     * reacts to the consumption selector and nothing in it needs a scope
     * sentence about consumption. That is also what makes it safe inside the
     * prepared view-data cache.
     *
     * @return array<string, mixed>
     */
    public function getPriceDevelopmentProperty(): array
    {
        if (isset($this->computedValueCache['priceDevelopment'])) {
            return $this->computedValueCache['priceDevelopment'];
        }

        $contract = $this->contract;

        if (! $contract) {
            return [];
        }

        return $this->computedValueCache['priceDevelopment'] = app(PriceDevelopmentPresenter::class)
            ->present($contract, $this->priceHistory, $this->calculatedCost);
    }

    /**
     * Get the CO2 emissions calculation for the contract.
     */
    public function getCo2EmissionsProperty(): array
    {
        $contract = $this->contract;

        if (! $contract) {
            return [];
        }

        $calculator = app(CO2EmissionsCalculator::class);
        $result = $calculator->calculate($contract->electricitySource, $this->consumption);

        return $result->toArray();
    }

    /**
     * Get the emission factor sources for display.
     */
    public function getEmissionFactorSourcesProperty(): array
    {
        return CO2EmissionsCalculator::EMISSION_FACTOR_SOURCES;
    }

    /**
     * @return array<int, array{price_component_type: string, price: float|int|null}>
     */
    protected function getNormalizedPriceComponents(ElectricityContract $contract): array
    {
        return $contract->getLatestPriceComponentsForCalculation();
    }

    /**
     * Return forward replacement IDs in chain order using one recursive query.
     *
     * @return Collection<int, object{id: string, depth: int}>
     */
    protected function getForwardReplacementChainIds(string $contractId): Collection
    {
        return collect(DB::select(<<<'SQL'
            WITH RECURSIVE replacement_chain(id, replaced_by_contract_id, depth) AS (
                SELECT replacement.id, replacement.replaced_by_contract_id, 1
                FROM electricity_contracts current_contract
                INNER JOIN electricity_contracts replacement ON replacement.id = current_contract.replaced_by_contract_id
                WHERE current_contract.id = ?

                UNION ALL

                SELECT replacement.id, replacement.replaced_by_contract_id, replacement_chain.depth + 1
                FROM replacement_chain
                INNER JOIN electricity_contracts replacement ON replacement.id = replacement_chain.replaced_by_contract_id
                WHERE replacement_chain.depth < 25
            )
            SELECT id, depth FROM replacement_chain
        SQL, [$contractId]));
    }

    /**
     * Get the canonical URL for this page.
     */
    public function getCanonicalUrlProperty(): string
    {
        return $this->seoPresentation()['canonicalUrl'];
    }

    /**
     * Generate WebPage JSON-LD schema for SEO.
     */
    public function getWebPageSchemaProperty(): array
    {
        return $this->seoPresentation()['webPageSchema'];
    }

    /**
     * Generate Product JSON-LD schema for SEO.
     */
    public function getProductSchemaProperty(): array
    {
        return $this->seoPresentation()['productSchema'];
    }

    /**
     * Generate BreadcrumbList JSON-LD schema for SEO.
     */
    public function getBreadcrumbSchemaProperty(): array
    {
        return $this->seoPresentation()['breadcrumbSchema'];
    }

    /**
     * Generate FAQPage JSON-LD schema from the visible FAQ items.
     */
    public function getFaqSchemaProperty(): array
    {
        return $this->seoPresentation()['faqSchema'];
    }

    /**
     * Resolve SEO metadata and schemas once from already-derived page facts.
     *
     * @return array<string, mixed>
     */
    protected function seoPresentation(): array
    {
        if ($this->seoPresentationCache !== null) {
            return $this->seoPresentationCache;
        }

        $cheaperContractSummary = $this->cheaperContracts->first();

        return $this->seoPresentationCache = app(ContractDetailSeoPresenter::class)->present(
            new ContractDetailPresentationInput(
                contract: $this->contract,
                isActive: $this->isActive,
                displayName: $this->displayName,
                priceRank: $this->priceRank,
                totalContracts: $this->totalContracts,
                consumption: $this->consumption,
                currentDisplayValues: $this->currentDisplayValues(),
                calculatedCost: $this->calculatedCost,
                relationalPriceHistory: $this->priceHistory,
                cheaperContractSummary: is_array($cheaperContractSummary) ? $cheaperContractSummary : null,
                isPricingExcluded: $this->isPricingExcluded,
                co2Facts: $this->co2Emissions,
                canonicalUrl: route('contract.detail', ['contractId' => $this->contractId]),
                applicationUrl: config('app.url'),
                faqItems: $this->faqItems,
            )
        );
    }

    /**
     * @return array{view: array<string, mixed>, layout: array<string, mixed>}
     */
    protected function contractDetailViewData(): array
    {
        if (! $this->isDefaultContractDetailCacheable()) {
            return $this->buildContractDetailViewData();
        }

        return Cache::remember(
            $this->contractDetailViewDataCacheKey(),
            Carbon::tomorrow(),
            fn () => $this->buildContractDetailViewData(),
        );
    }

    /**
     * @return array{view: array<string, mixed>, layout: array<string, mixed>}
     */
    protected function buildContractDetailViewData(): array
    {
        $contract = $this->contract;
        $isActive = $this->isActive;
        $historyPresentation = $this->historyPresentation();

        return [
            'view' => [
                'contract' => $contract,
                'displayName' => $this->displayName,
                'descriptionHtml' => $this->descriptionHtml,
                'descriptionText' => $this->descriptionText,
                'schemas' => array_values(array_filter([
                    $this->webPageSchema,
                    $this->productSchema,
                    $this->breadcrumbSchema,
                    $this->faqSchema,
                ])),
                'card' => $this->card,
                'calculatedCost' => $this->calculatedCost,
                'pricingIntegrity' => $this->pricingIntegrity,
                'pricingComparability' => $this->pricingComparability,
                'isPricingExcluded' => $this->isPricingExcluded,
                'priceAvailabilityNotice' => $this->priceAvailabilityNotice,
                'priceHistory' => $historyPresentation['priceHistory'],
                'contractHistory' => $historyPresentation['contractHistory'],
                'priceDevelopment' => $this->priceDevelopment,
                'priceTypeLabels' => $historyPresentation['priceTypeLabels'],
                'priceTypeOrder' => $historyPresentation['priceTypeOrder'],
                'isActive' => $isActive,
                'presets' => $this->presets,
                'presetNotice' => $this->presetNotice,
                'rankBasisNotice' => $this->rankBasisNotice,
                'comparisonConsumption' => $this->rankConsumption(),
                'consumptionCostTable' => $this->consumptionCostTable,
                'spotCounterfactual' => $this->spotCounterfactual,
                'sameTypeAlternative' => $this->sameTypeAlternative,
                'verdict' => $this->verdict,
                'heroVerdict' => $this->heroVerdict,
                'receiptNotes' => $this->receiptNotes,
                'hasPricingMechanismFaq' => $this->hasPricingMechanismFaq,
                'faqItems' => $this->faqItems,
                'contractTerms' => $this->contractTerms,
                'co2Emissions' => $this->co2Emissions,
                'emissionFactorSources' => $this->emissionFactorSources,
                'cheaperContracts' => $this->cheaperContracts,
                'nextCheapestContract' => $this->nextCheapestContract,
                'priceQualifier' => $this->priceQualifier,
                'liveRank' => $this->liveRank,
                'liveTotalContracts' => $this->liveTotalContracts,
                'contractOrderClickContext' => $this->contractOrderClickContext,
                'companyInternalUrl' => ContractInternalLinks::companyUrl($contract?->company),
                'heroBadgeLinks' => $contract ? ContractInternalLinks::heroBadgeLinks($contract) : [],
            ],
            'layout' => [
                'title' => $this->pageTitle,
                'ogTitle' => $this->ogTitle,
                'metaDescription' => $this->metaDescription,
                'canonical' => $this->canonicalUrl,
                'robots' => $isActive ? null : 'noindex, follow',
            ],
        ];
    }

    protected function isDefaultContractDetailCacheable(): bool
    {
        $contract = $this->contract;

        return ! app()->runningUnitTests()
            && request()->isMethod('GET')
            && request()->query() === []
            // A Livewire update is a POST, so bill state cannot reach this cache
            // anyway; the guard is kept explicit because the bill module is
            // per-user compute and must never be shared between visitors.
            && ! $this->billActive
            && $contract !== null
            && $this->consumption === $this->clampConsumption(5000, $contract);
    }

    protected function contractDetailViewDataCacheKey(): string
    {
        // v21: include the unavailable annual-price notice in prepared view data.
        // v22: the cached ContractCardView gained `bucket` (redesign). An older payload
        // unserializes with that typed property uninitialized and breaks the template.
        // v23: a GET prices a non-preset consumption (2026-12-02). A contract whose minimum
        // clamps the default 5 000 kWh to a non-preset value cached the unavailable notice.
        return 'contract-detail:view-data:v23:'.md5(json_encode([
            'contract_id' => $this->contractId,
            'consumption' => $this->consumption,
            'version' => $this->contractPageCacheVersionHash(),
        ]));
    }

    public function render()
    {
        $this->enableBackButtonCache();

        $contract = $this->contract;

        if (! $contract) {
            abort(404);
        }

        $data = $this->contractDetailViewData();

        // The bill module is merged in here, outside `contractDetailViewData()`,
        // so per-user bill state can never be written into the shared prepared
        // payload cache.
        return view('livewire.contract-detail', array_merge($data['view'], $this->billModuleViewData()))
            // heroTone stays outside the prepared-data cache: the season (and so the tone of
            // the painted hero band) can change while a cached payload is still valid.
            ->layout('layouts.app', $data['layout'] + ['heroTone' => Season::heroTone('contract-band'), 'ogArt' => 'contract-band'])
            ->response(function ($response) {
                app(SetPublicCacheHeaders::class)->applyCacheHeaders($response);
            });
    }
}
