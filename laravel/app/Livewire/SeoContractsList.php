<?php

namespace App\Livewire;

use App\Http\Middleware\SetPublicCacheHeaders;
use App\Models\ElectricityContract;
use App\Models\Municipality;
use App\Services\Caching\ContractPageCacheVersion;
use App\Services\CanonicalPricing\CanonicalContractPricingService;
use App\Services\CanonicalPricing\CanonicalOfferFacts;
use App\Services\ContractCard\Enums\PricingCategory;
use App\Services\ContractCard\PricingCategoryResolver;
use App\Services\ContractListing\ContractListingPipeline;
use App\Services\ContractMarketInsights\ContractMarketInsightService;
use App\Services\ContractPricing\CanonicalContractMetric;
use App\Services\ContractPricing\ContractPricingViewData;
use App\Services\DTO\EnergyUsage;
use App\Services\LocalContractsService;
use App\Support\DefaultSupplyAreas;
use App\Support\Season;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class SeoContractsList extends ContractsList
{
    /**
     * Housing type filter (omakotitalo, kerrostalo, rivitalo).
     */
    public ?string $housingType = null;

    /**
     * Energy source filter (tuulisahko, aurinkosahko, vihrea-sahko).
     */
    public ?string $energySource = null;

    /**
     * City filter slug.
     */
    public ?string $city = null;

    /**
     * Pricing type filter (Spot, FixedPrice).
     */
    public ?string $pricingType = null;

    /**
     * Offer type filter (promotion).
     */
    public ?string $offerType = null;

    /**
     * Target group filter (Company for business pages).
     */
    public ?string $targetGroup = null;

    /**
     * In-listing "Maksatko liikaa" bill comparison is enabled on all
     * household-oriented SEO listing pages (and CheapestContracts, which
     * inherits this). It is disabled for business pages in mount() because a
     * household energy bill does not compare meaningfully against business
     * contracts.
     */
    public bool $showBillComparison = true;

    /**
     * Contract duration filter (FixedTerm, OpenEnded).
     */
    public ?string $contractDuration = null;

    /**
     * Exact fixed-term range for the 6, 12, and 24 month SEO pages.
     */
    public ?string $fixedTimeRange = null;

    /**
     * Consumption level filter (2000, 5000, 10000, 20000).
     */
    public ?string $consumptionLevel = null;

    /**
     * Housing type to consumption mapping.
     */
    protected array $housingTypeConsumption = [
        'omakotitalo' => 18000,
        'kerrostalo' => 5000,
        'rivitalo' => 10000,
    ];

    /**
     * Housing type display names in Finnish.
     */
    protected array $housingTypeNames = [
        'omakotitalo' => 'Omakotitalo',
        'kerrostalo' => 'Kerrostalo',
        'rivitalo' => 'Rivitalo',
    ];

    /**
     * Energy source display names in Finnish.
     */
    protected array $energySourceNames = [
        'tuulisahko' => 'Tuulisähkö',
        'aurinkosahko' => 'Aurinkosähkö',
        'vihrea-sahko' => 'Vihreä sähkö',
        'fossiiliton' => 'Fossiiliton sähkö',
        'uusiutuva-sahko' => 'Uusiutuva sähkö',
        'ydinvoima' => 'Ydinvoimasähkö',
    ];

    /**
     * Contract duration display names in Finnish.
     */
    protected array $contractDurationNames = [
        'FixedTerm' => 'Määräaikainen',
        'OpenEnded' => 'Toistaiseksi voimassa oleva',
    ];

    /**
     * Pricing type display names in Finnish.
     */
    protected array $pricingTypeNames = [
        'Spot' => 'Pörssisähkö',
        'FixedPrice' => 'Kiinteä hinta',
        'Quarterly' => 'Kvartaalisähkö',
        'TimeOfUse' => 'Aikasähkö',
        'Seasonal' => 'Kausisähkö',
        'Hybrid' => 'Joustosähkö',
        'GeneralElectricity' => 'Yleissähkö',
        'ConsumptionEffect' => 'Kulutusvaikutukselliset',
    ];

    /**
     * Cheapest annual total cost from the current contract listing.
     */
    protected ?float $cheapestTotalCost = null;

    /**
     * Pricing-category facts from the complete annual-mode result set.
     *
     * @var array<string, mixed>|null
     */
    protected ?array $fixedTermMechanismSummary = null;

    /**
     * Cached municipality instance for city pages.
     *
     * Keep a separate loaded flag/slug so missing municipalities are also
     * memoized. Otherwise unknown slugs repeatedly query municipalities every
     * time SEO title/meta/heading/city widgets ask for city data in one render.
     */
    protected ?Municipality $municipality = null;

    protected bool $municipalityLoaded = false;

    protected ?string $municipalityLoadedSlug = null;

    /**
     * Cached city data arrays by slug for the current request/render.
     *
     * @var array<string, array{name: string, locative: string, genitive: string, municipality: ?Municipality}>
     */
    protected array $cityDataCache = [];

    /**
     * Cached city-local contract data for the current request/render.
     */
    protected ?array $localContractsDataCache = null;

    /**
     * Business consumption presets.
     */
    protected array $businessPresets = [
        'small_office' => ['label' => 'Pieni toimisto',           'description' => '5-10 hlö, 150 m²',      'icon' => 'office',     'consumption' => 20000],
        'medium_office' => ['label' => 'Keskikokoinen toimisto',   'description' => '20-50 hlö, 500 m²',     'icon' => 'office',     'consumption' => 50000],
        'large_office' => ['label' => 'Suuri toimisto',           'description' => '100+ hlö, 1500 m²',     'icon' => 'office',     'consumption' => 150000],
        'small_retail' => ['label' => 'Pieni myymälä',            'description' => '100-200 m²',             'icon' => 'retail',     'consumption' => 30000],
        'medium_retail' => ['label' => 'Keskisuuri myymälä',       'description' => '500-1000 m²',            'icon' => 'retail',     'consumption' => 100000],
        'restaurant' => ['label' => 'Ravintola',                'description' => '50-100 asiakaspaikkaa',  'icon' => 'restaurant', 'consumption' => 80000],
        'small_warehouse' => ['label' => 'Pieni varasto',            'description' => '500 m²',                 'icon' => 'warehouse',  'consumption' => 40000],
        'small_production' => ['label' => 'Pieni tuotantolaitos',     'description' => 'Kevyt teollisuus',       'icon' => 'factory',    'consumption' => 200000],
    ];

    /**
     * Housing type to preset mapping.
     */
    protected array $housingTypePresetMapping = [
        'omakotitalo' => 'large_house_electric',
        'kerrostalo' => 'large_apartment',
        'rivitalo' => 'row_house',
    ];

    /**
     * Consumption level display names.
     */
    protected array $consumptionLevelNames = [
        '2000' => "2\u{00A0}000\u{00A0}kWh",
        '5000' => "5\u{00A0}000\u{00A0}kWh",
        '10000' => "10\u{00A0}000\u{00A0}kWh",
        '18000' => "18\u{00A0}000\u{00A0}kWh",
        '20000' => "20\u{00A0}000\u{00A0}kWh",
    ];

    /**
     * Consumption level to preset mapping.
     */
    protected array $consumptionLevelPresets = [
        '2000' => 'small_apartment',
        '5000' => 'large_apartment',
        '10000' => 'row_house',
        '18000' => 'large_house_electric',
        '20000' => 'large_house_electric',
    ];

    /**
     * Mount the component with optional filter parameters.
     */
    public function mount(
        ?string $housingType = null,
        ?string $energySource = null,
        ?string $city = null,
        ?string $pricingType = null,
        ?string $offerType = null,
        ?string $location = null,
        ?string $targetGroup = null,
        ?string $contractDuration = null,
        ?string $fixedTimeRange = null,
        ?string $consumptionLevel = null
    ): void {
        $this->housingType = $housingType;
        $this->energySource = $energySource;
        // Support both 'city' (legacy) and 'location' (new route param)
        $this->city = $location ?? $city;

        if ($this->city !== null && $this->getMunicipality($this->city) === null) {
            abort(404);
        }

        $this->pricingType = $pricingType;
        $this->offerType = $offerType;
        $this->targetGroup = $targetGroup;
        $this->contractDuration = $contractDuration;
        $this->fixedTimeRange = in_array($fixedTimeRange, ['Fixed6', 'Fixed12', 'Fixed24'], true)
            ? $fixedTimeRange
            : null;
        $this->consumptionLevel = $consumptionLevel;
        $hasExplicitConsumption = array_key_exists('consumption', request()->query());

        // Set basePath from the current request so pagination stays on this page
        $this->basePath = '/'.ltrim(request()->path(), '/');

        // Business page: override presets, consumption, and pricing models
        if ($targetGroup === 'Company') {
            // A household energy bill is not comparable to business contracts.
            $this->showBillComparison = false;
            $this->presets = $this->businessPresets;

            if (! $hasExplicitConsumption) {
                $this->consumption = 20000;
                $this->selectedPreset = 'small_office';
            }

            $this->pricingModels = [
                'FixedPrice' => 'Kiinteä hinta',
                'Spot' => 'Pörssisähkö',
                'Hybrid' => 'Hybridi',
            ];
            $this->activeTab = 'presets';
        }

        // Set consumption and preset based on housing type
        if (! $hasExplicitConsumption && $housingType && isset($this->housingTypeConsumption[$housingType])) {
            $this->consumption = $this->housingTypeConsumption[$housingType];

            // Also select the appropriate preset
            if (isset($this->housingTypePresetMapping[$housingType])) {
                $this->selectedPreset = $this->housingTypePresetMapping[$housingType];
            }
        }

        // Set consumption and preset based on consumption level
        if (! $hasExplicitConsumption && $consumptionLevel && isset($this->consumptionLevelNames[$consumptionLevel])) {
            $this->consumption = (int) $consumptionLevel;

            if (isset($this->consumptionLevelPresets[$consumptionLevel])) {
                $this->selectedPreset = $this->consumptionLevelPresets[$consumptionLevel];
            }
        }

        $this->normalizeUrlPostcodeFilter();
        $this->applyLegacyPricingModelFilter();
        $this->syncExplicitConsumptionSelection();

        $this->normalizePageProperty();
    }

    /**
     * Get contracts with SEO-specific filtering applied.
     *
     * Overrides parent method to apply city filtering at database level
     * for memory optimization - avoids loading all pivot records.
     *
     * Returns a paginated result for SEO-friendly pagination.
     */
    public function getContractsProperty(): LengthAwarePaginator
    {
        if ($this->contractsCache !== null) {
            return $this->contractsCache;
        }

        $canonicalPricing = app(CanonicalContractPricingService::class);
        $pipeline = app(ContractListingPipeline::class);
        $useCanonical = $canonicalPricing->enabled();

        $query = ElectricityContract::query()
            ->active()
            ->with(['electricitySource'])
            // Filter by target group
            ->where(function ($q) {
                if ($this->targetGroup === 'Company') {
                    $q->whereIn('target_group', ['Company', 'Both']);
                } else {
                    $q->whereIn('target_group', ['Household', 'Both'])
                        ->orWhereNull('target_group');
                }
            });

        // Exact duration pages use structured duration fields only. Product
        // names do not decide membership.
        if ($this->fixedDurationMonths() !== null) {
            $query->where('contract_type', 'FixedTerm')
                ->where('fixed_time_range', $this->fixedTimeRange);
        } elseif ($this->contractDuration) {
            $query->where('contract_type', $this->contractDuration);
        }

        // Apply pricing model filter from parent (or SEO pricing type)
        // Determine the effective pricing filter (pricingType takes precedence if set)
        $effectivePricingFilter = $this->pricingType ?: $this->pricingModelFilter;

        if ($effectivePricingFilter !== '' && $effectivePricingFilter !== null) {
            if ($pipeline->applySharedPricingTypeConstraint($query, $effectivePricingFilter)) {
                // The shared pipeline owns Quarterly, TimeOfUse, and Seasonal.
            } elseif ($effectivePricingFilter === 'FixedPrice') {
                // Keep the existing Fixed category and exact-calculation constraint.
                // Exact arithmetic does not prove an unchanged whole-term energy price:
                // disclosed phases and adjustable OpenEnded tariffs can still qualify.
                PricingCategoryResolver::scopeCategory($query, PricingCategory::Fixed);
                $query->where('pricing_model', 'FixedPrice')
                    ->where('canonical_calculation->status', 'exact');
            } elseif ($effectivePricingFilter === 'GeneralElectricity') {
                // General metering adds one clock-time tariff to the same category/status rule.
                // It does not establish a whole-year price guarantee.
                PricingCategoryResolver::scopeCategory($query, PricingCategory::Fixed);
                $query->where('pricing_model', 'FixedPrice')
                    ->where('metering', 'General')
                    ->where('canonical_calculation->status', 'exact');
            } elseif ($effectivePricingFilter === 'ConsumptionEffect') {
                // Kulutusvaikutukselliset: a fixed base energy price plus a mandatory
                // consumption-profile adjustment. Uses the same rule as the card category, so a
                // contract listed here always shows the Kulutusvaikutus band, and a
                // quarterly-reset contract that also has an effect stays on the market pages
                // where its band puts it.
                PricingCategoryResolver::scopeCategory($query, PricingCategory::ConsumptionEffect);
            } else {
                // Standard pricing models (Spot, FixedPrice, Hybrid)
                $query->where('pricing_model', $effectivePricingFilter);
            }
        }

        $pipeline->applyInteractiveQueryConstraints(
            $query,
            $this->contractTypeFilter,
            $this->constrainingPricingBuckets(),
            $this->meteringFilter,
            $this->postcodeFilter,
        );

        // Feature-off keeps the relational promotion candidate filter. Canonical
        // mode must evaluate the broad candidate set first because canonical-only
        // offers can have no relational discount row.
        if ($this->offerType === 'promotion' && ! $useCanonical) {
            $now = now();
            $query->where(function ($q) use ($now) {
                $q->where('pricing_has_discounts', true)
                    ->orWhereExists(function ($subquery) use ($now) {
                        $subquery->select(DB::raw(1))
                            ->from('price_components')
                            ->whereColumn('price_components.electricity_contract_id', 'electricity_contracts.id')
                            ->where('price_components.has_discount', true)
                            ->where(function ($dateQuery) use ($now) {
                                $dateQuery->whereNull('price_components.discount_discount_until_date')
                                    ->orWhere('price_components.discount_discount_until_date', '>', $now);
                            });
                    });
            });
        }

        $contracts = $pipeline->filterInteractiveEnergySources(
            $query->get(),
            $this->renewableFilter,
            $this->nuclearFilter,
            $this->fossilFreeFilter,
        );

        // Apply SEO energy source filters
        if ($this->energySource) {
            $contracts = $this->filterByEnergySource($contracts);
        }

        // Filter by consumption range. Skipped in bill mode: the bill's
        // annualized kWh (not this annual slider) is the relevant consumption,
        // and BillComparisonService::fitsConsumptionLimits() already excludes
        // capped flat-fee tiers on that bill-derived basis. See ContractsList.
        if (! $this->isBillModeActive()) {
            $consumption = $this->selectedConsumptionValue();
            $contracts = $pipeline->filterForConsumption($contracts, $consumption);
        }

        // Bill ("Maksatko liikaa") mode: price the filtered set for the user's
        // actual billing period and rank by period cost instead of annual cost.
        if ($this->isBillModeActive()) {
            if ($this->offerType === 'promotion' && $useCanonical) {
                $contracts = $this->attachAndFilterCanonicalOffers(
                    $contracts,
                    $canonicalPricing,
                    $this->selectedConsumptionValue(),
                );
            }

            return $this->contractsCache = $this->buildBillModePaginator($contracts);
        }

        $sorted = $pipeline->enrichAndSortAnnual($contracts, $consumption);

        if ($this->offerType === 'promotion' && $useCanonical) {
            $sorted = $sorted
                ->filter(fn (ElectricityContract $contract) => CanonicalOfferFacts::fromPricing(
                    ContractPricingViewData::fromArray($contract->calculated_cost),
                ) !== null)
                ->values();
        }

        if ($this->isFixedTermSeoGuideTarget() && $this->currentPageNumber() === 1) {
            $this->fixedTermMechanismSummary = $this->buildFixedTermMechanismSummary($sorted);
        }

        // Store cheapest total cost for SEO titles
        $firstPricing = $sorted->first()?->calculated_cost;
        $this->cheapestTotalCost = is_array($firstPricing)
            ? ContractPricingViewData::fromArray($firstPricing)->total()
            : null;

        // For city pages, exclude contracts already shown in local/regional sections
        if ($this->city) {
            $localData = $this->localContractsData;
            $excludedIds = $localData['excluded_ids'] ?? [];
            if (! empty($excludedIds)) {
                $sorted = $sorted->filter(fn ($c) => ! in_array($c->id, $excludedIds))->values();
            }
        }

        return $this->contractsCache = $pipeline->paginate(
            $sorted,
            $this->currentPageNumber(),
            $this->perPage,
            url($this->basePath),
            $this->paginationQueryParameters(),
        );
    }

    /**
     * Attach one batch of canonical outcomes and retain only measurable offers.
     * Used before bill-mode pricing, where the normal annual metrics path is skipped.
     */
    private function attachAndFilterCanonicalOffers(
        Collection $contracts,
        CanonicalContractPricingService $canonicalPricing,
        int $consumption,
    ): Collection {
        $usage = new EnergyUsage(total: $consumption, basicLiving: $consumption);
        $metrics = $canonicalPricing->metricsForContracts($contracts, $usage);

        return $contracts
            ->map(function (ElectricityContract $contract) use ($metrics) {
                $canonical = $metrics[$contract->id] ?? null;
                if (! $canonical instanceof CanonicalContractMetric) {
                    throw new \InvalidArgumentException('Canonical metrics are missing contract '.$contract->id.'.');
                }
                $contract->calculated_cost = $canonical->pricing()->toArray();
                $contract->pricing_integrity = $canonical->integrity()->toArray();
                $contract->comparability = $canonical->comparability()->value;
                $contract->is_listed = $canonical->isListed();

                return $contract;
            })
            ->filter(fn (ElectricityContract $contract) => $contract->is_listed
                && CanonicalOfferFacts::fromPricing(ContractPricingViewData::fromArray($contract->calculated_cost)) !== null)
            ->values();
    }

    /**
     * Filter contracts by energy source type.
     */
    protected function filterByEnergySource(Collection $contracts): Collection
    {
        return match ($this->energySource) {
            'tuulisahko' => $contracts->filter(function ($contract) {
                $source = $contract->electricitySource;

                return $source && $source->renewable_wind > 0;
            }),
            'aurinkosahko' => $contracts->filter(function ($contract) {
                $source = $contract->electricitySource;

                return $source && $source->renewable_solar > 0;
            }),
            'vihrea-sahko' => $contracts->filter(function ($contract) {
                $source = $contract->electricitySource;

                return $source
                    && $source->renewable_total >= 50
                    && ($source->fossil_peat === null || $source->fossil_peat === 0.0);
            }),
            'fossiiliton' => $contracts->filter(function ($contract) {
                $source = $contract->electricitySource;

                return $source && $source->isFossilFree();
            }),
            'uusiutuva-sahko' => $contracts->filter(function ($contract) {
                $source = $contract->electricitySource;

                return $source && $source->renewable_total >= 50;
            }),
            'ydinvoima' => $contracts->filter(function ($contract) {
                $source = $contract->electricitySource;

                return $source && $source->hasNuclear();
            }),
            default => $contracts,
        };
    }

    /**
     * Get SEO data for the current filter context.
     */
    public function getSeoDataProperty(): array
    {
        return [
            'title' => $this->generateSeoTitle(),
            'description' => $this->generateMetaDescription(),
            'canonical' => $this->generateCanonicalUrl(),
            'jsonLd' => $this->generateJsonLd(),
        ];
    }

    /**
     * Generate SEO-optimized title based on filters.
     */
    protected function generateSeoTitle(): string
    {
        // Get contract count for title
        $contracts = $this->contracts;
        $count = $contracts->total();
        $countSuffix = $count > 0 ? " ({$count} sopimusta)" : '';

        // Page suffix for paginated pages (sivu N/Y)
        $pageSuffix = '';
        if ($this->page > 1) {
            $lastPage = $contracts->lastPage();
            $pageSuffix = " – Sivu {$this->page}/{$lastPage}";
        }

        if ($this->targetGroup === 'Company') {
            return "Sähkösopimukset yrityksille{$countSuffix}{$pageSuffix} | Voltikka";
        }

        if ($this->offerType === 'promotion') {
            return "Sähkötarjoukset ja alennukset{$countSuffix}{$pageSuffix} | Voltikka";
        }

        if ($this->housingType && isset($this->housingTypeNames[$this->housingType])) {
            return "Sähkösopimukset {$this->housingTypeNames[$this->housingType]}on{$countSuffix}{$pageSuffix} | Voltikka";
        }

        if ($this->energySource && isset($this->energySourceNames[$this->energySource])) {
            $baseTitle = match ($this->energySource) {
                'fossiiliton' => 'Vertaa fossiilittomia sähkösopimuksia',
                'uusiutuva-sahko' => 'Vertaa uusiutuvan sähkön sopimuksia',
                'ydinvoima' => 'Vertaa ydinvoimasähkösopimuksia',
                default => "{$this->energySourceNames[$this->energySource]}sopimukset",
            };

            return "{$baseTitle}{$countSuffix}{$pageSuffix} | Voltikka";
        }

        if (($months = $this->fixedDurationMonths()) !== null) {
            return "{$months} kk määräaikainen sähkösopimus: vertaa hinnat{$countSuffix}{$pageSuffix} | Voltikka";
        }

        if ($this->contractDuration && isset($this->contractDurationNames[$this->contractDuration])) {
            $baseTitle = match ($this->contractDuration) {
                'FixedTerm' => 'Vertaa määräaikaisia sähkösopimuksia',
                'OpenEnded' => 'Vertaa toistaiseksi voimassa olevia sähkösopimuksia',
                default => 'Vertaa sähkösopimuksia',
            };

            return "{$baseTitle}{$countSuffix}{$pageSuffix} | Voltikka";
        }

        if ($this->pricingType && isset($this->pricingTypeNames[$this->pricingType])) {
            // SEO-optimized titles for each pricing type (focus on comparison)
            $baseTitle = match ($this->pricingType) {
                'Spot' => 'Vertaa pörssisähkösopimuksia',
                'FixedPrice' => 'Vertaa kiinteähintaisia sähkösopimuksia',
                'Quarterly' => 'Vertaa kvartaalisähkösopimuksia',
                'TimeOfUse' => 'Vertaa aikasähkösopimuksia',
                'Seasonal' => 'Vertaa kausisähkösopimuksia',
                'Hybrid' => 'Vertaa joustosähkö- ja hybridisähkösopimuksia',
                'GeneralElectricity' => 'Vertaa yleissähkösopimuksia – kiinteähintaiset sähkösopimukset',
                'ConsumptionEffect' => 'Vertaa kulutusvaikutuksellisia sähkösopimuksia',
                default => "Vertaa {$this->pricingTypeNames[$this->pricingType]}sopimuksia",
            };

            return "{$baseTitle}{$countSuffix}{$pageSuffix} | Voltikka";
        }

        if ($this->consumptionLevel && isset($this->consumptionLevelNames[$this->consumptionLevel])) {
            $level = $this->consumptionLevelNames[$this->consumptionLevel];
            $year = date('Y');
            $pricePart = '';
            if ($this->cheapestTotalCost !== null) {
                $price = number_format($this->cheapestTotalCost, 0, ',', ' ');
                $pricePart = " – alk. {$price} €/v";
            }

            return "{$level} sähkön hinta {$year}{$pricePart}{$pageSuffix} | Voltikka";
        }

        if ($this->city) {
            $cityData = $this->getCityData($this->city);
            $pricePart = '';
            if ($this->cheapestTotalCost !== null) {
                $price = number_format($this->cheapestTotalCost, 0, ',', ' ');
                $pricePart = " – alk. {$price} €/v";
            }
            $localCount = $this->localContractsData['local_companies']->count();
            $localPart = $localCount > 0 ? ", {$localCount} paikallista" : '';
            $countSuffix = $count > 0 ? " ({$count} sopimusta{$localPart})" : '';

            return "Sähkösopimukset {$cityData['locative']}{$pricePart}{$countSuffix}{$pageSuffix} | Voltikka";
        }

        return "Vertaa sähkösopimuksia{$countSuffix}{$pageSuffix} | Voltikka";
    }

    /**
     * Generate meta description based on filters.
     */
    protected function generateMetaDescription(): string
    {
        if ($this->targetGroup === 'Company') {
            return 'Vertaile yrityksille suunnattuja sähkösopimuksia ja löydä edullisin vaihtoehto yrityksellesi. Katso hinnat, sopimusehdot ja energialähteet yhdestä paikasta.';
        }

        if ($this->offerType === 'promotion') {
            return 'Vertaile sähkötarjouksia ja kampanjahintaisia sähkösopimuksia. Katso vertailuhinnat, tarjousten kestot ja sopimusehdot.';
        }

        if ($this->housingType && isset($this->housingTypeNames[$this->housingType])) {
            $housingName = mb_strtolower($this->housingTypeNames[$this->housingType]);
            $consumption = $this->housingTypeConsumption[$this->housingType] ?? 5000;

            return "Vertaile sähkösopimuksia {$housingName}on. Keskimääräinen kulutus {$consumption} kWh/vuosi. Löydä edullisin sähkösopimus helposti.";
        }

        if ($this->energySource && isset($this->energySourceNames[$this->energySource])) {
            return match ($this->energySource) {
                'fossiiliton' => 'Vertaile ja kilpailuta fossiilittomia sähkösopimuksia. Fossiiliton sähkö tuotetaan ydinvoimalla ja uusiutuvilla energialähteillä ilman CO₂-päästöjä.',
                'uusiutuva-sahko' => 'Vertaile uusiutuvan energian sähkösopimuksia. Tuuli-, aurinko- ja vesivoimalla tuotettua sähköä. Kilpailuta vihreä sähkösopimus ja löydä edullisin.',
                'ydinvoima' => 'Vertaile ja kilpailuta ydinvoimasähkösopimuksia. Ydinvoima on päästötöntä ja tuottaa sähköä tasaisesti ympäri vuoden. Löydä paras ydinvoimasähkösopimus.',
                default => "Vertaile {$this->energySourceNames[$this->energySource]}sopimuksia. Valitse ympäristöystävällinen sähkösopimus.",
            };
        }

        if (($months = $this->fixedDurationMonths()) !== null) {
            return "Vertaile {$months} kk määräaikaisia sähkösopimuksia, hintoja ja ehtoja. Katso {$months} kk hintakehitys ja ennuste sekä löydä halvin vaihtoehto.";
        }

        if ($this->contractDuration && isset($this->contractDurationNames[$this->contractDuration])) {
            return match ($this->contractDuration) {
                'FixedTerm' => 'Vertaile ja kilpailuta määräaikaiset sähkösopimukset. Määräaikainen sopimus takaa kiinteän hinnan sovituksi ajaksi. Löydä edullisin määräaikainen sähkösopimus.',
                'OpenEnded' => 'Vertaile ja kilpailuta toistaiseksi voimassa olevat sähkösopimukset. Vaihda sopimusta joustavasti ilman sitoutumisaikaa. Löydä paras toistaiseksi voimassa oleva sopimus.',
                default => 'Vertaile sähkösopimuksia ja löydä edullisin vaihtoehto.',
            };
        }

        if ($this->pricingType && isset($this->pricingTypeNames[$this->pricingType])) {
            if ($this->pricingType === 'Spot') {
                return 'Vertaile pörssisähkösopimuksia. Pörssisähkö seuraa tuntikohtaista sähkön pörssihintaa. Löydä paras pörssisähkösopimus.';
            }
            if ($this->pricingType === 'FixedPrice') {
                return 'Vertaile kiinteähintaisia sähkösopimuksia ilman pörssihinnan seurantaa tai kulutusvaikutusta. Tarkista hintajaksot ja hinnanmuutosehdot.';
            }
            if ($this->pricingType === 'Quarterly') {
                return 'Vertaile kvartaalisähkösopimuksia. Kvartaalisähkössä hinta päivittyy neljä kertaa vuodessa. Löydä paras kvartaalisähkösopimus kotitalouksille.';
            }
            if ($this->pricingType === 'TimeOfUse') {
                return 'Vertaile aikasähkösopimuksia. Aikasähkössä sähkön hinta vaihtelee vuorokaudenajan mukaan. Edullisempi yöhinta 22-07.';
            }
            if ($this->pricingType === 'Seasonal') {
                return 'Vertaile kausisähkösopimuksia. Kausisähkössä hinta vaihtelee vuodenajan mukaan. Talvella korkeampi, muulloin edullisempi.';
            }
            if ($this->pricingType === 'Hybrid') {
                return 'Vertaile joustosähkö- ja hybridisähkösopimuksia. Joustosähkössä yhdistyy kiinteän hinnan turvallisuus ja pörssisähkön edullisuus. Löydä paras joustosähkösopimus.';
            }
            if ($this->pricingType === 'GeneralElectricity') {
                return 'Vertaile yleissähkösopimuksia eli kiinteähintaisia sähkösopimuksia. Yleissähkössä maksat saman hinnan kellon ympäri. Löydä edullisin yleissähkösopimus.';
            }
            if ($this->pricingType === 'ConsumptionEffect') {
                return 'Vertaile kulutusvaikutuksellisia sähkösopimuksia. Energian perushinta on kiinteä, mutta lopulliseen hintaan lisätään pieni kulutusprofiilistasi riippuva korjaus ylös tai alas.';
            }

            return 'Vertaile sähkösopimuksia ja löydä edullisin vaihtoehto. Vertaa hintoja, sopimusehtoja ja energialähteitä yhdestä paikasta.';
        }

        if ($this->consumptionLevel && isset($this->consumptionLevelNames[$this->consumptionLevel])) {
            $level = $this->consumptionLevelNames[$this->consumptionLevel];
            $year = date('Y');
            if ($this->cheapestTotalCost !== null) {
                $price = number_format($this->cheapestTotalCost, 0, ',', ' ');

                return "{$level} sähkön hinta vuonna {$year} alkaen {$price} €/vuosi. Vertaile sähkösopimuksia ja löydä edullisin vaihtoehto kulutuksellesi.";
            }

            return "Vertaile sähkösopimuksia {$level} vuosikulutukselle. Katso hinnat ja löydä edullisin sähkösopimus.";
        }

        if ($this->city) {
            $cityData = $this->getCityData($this->city);
            $pricePart = '';
            if ($this->cheapestTotalCost !== null) {
                $price = number_format($this->cheapestTotalCost, 0, ',', ' ');
                $pricePart = " alkaen {$price} €/vuosi";
            }
            $localCount = $this->localContractsData['local_companies']->count();
            $localPart = $localCount > 0 ? " {$localCount} paikallista sähköyhtiötä." : '';

            return "Sähkösopimukset {$cityData['locative']}{$pricePart}.{$localPart} Vertaile hintoja ja löydä paras sähkösopimus {$cityData['name']}n alueelle.";
        }

        return 'Vertaile sähkösopimuksia helposti. Löydä edullisin sähkösopimus kotiisi tai yritykseesi.';
    }

    /**
     * Generate canonical URL based on filters.
     */
    protected function generateCanonicalUrl(): string
    {
        $baseUrl = config('app.url');
        $pageSuffix = $this->page > 1 ? '?page='.$this->page : '';

        if ($this->targetGroup === 'Company') {
            return "{$baseUrl}/sahkosopimus/yritykselle{$pageSuffix}";
        }

        if ($this->offerType === 'promotion') {
            return "{$baseUrl}/sahkosopimus/sahkotarjous{$pageSuffix}";
        }

        if ($this->housingType) {
            return "{$baseUrl}/sahkosopimus/{$this->housingType}{$pageSuffix}";
        }

        if ($this->energySource) {
            return "{$baseUrl}/sahkosopimus/{$this->energySource}{$pageSuffix}";
        }

        if (($months = $this->fixedDurationMonths()) !== null) {
            return "{$baseUrl}/sahkosopimus/maaraaikainen-{$months}-kk{$pageSuffix}";
        }

        if ($this->contractDuration) {
            $slugMap = [
                'FixedTerm' => 'maaraaikainen',
                'OpenEnded' => 'toistaiseksi',
            ];
            $slug = $slugMap[$this->contractDuration] ?? 'maaraaikainen';

            return "{$baseUrl}/sahkosopimus/{$slug}{$pageSuffix}";
        }

        if ($this->pricingType) {
            $slugMap = [
                'Spot' => 'porssisahko',
                'FixedPrice' => 'kiintea-hinta',
                'Quarterly' => 'kvartaalisahko',
                'TimeOfUse' => 'aikasahko',
                'Seasonal' => 'kausisahko',
                'Hybrid' => 'joustosahko',
                'GeneralElectricity' => 'yleissahko',
                'ConsumptionEffect' => 'kulutusvaikutus',
            ];
            $slug = $slugMap[$this->pricingType] ?? 'porssisahko';

            return "{$baseUrl}/sahkosopimus/{$slug}{$pageSuffix}";
        }

        if ($this->consumptionLevel) {
            return "{$baseUrl}/sahkosopimus/kulutus/{$this->consumptionLevel}-kwh{$pageSuffix}";
        }

        if ($this->city) {
            return "{$baseUrl}/sahkosopimus/paikkakunnat/{$this->city}{$pageSuffix}";
        }

        return "{$baseUrl}/sahkosopimus{$pageSuffix}";
    }

    /**
     * Generate JSON-LD structured data for SEO contract listings.
     */
    protected function generateJsonLd(): array
    {
        $contracts = $this->contracts;
        $items = [];
        $canonicalUrl = $this->generateCanonicalUrl();

        $useCanonical = app(CanonicalContractPricingService::class)->enabled();

        foreach ($contracts as $index => $contract) {
            $company = $contract->relationLoaded('company') ? $contract->company : null;
            $genericDescription = 'Sähkösopimus yritykseltä '.($company?->name ?? $contract->company_name);
            $description = $contract->short_description ?? $genericDescription;

            if ($useCanonical) {
                if ($this->offerType === 'promotion') {
                    // The seller description can contain stale campaign arithmetic.
                    // Offer-page JSON-LD uses only the generic identity and typed fact.
                    $description = $genericDescription;
                    $offerFact = CanonicalOfferFacts::fromPricing(
                        ContractPricingViewData::fromArray($contract->calculated_cost),
                    );
                    if ($offerFact !== null) {
                        $description .= ' '.$offerFact['description'];
                    }
                }
            } elseif ($contract->relationLoaded('priceComponents') && $contract->hasActiveDiscounts()) {
                // Feature-off keeps the relational offer description. The relation
                // is loaded in one batch for visible cards, so this causes no N+1.
                $discountInfo = $contract->getActiveDiscountInfo();
                if ($discountInfo) {
                    $discountDesc = $contract->formatActiveDiscountValue($discountInfo);
                    if ($discountInfo['n_first_months'] && $discountDesc) {
                        $discountDesc .= ' ensimmäiset '.$discountInfo['n_first_months'].' kk';
                    }
                    if ($discountDesc) {
                        $description .= ' ('.$discountDesc.')';
                    }
                }
            }

            $product = [
                '@type' => 'Product',
                '@id' => route('contract.detail', ['contractId' => $contract->id]).'#product',
                'name' => $contract->name,
                'url' => route('contract.detail', ['contractId' => $contract->id]),
                'description' => $description,
                'category' => 'Electricity Contract',
            ];

            if ($company) {
                $product['brand'] = [
                    '@type' => 'Organization',
                    'name' => $company->name,
                ];
            }

            $items[] = [
                '@type' => 'ListItem',
                'position' => $index + 1,
                'item' => $product,
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'WebPage',
                    '@id' => $canonicalUrl.'#webpage',
                    'url' => $canonicalUrl,
                    'name' => $this->generateSeoTitle(),
                    'description' => $this->generateMetaDescription(),
                    'mainEntity' => [
                        '@id' => $canonicalUrl.'#comparison-service',
                    ],
                ],
                [
                    '@type' => 'Service',
                    '@id' => $canonicalUrl.'#comparison-service',
                    'name' => $this->getPageHeadingProperty(),
                    'description' => 'Voltikka vertailee sähkösopimuksia, hintoja ja sopimustyyppejä Suomessa.',
                    'url' => $canonicalUrl,
                    'serviceType' => 'Electricity contract comparison',
                    'provider' => [
                        '@type' => 'Organization',
                        'name' => 'Voltikka',
                        'url' => config('app.url'),
                    ],
                ],
                [
                    '@type' => 'ItemList',
                    '@id' => $canonicalUrl.'#itemlist',
                    'name' => $this->generateSeoTitle(),
                    'itemListElement' => $items,
                ],
            ],
        ];
    }

    /**
     * Get the page heading (H1) based on filters.
     */
    public function getPageHeadingProperty(): string
    {
        if ($this->targetGroup === 'Company') {
            return 'Sähkösopimukset yrityksille';
        }

        if ($this->offerType === 'promotion') {
            return 'Sähkötarjoukset ja alennukset';
        }

        if ($this->housingType && isset($this->housingTypeNames[$this->housingType])) {
            return "Sähkösopimukset {$this->housingTypeNamesLocative()[$this->housingType]}";
        }

        if ($this->energySource && isset($this->energySourceNames[$this->energySource])) {
            return match ($this->energySource) {
                'fossiiliton' => 'Fossiiliton sähkö – vertaile päästöttömiä sähkösopimuksia',
                'uusiutuva-sahko' => 'Uusiutuva sähkö – vertaile ja kilpailuta vihreä sähkösopimus',
                'ydinvoima' => 'Ydinvoimasähkö – vertaile ydinvoimalla tuotettuja sähkösopimuksia',
                default => "{$this->energySourceNames[$this->energySource]}sopimukset",
            };
        }

        if (($months = $this->fixedDurationMonths()) !== null) {
            return "{$months} kk määräaikainen sähkösopimus: vertaa hinnat";
        }

        if ($this->contractDuration && isset($this->contractDurationNames[$this->contractDuration])) {
            return match ($this->contractDuration) {
                'FixedTerm' => 'Määräaikaiset sähkösopimukset – vertaile ja kilpailuta',
                'OpenEnded' => 'Toistaiseksi voimassa olevat sähkösopimukset – vertaile ja kilpailuta',
                default => 'Sähkösopimukset',
            };
        }

        if ($this->pricingType === 'FixedPrice') {
            return 'Kiinteähintaiset sähkösopimukset';
        }

        if ($this->pricingType === 'GeneralElectricity') {
            return 'Yleissähkö – kiinteähintaiset sähkösopimukset';
        }

        if ($this->pricingType === 'ConsumptionEffect') {
            return 'Kulutusvaikutukselliset sähkösopimukset';
        }

        if ($this->pricingType && isset($this->pricingTypeNames[$this->pricingType])) {
            return "{$this->pricingTypeNames[$this->pricingType]}sopimukset";
        }

        if ($this->consumptionLevel && isset($this->consumptionLevelNames[$this->consumptionLevel])) {
            $level = $this->consumptionLevelNames[$this->consumptionLevel];

            return "Sähkösopimukset {$level} vuosikulutukselle";
        }

        if ($this->city) {
            $cityData = $this->getCityData($this->city);

            return "Sähkösopimukset {$cityData['locative']}";
        }

        return 'Vertaa sähkösopimuksia';
    }

    /**
     * Get housing type names in locative form (with -on/-oon ending).
     */
    protected function housingTypeNamesLocative(): array
    {
        return [
            'omakotitalo' => 'omakotitaloon',
            'kerrostalo' => 'kerrostaloon',
            'rivitalo' => 'rivitaloon',
        ];
    }

    /**
     * Get SEO intro text for the page.
     */
    public function getSeoIntroTextProperty(): string
    {
        if ($this->targetGroup === 'Company') {
            return 'Vertaile yrityksille suunnattuja sähkösopimuksia. Löydä edullisin vaihtoehto yrityksen kulutukseen ja vastuullisuustavoitteisiin.';
        }

        if ($this->offerType === 'promotion') {
            if (app(CanonicalContractPricingService::class)->enabled()) {
                return 'Vertaile sähkötarjouksia vuositasolle muunnetun vertailuhinnan mukaan. Lyhyen määräaikaisen sopimuksen vertailuhinta perustuu sen todelliseen sopimuskauteen, ei 12 kuukauden laskuun. Tarjouksen vaikutus sisältyy vertailuhintaan. Jos normaalihinta on arvio, myös säästö on arvio eikä taattu etu. Tarkista tarjouksen kesto ja ehdot.';
            }

            return 'Vertaile sähkötarjouksia arvioidun vuosikustannuksen mukaan. Tarjouksen vaikutus sisältyy arvioon. Tarkista tarjouksen kesto ja ehdot.';
        }

        if ($this->housingType && isset($this->housingTypeNames[$this->housingType])) {
            return $this->getHousingTypeIntroText($this->housingType);
        }

        if ($this->energySource && isset($this->energySourceNames[$this->energySource])) {
            return $this->getEnergySourceIntroText($this->energySource);
        }

        if (($months = $this->fixedDurationMonths()) !== null) {
            return "{$months} kk määräaikainen sähkösopimus on voimassa sovitun {$months} kuukauden ajan. Vertaa 12 kuukauden vertailukustannuksia, sopimusehtoja, {$months} kk sopimusten tarjottujen energiahintojen kehitystä ja ennustetta.";
        }

        if ($this->contractDuration && isset($this->contractDurationNames[$this->contractDuration])) {
            return $this->getContractDurationIntroText($this->contractDuration);
        }

        if ($this->pricingType && isset($this->pricingTypeNames[$this->pricingType])) {
            return $this->getPricingTypeIntroText($this->pricingType);
        }

        if ($this->consumptionLevel && isset($this->consumptionLevelNames[$this->consumptionLevel])) {
            return $this->getConsumptionLevelIntroText($this->consumptionLevel);
        }

        if ($this->city) {
            $cityData = $this->getCityData($this->city);

            return "Vertaile sähkösopimuksia {$cityData['locative']}. Löydä paras sähkösopimus {$cityData['name']}n alueelle.";
        }

        return 'Vertaile sähkösopimuksia ja löydä edullisin vaihtoehto.';
    }

    /**
     * Get detailed intro text for housing type pages.
     */
    protected function getHousingTypeIntroText(string $housingType): string
    {
        $consumption = $this->housingTypeConsumption[$housingType] ?? 5000;
        $formattedConsumption = number_format($consumption, 0, ',', ' ');

        return match ($housingType) {
            'omakotitalo' => "Vertaile sähkösopimuksia omakotitaloon. Omakotitalon keskimääräinen sähkönkulutus on noin {$formattedConsumption} kWh vuodessa. Sähkölämmitteisessä omakotitalossa kulutus voi olla jopa 20 000–25 000 kWh. Löydä edullisin sähkösopimus vertailemalla.",
            'kerrostalo' => "Vertaile sähkösopimuksia kerrostaloon. Kerrostaloasunnon tyypillinen sähkönkulutus on noin {$formattedConsumption} kWh vuodessa. Sähkönkulutus koostuu pääasiassa kodinkoneista, valaistuksesta ja viihde-elektroniikasta. Vertaile hintoja ja säästä.",
            'rivitalo' => "Vertaile sähkösopimuksia rivitaloon. Rivitalon keskimääräinen sähkönkulutus on noin {$formattedConsumption} kWh vuodessa. Rivitalossa kulutus on tyypillisesti suurempi kuin kerrostalossa, mutta pienempi kuin omakotitalossa. Löydä sopiva sopimus.",
            default => "Vertaile sähkösopimuksia. Tyypillinen kulutus on noin {$formattedConsumption} kWh vuodessa.",
        };
    }

    /**
     * Get detailed intro text for energy source pages.
     */
    protected function getEnergySourceIntroText(string $energySource): string
    {
        return match ($energySource) {
            'tuulisahko' => 'Tuulisähkö on yksi puhtaimmista energiamuodoista. Tuulivoimalla tuotettu sähkö on täysin päästötöntä käytössä eikä aiheuta hiilidioksidipäästöjä. Suomen tuulivoimakapasiteetti kasvaa jatkuvasti, ja tuulisähkö on yhä edullisempi vaihtoehto. Vertaile tuulisähkösopimuksia ja tue kotimaista tuulivoimatuotantoa.',
            'aurinkosahko' => 'Aurinkosähkö on uusiutuvaa energiaa, joka hyödyntää aurinkoenergiaa suoraan. Aurinkopaneelit tuottavat sähköä ilman päästöjä tai melua. Vaikka Suomen talvet ovat pimeitä, kesällä aurinkoenergiaa on runsaasti saatavilla. Aurinkosähkösopimuksella tuet puhtaan energian tuotantoa ja vähennät hiilijalanjälkeäsi.',
            'vihrea-sahko' => 'Vihreä sähkö tuotetaan uusiutuvilla energialähteillä kuten tuuli-, aurinko- ja vesivoimalla. Vihreän sähkön valitsemalla vähennät hiilidioksidipäästöjä ja tuet kestävää energiantuotantoa. Vertaile vihreän sähkön sopimuksia ja tee ympäristöystävällinen valinta.',
            'fossiiliton' => 'Fossiiliton sähkö tuotetaan ilman fossiilisia polttoaineita – ydinvoimalla ja uusiutuvilla energialähteillä kuten tuuli-, aurinko- ja vesivoimalla. Fossiiliton sähkö ei aiheuta hiilidioksidipäästöjä tuotannossa. Vertaile ja kilpailuta fossiilittomat sähkösopimukset ja löydä edullisin päästötön vaihtoehto.',
            'uusiutuva-sahko' => 'Uusiutuva sähkö tuotetaan tuuli-, aurinko- ja vesivoimalla sekä muilla uusiutuvilla energialähteillä. Uusiutuvan energian osuus Suomen sähköntuotannosta kasvaa jatkuvasti. Vertaile ja kilpailuta uusiutuvan sähkön sopimuksia ja löydä edullisin vihreä sähkösopimus.',
            'ydinvoima' => 'Ydinvoimasähkö on päästötöntä ja tuottaa sähköä tasaisesti ympäri vuoden säästä riippumatta. Ydinvoima tuottaa noin kolmanneksen Suomen sähköstä ja on merkittävä osa päästötöntä energiantuotantoa. Vertaile ja kilpailuta ydinvoimasähkösopimuksia ja löydä paras vaihtoehto.',
            default => 'Vertaile sähkösopimuksia ja löydä ympäristöystävällinen vaihtoehto.',
        };
    }

    /**
     * Get detailed intro text for contract duration pages.
     */
    protected function getContractDurationIntroText(string $contractDuration): string
    {
        return match ($contractDuration) {
            'FixedTerm' => 'Määräaikainen sähkösopimus on voimassa sovitun ajan. Määräaikaisuus kertoo sopimuksen kestosta, ei aina hinnoittelutavasta: energiahinta voi olla kiinteä tai siihen voi liittyä esimerkiksi kulutusvaikutus. Vertaa kokonaiskustannusta ja tarkista hinnan muodostuminen sopimusehdoista.',
            'OpenEnded' => 'Toistaiseksi voimassa oleva sähkösopimus jatkuu ilman määräaikaa, kunnes irtisanot sen. Sopimuksen voi irtisanoa milloin tahansa 14 päivän irtisanomisajalla. Tämä sopimustyyppi tarjoaa täyden joustavuuden – voit kilpailuttaa sähkösopimuksen uudelleen aina kun haluat. Vertaile toistaiseksi voimassa olevia sopimuksia ja löydä paras.',
            default => 'Vertaile sähkösopimuksia ja löydä edullisin vaihtoehto.',
        };
    }

    /**
     * Get detailed intro text for pricing type pages.
     */
    protected function getPricingTypeIntroText(string $pricingType): string
    {
        return match ($pricingType) {
            'Spot' => 'Pörssisähkösopimuksessa sähkön hinta vaihtelee tunneittain Nord Pool -sähköpörssin hinnan mukaan. Pörssisähkö voi olla edullinen vaihtoehto, jos pystyt ajoittamaan kulutustasi edullisempiin tunteihin. Vertaile pörssisähkösopimuksia ja löydä sopimus, jossa marginaali ja kuukausimaksu sopivat sinulle.',
            'FixedPrice' => 'Näiden sopimusten energiahinta ei seuraa pörssin tuntihintaa tai jaksoittain markkinahintaa, eikä siihen lisätä kulutusvaikutusta. Määräaikaisen sopimuksen hinnat koskevat sovittua kautta, ja hinta voi vaihtua ennalta ilmoitettujen hintajaksojen välillä. Toistaiseksi voimassa olevan sopimuksen hintaa myyjä voi muuttaa ilmoittamalla ehtojen mukaisesti. Vuosihinta on vertailuluku, ei lupaus laskun loppusummasta. Tarkista hintajaksot, kuukausimaksu ja hinnanmuutosehdot.',
            'Quarterly' => 'Kvartaalisähkösopimuksessa sähkön hinta päivittyy neljännesvuosittain eli neljä kertaa vuodessa. Kvartaalisähkö tarjoaa kompromissin kiinteän hinnan ennustettavuuden ja pörssisähkön markkinahinnan välillä. Hinta seuraa markkinoiden kehitystä maltillisesti ilman tuntikohtaista vaihtelua.',
            'TimeOfUse' => 'Aikasähkösopimuksessa sähkön hinta vaihtelee vuorokaudenajan mukaan. Yöllä (22-07) sähkö on edullisempaa kuin päivällä. Aikasähkö sopii erityisesti niille, jotka voivat ajoittaa suurimmat kulutuspiikkinsä yöaikaan, esimerkiksi lämminvesivaraajan tai sähköauton latauksen.',
            'Seasonal' => 'Kausisähkösopimuksessa sähkön hinta vaihtelee vuodenajan mukaan. Talvikuukausina (marras-maaliskuu) hinta on korkeampi, muulloin edullisempi. Kausisähkö heijastaa sähkön tuotantokustannusten kausivaihtelua ja sopii niille, jotka haluavat ennustettavuutta ilman tuntikohtaista vaihtelua.',
            'Hybrid' => 'Joustosähkö eli hybridisähkö yhdistää kiinteähintaisen sähkösopimuksen ennustettavuuden ja pörssisähkön edut. Joustosähkösopimuksessa osa hinnasta on kiinteä ja osa seuraa sähkön markkinahintaa. Tämä tarjoaa suojaa suurilta hintapiikeiltä, mutta mahdollistaa säästöt sähkön ollessa edullista. Vertaile hybridisähkösopimuksia ja löydä sopimus, joka sopii kulutukseesi.',
            'GeneralElectricity' => 'Yleissähkössä sama kilowattituntihinta koskee kaikkia vuorokaudenaikoja: erillistä päivä- ja yöhintaa ei ole. Tämä ei takaa samaa hintaa koko vuodeksi. Hinta voi vaihtua sovitun hintajakson päättyessä tai toistaiseksi voimassa olevassa sopimuksessa myyjän ilmoituksella ehtojen mukaisesti. Vertaile yleissähkösopimusten hintoja, kuukausimaksuja ja ehtoja.',
            'ConsumptionEffect' => 'Kulutusvaikutuksellisessa sähkösopimuksessa energian perushinta on kiinteä, mutta lopulliseen hintaan lisätään pieni kulutusvaikutus sen mukaan, miten oma kulutuksesi ajoittuu pörssisähkön hintoihin nähden. Jos kulutuksesi painottuu kalliisiin tunteihin, hinta nousee hieman; jos edullisiin, se laskee. Vaikutus on tyypillisesti muutaman sentin luokkaa kilowattitunnilta. Sopimustyyppi on kevyt yhdistelmä kiinteää hintaa ja pörssisähköä: ennustettavampi kuin pörssisähkö mutta ei täysin kiinteä. Sähköyhtiöt eivät useinkaan ilmoita kulutusvaikutuksen tarkkaa suuruutta etukäteen, koska se lasketaan toteutuneesta kulutuksestasi, joten Voltikka vertailee näitä sopimuksia perushinnan ja kuukausimaksun perusteella. Jos haluat sopimuksen ilman kulutusvaikutusta, vertaile kiinteähintaisia sähkösopimuksia ja tarkista niiden hinnanmuutosehdot.',
            default => 'Vertaile sähkösopimuksia ja löydä edullisin vaihtoehto.',
        };
    }

    /**
     * Get detailed intro text for consumption level pages.
     */
    protected function getConsumptionLevelIntroText(string $consumptionLevel): string
    {
        return match ($consumptionLevel) {
            '2000' => 'Vertaile sähkösopimuksia 2 000 kWh vuosikulutukselle. Tämä kulutustaso on tyypillinen pienelle yksiölle tai yhden hengen kerrostaloasunnolle. Löydä edullisin sähkösopimus vertailemalla hintoja ja sopimusehtoja.',
            '5000' => 'Vertaile sähkösopimuksia 5 000 kWh vuosikulutukselle. Tämä kulutustaso on tyypillinen 2–4 hengen kerrostaloasunnolle tai pienelle omakotitalolle ilman sähkölämmitystä. Vertaile hintoja ja löydä paras sopimus.',
            '10000' => 'Vertaile sähkösopimuksia 10 000 kWh vuosikulutukselle. Tämä kulutustaso on tyypillinen rivitalolle tai omakotitalolle, jossa on ilmalämpöpumppu tai muu tukimuotoinen lämmitys. Kilpailuta sopimukset ja säästä sähkölaskussa.',
            '18000' => 'Vertaile sähkösopimuksia 18 000 kWh vuosikulutukselle. Tämä kulutustaso on tyypillinen sähkölämmitteiselle omakotitalolle. Vertaile hintoja ja löydä edullisin sähkösopimus – suurella kulutuksella pienikin hintaero tuo merkittävät säästöt.',
            '20000' => 'Vertaile sähkösopimuksia 20 000 kWh vuosikulutukselle. Tämä kulutustaso on tyypillinen sähkölämmitteiselle omakotitalolle. Suurella kulutuksella pienikin ero kilowattituntihinnassa vaikuttaa merkittävästi vuosikustannuksiin.',
            default => 'Vertaile sähkösopimuksia kulutuksesi mukaan ja löydä edullisin vaihtoehto.',
        };
    }

    /**
     * Get city data with proper Finnish name and locative form.
     */
    protected function getCityData(string $slug): array
    {
        if (array_key_exists($slug, $this->cityDataCache)) {
            return $this->cityDataCache[$slug];
        }

        // Look up municipality from database
        $municipality = $this->getMunicipality($slug);

        if ($municipality) {
            return $this->cityDataCache[$slug] = [
                'name' => $municipality->name,
                'locative' => $municipality->name_locative,
                'genitive' => $municipality->name_genitive,
                'municipality' => $municipality,
            ];
        }

        abort(404);
    }

    /**
     * Get the municipality for the current city slug.
     */
    protected function getMunicipality(string $slug): ?Municipality
    {
        if (! $this->municipalityLoaded || $this->municipalityLoadedSlug !== $slug) {
            $this->municipality = Municipality::where('slug', $slug)->first();
            $this->municipalityLoaded = true;
            $this->municipalityLoadedSlug = $slug;
        }

        return $this->municipality;
    }

    /**
     * Get the municipality property for the view.
     */
    public function getMunicipalityProperty(): ?Municipality
    {
        if (! $this->city) {
            return null;
        }

        return $this->getMunicipality($this->city);
    }

    /**
     * Get local contracts for the current city.
     * Returns array with local_companies, regional_contracts, and has_content keys.
     */
    public function getLocalContractsDataProperty(): array
    {
        if ($this->localContractsDataCache !== null) {
            return $this->localContractsDataCache;
        }

        $municipality = $this->city ? $this->getMunicipality($this->city) : null;
        if (! $municipality) {
            return $this->localContractsDataCache = [
                'local_companies' => collect(),
                'regional_contracts' => collect(),
                'has_content' => false,
                'excluded_ids' => [],
            ];
        }

        $service = app(LocalContractsService::class);
        $data = $service->getLocalContracts($municipality, $this->consumption, $this->postcodeFilter);

        // Collect IDs to exclude from main listing
        $excludedIds = $data['local_companies']->pluck('id')
            ->merge($data['regional_contracts']->pluck('id'))
            ->unique()
            ->toArray();

        return $this->localContractsDataCache = [
            'local_companies' => $data['local_companies'],
            'regional_contracts' => $data['regional_contracts'],
            'has_content' => $data['has_content'],
            'excluded_ids' => $excludedIds,
        ];
    }

    protected function invalidatePostcodeListingState(): void
    {
        parent::invalidatePostcodeListingState();
        $this->localContractsDataCache = null;
    }

    protected function fixedDurationMonths(): ?int
    {
        return match ($this->fixedTimeRange) {
            'Fixed6' => 6,
            'Fixed12' => 12,
            'Fixed24' => 24,
            default => null,
        };
    }

    public function getRankedResultsHeadingProperty(): ?string
    {
        $months = $this->fixedDurationMonths();

        return $months !== null ? "Halvin {$months} kk sähkösopimus" : null;
    }

    /**
     * Check if we have any SEO filter active.
     */
    public function getHasSeoFilterProperty(): bool
    {
        return $this->housingType !== null
            || $this->energySource !== null
            || $this->pricingType !== null
            || $this->contractDuration !== null
            || $this->consumptionLevel !== null
            || $this->city !== null
            || $this->offerType !== null
            || $this->targetGroup !== null;
    }

    /**
     * Whether the calculator tab should be shown (hidden for business pages).
     */
    public function getShowCalculatorTabProperty(): bool
    {
        return $this->targetGroup !== 'Company';
    }

    /**
     * Whether this is a business page.
     */
    public function getIsBusinessPageProperty(): bool
    {
        return $this->targetGroup === 'Company';
    }

    /**
     * @return array{trend:?array<string,mixed>,forecast:?array<string,mixed>,has_items:bool}
     */
    public function getMarketInsightProperty(): array
    {
        if ($this->targetGroup === 'Company' || $this->housingType !== null || $this->energySource !== null || $this->consumptionLevel !== null) {
            return ['trend' => null, 'forecast' => null, 'has_items' => false];
        }

        return parent::getMarketInsightProperty();
    }

    protected function marketInsightSegmentKey(): ?string
    {
        if ($this->targetGroup === 'Company' || $this->housingType !== null || $this->energySource !== null) {
            return null;
        }

        if ($this instanceof CheapestContracts) {
            return 'aggregate';
        }

        if (($months = $this->fixedDurationMonths()) !== null) {
            return "fixed_term_{$months}";
        }

        if ($this->contractDuration === 'FixedTerm') {
            return 'fixed_term_12';
        }

        if ($this->contractDuration === 'OpenEnded') {
            return 'open_ended';
        }

        return match ($this->pricingType) {
            'Spot' => 'spot',
            'Quarterly' => 'quarterly',
            'Hybrid' => 'hybrid',
            'FixedPrice' => 'fixed_term_12',
            null => $this->consumptionLevel !== null ? null : 'aggregate',
            default => 'aggregate',
        };
    }

    protected function marketInsightIncludesForecast(): bool
    {
        return $this->targetGroup !== 'Company'
            && $this->housingType === null
            && $this->energySource === null
            && ($this->contractDuration === 'FixedTerm' || $this->pricingType === 'FixedPrice');
    }

    protected function marketInsightForecastDuration(): ?int
    {
        return $this->fixedDurationMonths();
    }

    /**
     * Get aggregated energy source statistics for the current contracts.
     */
    public function getEnergySourceStatsProperty(): array
    {
        if (! $this->energySource) {
            return [];
        }

        $contracts = $this->contracts;
        $totalContracts = $contracts->count();

        if ($totalContracts === 0) {
            return [];
        }

        $stats = [
            'total_contracts' => $totalContracts,
            'avg_renewable' => 0,
            'avg_wind' => 0,
            'avg_solar' => 0,
            'avg_hydro' => 0,
            'avg_nuclear' => 0,
            'fully_renewable_count' => 0,
            'fossil_free_count' => 0,
        ];

        $sumRenewable = 0;
        $sumWind = 0;
        $sumSolar = 0;
        $sumHydro = 0;
        $sumNuclear = 0;

        foreach ($contracts as $contract) {
            $source = $contract->electricitySource;
            if ($source) {
                $sumRenewable += $source->renewable_total ?? 0;
                $sumWind += $source->renewable_wind ?? 0;
                $sumSolar += $source->renewable_solar ?? 0;
                $sumHydro += $source->renewable_hydro ?? 0;
                $sumNuclear += $source->nuclear_total ?? 0;

                if ($source->isFullyRenewable()) {
                    $stats['fully_renewable_count']++;
                }
                if ($source->isFossilFree()) {
                    $stats['fossil_free_count']++;
                }
            }
        }

        $stats['avg_renewable'] = round($sumRenewable / $totalContracts, 1);
        $stats['avg_wind'] = round($sumWind / $totalContracts, 1);
        $stats['avg_solar'] = round($sumSolar / $totalContracts, 1);
        $stats['avg_hydro'] = round($sumHydro / $totalContracts, 1);
        $stats['avg_nuclear'] = round($sumNuclear / $totalContracts, 1);

        return $stats;
    }

    /**
     * Get environmental impact description for energy source.
     */
    public function getEnvironmentalInfoProperty(): ?string
    {
        if (! $this->energySource) {
            return null;
        }

        return match ($this->energySource) {
            'tuulisahko' => 'Tuulivoima on yksi vähäpäästöisimmistä sähköntuotantomuodoista. Tuulivoimalan elinkaaren aikaiset CO₂-päästöt ovat noin 7-15 g/kWh, kun fossiilisilla polttoaineilla tuotetun sähkön päästöt ovat 400-1000 g/kWh. Valitsemalla tuulisähkön vähennät merkittävästi hiilijalanjälkeäsi.',
            'aurinkosahko' => 'Aurinkosähkön tuotannon elinkaaren aikaiset CO₂-päästöt ovat noin 20-50 g/kWh, mikä on murto-osa fossiilisiin polttoaineisiin verrattuna. Aurinkopaneelit eivät tuota käytön aikana päästöjä, melua tai jätettä. Aurinkosähkö on erityisen puhdas vaihtoehto.',
            'vihrea-sahko' => 'Vihreä sähkö tuotetaan ilman merkittäviä hiilidioksidipäästöjä. Uusiutuvien energialähteiden keskimääräiset elinkaaren päästöt ovat alle 50 g/kWh, kun fossiilisten polttoaineiden päästöt ovat moninkertaiset. Vihreän sähkön valinta on tehokas tapa pienentää kotitaloutesi ilmastovaikutusta.',
            'fossiiliton' => 'Fossiiliton sähkö tuotetaan ilman fossiilisia polttoaineita. Ydinvoiman ja uusiutuvien energialähteiden yhdistelmä tarjoaa luotettavan ja päästöttömän sähköntuotannon. Fossiilittoman sähkön valinta vähentää merkittävästi kotitaloutesi hiilijalanjälkeä.',
            'uusiutuva-sahko' => 'Uusiutuva sähkö tuotetaan luonnonvaroista, jotka uusiutuvat jatkuvasti. Tuuli-, aurinko- ja vesivoiman elinkaaren aikaiset CO₂-päästöt ovat murto-osa fossiilisiin polttoaineisiin verrattuna. Uusiutuvan sähkön valinta tukee kestävää energiantuotantoa.',
            'ydinvoima' => 'Ydinvoima on yksi vähäpäästöisimmistä sähköntuotantomuodoista. Ydinvoimalan elinkaaren aikaiset CO₂-päästöt ovat noin 5-15 g/kWh. Ydinvoima tuottaa sähköä tasaisesti ympäri vuoden ja on merkittävä osa Suomen päästötöntä energiapalettia.',
            default => null,
        };
    }

    /**
     * Get city-specific information.
     */
    public function getCityInfoProperty(): ?array
    {
        if (! $this->city) {
            return null;
        }

        $cityData = $this->getCityData($this->city);
        $contracts = $this->contracts;

        // Get unique providers
        $providers = $contracts->pluck('company_name')->unique();

        return [
            'name' => $cityData['name'],
            'locative' => $cityData['locative'],
            'contracts_count' => $contracts->count(),
            'providers_count' => $providers->count(),
            'providers' => $providers->values()->toArray(),
        ];
    }

    public function render()
    {
        $this->enableBackButtonCache();
        $data = $this->seoContractsViewData();

        // The hero art, its tone and the results glyph follow the page and the season at
        // render time; they are not part of the prepared (cached) view data, so a season
        // change never serves a stale tone and old cache entries never miss a key.
        $heroArt = $this->heroArt();

        return view('livewire.seo-contracts-list', $data['view'] + [
            'heroArt' => $heroArt,
            'resultsGlyph' => $this->resultsGlyph(),
            'defaultSupplyCard' => $this->defaultSupplyCard(),
        ])
            ->layout('layouts.app', $data['layout'] + ['heroTone' => Season::heroTone($heroArt), 'ogArt' => $heroArt])
            ->response(function ($response) {
                app(SetPublicCacheHeaders::class)->applyCacheHeaders($response);
            });
    }

    /**
     * Default-supply card of a city page (VOL-77, /postinumerolotto), or null when no verified
     * network area covers the municipality. `whole`: one network area covers it; `split`: the
     * candidate areas (two areas claim it whole, or an area covers only part of it), so the
     * answer depends on the address. Built in render() from the frozen repo data, outside the
     * prepared view-data cache and outside Livewire state, so it follows this request's city.
     * The view shows it on page 1 only.
     *
     * @return array{status: string, rows: list<array<string, mixed>>, reference_date: string, comparator_checked_on: ?string}|null
     */
    protected function defaultSupplyCard(): ?array
    {
        $municipality = $this->city !== null ? $this->getMunicipality($this->city) : null;
        if ($municipality === null) {
            return null;
        }

        $areas = app(DefaultSupplyAreas::class);
        $match = $areas->forMunicipality((string) $municipality->code);
        $rows = [...$match['whole'], ...$match['partial']];
        if ($rows === []) {
            return null;
        }

        return [
            'status' => count($match['whole']) === 1 && $match['partial'] === [] ? 'whole' : 'split',
            'rows' => $rows,
            'reference_date' => $areas->referenceDate(),
            'comparator_checked_on' => $areas->comparatorCheckedOn(),
        ];
    }

    /**
     * Municipality slugs with their own recognisable city plate (`hero-city-<slug>`).
     * Every other city page uses the general Finnish town plate `hero-city`.
     */
    private const CITY_HERO_SLUGS = ['helsinki', 'tampere', 'turku', 'oulu'];

    /**
     * Painted hero of this listing (Paper page "Pages · group E"). The four largest cities
     * have their own plate with their landmarks; other city pages share the general town
     * plate; /porssisahko has the river-ice plate. All of them have the fox painted into the
     * plate. Every other listing keeps the village listing hero.
     */
    protected function heroArt(): string
    {
        if ($this->city !== null) {
            return in_array($this->city, self::CITY_HERO_SLUGS, true) ? 'hero-city-'.$this->city : 'hero-city';
        }

        return $this->pricingType === 'Spot' ? 'hero-porssisahko' : 'listing-hero';
    }

    /**
     * The large category glyph beside the results count on a pricing-type page whose
     * contracts all belong to one PricingBucket (Paper 3PD-0). Null elsewhere: time-of-use,
     * seasonal, general and Hybrid pages can list contracts of more than one bucket.
     */
    protected function resultsGlyph(): ?string
    {
        return match ($this->pricingType) {
            'Spot' => 'porssisahko',
            'Quarterly' => 'paivittyva',
            'ConsumptionEffect' => 'kulutusvaikutus',
            'FixedPrice' => 'kiintea',
            default => null,
        };
    }

    /**
     * @return array{view: array<string, mixed>, layout: array<string, mixed>}
     */
    protected function seoContractsViewData(): array
    {
        $this->normalizePageProperty();

        if (! $this->isDefaultSeoListingCacheable()) {
            return $this->buildSeoContractsViewData();
        }

        return $this->rememberDefaultListingViewData(
            $this->seoContractsViewDataCacheKey(),
            fn () => $this->buildSeoContractsViewData(),
        );
    }

    /**
     * @return array{view: array<string, mixed>, layout: array<string, mixed>}
     */
    protected function buildSeoContractsViewData(): array
    {
        $contracts = $this->contracts;
        $this->abortIfPageIsOutOfRange($contracts);
        $seoData = $this->seoData;

        $view = [
            'contracts' => $contracts,
            'postcodeSuggestions' => $this->postcodeSuggestions,
            'seoData' => $seoData,
            'pageHeading' => $this->pageHeading,
            'seoIntroText' => $this->seoIntroText,
            'hasSeoFilter' => $this->hasSeoFilter,
            'energySourceStats' => $this->energySourceStats,
            'environmentalInfo' => $this->environmentalInfo,
            'isEnergySourcePage' => $this->energySource !== null,
            'isPricingTypePage' => $this->pricingType !== null,
            'isContractDurationPage' => $this->contractDuration !== null,
            'isCityPage' => $this->city !== null,
            'cityInfo' => $this->cityInfo,
            'citySlug' => $this->city,
            'municipality' => $this->city ? $this->getMunicipality($this->city) : null,
            'localContractsData' => $this->localContractsData,
            'basePath' => $this->basePath,
            'showCalculatorTab' => $this->showCalculatorTab,
            'isBusinessPage' => $this->isBusinessPage,
            'marketInsight' => $this->marketInsight,
            'rankedResultsHeading' => $this->rankedResultsHeading,
        ];

        if ($this->isFixedTermSeoGuideTarget() && $contracts->currentPage() === 1) {
            $view['fixedTermComparison'] = $this->personalizedFixedTermComparison();
            $view['fixedTermMechanismSummary'] = $this->isBillModeActive()
                ? null
                : $this->fixedTermMechanismSummary;
            $view['fixedTermMarketDirection'] = $this->fixedTermMarketDirection();
        }

        return [
            'view' => $view,
            'layout' => [
                'title' => $seoData['title'],
                'metaDescription' => $seoData['description'],
                'canonical' => $seoData['canonical'],
                'prevUrl' => $this->prevUrl,
                'nextUrl' => $this->nextUrl,
                'robots' => $this->city !== null && $contracts->currentPage() > 1
                    ? 'noindex,follow'
                    : null,
            ],
        ];
    }

    private function isFixedTermSeoGuideTarget(): bool
    {
        return $this->contractDuration === 'FixedTerm'
            && in_array($this->fixedTimeRange, [null, 'Fixed6', 'Fixed12', 'Fixed24'], true)
            && $this->housingType === null
            && $this->energySource === null
            && $this->city === null
            && $this->pricingType === null
            && $this->offerType === null
            && $this->targetGroup === null
            && $this->consumptionLevel === null;
    }

    /**
     * Add visitor-specific differences without changing the shared cached source.
     *
     * @return array<string, mixed>|array{}
     */
    private function personalizedFixedTermComparison(): array
    {
        if ($this->isBillModeActive()) {
            return [];
        }

        $comparison = app(ContractMarketInsightService::class)->fixedTermComparison();
        if ($comparison === []) {
            return [];
        }

        $baselineDuration = $this->fixedDurationMonths() ?? 12;
        $baseline = collect($comparison['rows'])->firstWhere('duration_months', $baselineDuration);
        if (! is_array($baseline)) {
            return [];
        }

        $consumption = $this->selectedConsumptionValue();
        $baselineMedian = (float) $baseline['median'];
        $comparison['baseline_duration_months'] = $baselineDuration;
        $comparison['selected_consumption_kwh'] = $consumption;
        $comparison['rows'] = array_map(
            static function (array $row) use ($baselineMedian, $consumption): array {
                $difference = (float) $row['median'] - $baselineMedian;
                $row['difference_cents_per_kwh'] = $difference;
                $row['annual_energy_cost_difference_eur'] = $difference * $consumption / 100;

                return $row;
            },
            $comparison['rows'],
        );

        return $comparison;
    }

    /**
     * @param  Collection<int, ElectricityContract>  $sorted
     * @return array<string, mixed>|null
     */
    private function buildFixedTermMechanismSummary(Collection $sorted): ?array
    {
        if ($sorted->isEmpty()) {
            return null;
        }

        $resolver = app(PricingCategoryResolver::class);
        $categories = [
            PricingCategory::Fixed->value => [
                'category' => PricingCategory::Fixed->value,
                'label' => PricingCategory::Fixed->label(),
                'count' => 0,
                'lowest_annual_comparison_eur' => null,
                'monthly_equivalent_eur' => null,
            ],
            PricingCategory::ConsumptionEffect->value => [
                'category' => PricingCategory::ConsumptionEffect->value,
                'label' => PricingCategory::ConsumptionEffect->label(),
                'count' => 0,
                'lowest_annual_comparison_eur' => null,
                'monthly_equivalent_eur' => null,
            ],
            PricingCategory::Market->value => [
                'category' => PricingCategory::Market->value,
                'label' => PricingCategory::Market->label(),
                'count' => 0,
                'lowest_annual_comparison_eur' => null,
                'monthly_equivalent_eur' => null,
            ],
        ];

        foreach ($sorted as $contract) {
            $category = $resolver->resolve($contract)->category;
            $categories[$category->value]['count']++;

            if (! is_array($contract->calculated_cost)) {
                continue;
            }

            try {
                $pricing = ContractPricingViewData::fromArray($contract->calculated_cost);
            } catch (\InvalidArgumentException) {
                continue;
            }

            $total = $pricing->total();
            if ($total === null || ! is_finite($total)
                || ($categories[$category->value]['lowest_annual_comparison_eur'] !== null
                    && $total >= $categories[$category->value]['lowest_annual_comparison_eur'])
            ) {
                continue;
            }

            $monthly = $pricing->averageMonthlyCost();
            $categories[$category->value]['lowest_annual_comparison_eur'] = $total;
            $categories[$category->value]['monthly_equivalent_eur'] =
                $monthly !== null && is_finite($monthly) ? $monthly : null;
        }

        $cheapestCategory = $resolver->resolve($sorted->first())->category;

        return [
            'selected_consumption_kwh' => $this->selectedConsumptionValue(),
            'cheapest_category' => $cheapestCategory->value,
            'cheapest_category_label' => $cheapestCategory->label(),
            'groups' => array_values($categories),
        ];
    }

    /**
     * @return array<string, mixed>|array{}
     */
    private function fixedTermMarketDirection(): array
    {
        if ($this->isBillModeActive()) {
            return [];
        }

        $duration = $this->fixedDurationMonths() ?? 12;
        $consumption = $this->selectedConsumptionValue();
        $insight = app(ContractMarketInsightService::class)->insight(
            "fixed_term_{$duration}",
            $consumption,
            true,
            $duration,
        );
        $trend = $insight['trend'];
        $forecast = $insight['forecast'];

        if ($trend === null && $forecast === null) {
            return [];
        }

        if ($forecast !== null) {
            $forecast['annual_energy_rate_change_eur'] =
                (float) $forecast['expected_change_cents_per_kwh'] * $consumption / 100;
        }

        return [
            'duration_months' => $duration,
            'selected_consumption_kwh' => $consumption,
            'trend' => $trend,
            'forecast' => $forecast,
        ];
    }

    protected function isDefaultSeoListingCacheable(): bool
    {
        return $this->isDefaultListingCacheable()
            && $this->postcodeSearch === ''
            // City pages are numerous long-tail URLs and include local/regional
            // sections. Avoid writing large serialized page payloads to the DB
            // cache on crawler-triggered cold renders; shared metric caches still
            // keep the expensive contract-cost work off the request path.
            && $this->city === null;
    }

    protected function marketInsightCacheVersion(): ?string
    {
        if ($this->targetGroup === 'Company' || $this->housingType !== null || $this->energySource !== null || $this->consumptionLevel !== null) {
            return null;
        }

        return app(ContractMarketInsightService::class)->fingerprint();
    }

    protected function seoContractsViewDataCacheKey(): string
    {
        return 'seo-contracts-list:view-data:v10:'.md5(json_encode([
            'class' => static::class,
            'base_path' => $this->basePath,
            'housing_type' => $this->housingType,
            'energy_source' => $this->energySource,
            'city' => $this->city,
            'pricing_type' => $this->pricingType,
            'offer_type' => $this->offerType,
            'target_group' => $this->targetGroup,
            'contract_duration' => $this->contractDuration,
            'fixed_time_range' => $this->fixedTimeRange,
            'consumption_level' => $this->consumptionLevel,
            'page' => $this->page,
            'consumption' => $this->selectedConsumptionValue(),
            'version' => app(ContractPageCacheVersion::class)->hash(),
            'market_insight_version' => $this->marketInsightCacheVersion(),
            'forecast_model' => config('price_forecasting.fixed_term.model_version'),
            'forecast_horizon' => config('price_forecasting.fixed_term.default_horizon_days'),
        ]));
    }
}
