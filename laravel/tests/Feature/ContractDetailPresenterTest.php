<?php

namespace Tests\Feature;

use App\Livewire\ContractDetail;
use App\Models\Company;
use App\Models\ElectricityContract;
use App\Models\ElectricityFuturesEodPrice;
use App\Models\SpotPriceAverage;
use App\Services\CanonicalPricing\Enums\AllowanceCadence;
use App\Services\CanonicalPricing\Enums\BoundaryKind;
use App\Services\CanonicalPricing\Enums\CalculationStatus;
use App\Services\CanonicalPricing\Enums\ComponentType;
use App\Services\CanonicalPricing\Enums\ComponentUnit;
use App\Services\CanonicalPricing\Enums\MisleadingState;
use App\Services\CanonicalPricing\Enums\PhaseKind;
use App\Services\CanonicalPricing\Enums\PriceRole;
use App\Services\CompanyListCacheService;
use App\Services\ContractListCacheService;
use App\Services\ContractPricing\ContractMetricSet;
use App\Services\ContractPricing\ContractPricingViewData;
use Carbon\Carbon;
use Database\Factories\Support\CanonicalPricingFixture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The contract detail page is the third consumer of ContractCard\ContractCardPresenter.
 *
 * It became one because the page had drifted BELOW the honesty of the listing card that
 * links to it: a Hybrid showed "Energiahinta 0,00 c/kWh" with no consumption-effect row, a
 * Spot contract's flat promotional price was labelled "Marginaali", a null margin printed
 * the bare market average as if it were the contract's energy price, a consumption cap
 * warned on the card and nowhere on the page, and one contract's page had no call to action
 * at all. Every assertion here is one of those defects.
 */
class ContractDetailPresenterTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->company = Company::create([
            'name' => 'Testi Energia Oy',
            'name_slug' => 'testi-energia-oy',
            'company_url' => 'https://testienergia.fi',
        ]);

        SpotPriceAverage::create([
            'region' => 'FI',
            'period_type' => SpotPriceAverage::PERIOD_ROLLING_365D,
            'period_start' => now()->subDays(365),
            'period_end' => now(),
            'avg_price_with_tax' => 7.77,
            'avg_price_without_tax' => 6.19,
            'day_avg_with_tax' => 7.77,
            'night_avg_with_tax' => 5.89,
            'hours_count' => 8760,
        ]);
    }

    public function test_hero_rank_note_keeps_the_retained_rank_consumption_date(): void
    {
        $this->travelTo(Carbon::parse('2026-07-25 12:00:00', 'Europe/Helsinki'));
        $contract = $this->contract('retained-rank-date');
        $marketCache = app(ContractListCacheService::class);
        $this->warmPrices();
        $retained = $marketCache->getCachedMetrics(10000)->toArray();

        $this->travelTo(Carbon::parse('2026-07-26 12:00:00', 'Europe/Helsinki'));
        $marketCache->getCachedMetrics(5000);
        $component = new ContractDetail;
        $component->mount($contract->id);
        $component->consumption = 11000;

        $this->assertSame('Sijoitus laskettu 25.7.2026.', $component->heroVerdict['note']);
        $this->assertSame($retained, $marketCache->getCachedMetrics(10000)->toArray());
        $this->get('/sahkosopimus/sopimus/'.$contract->id.'?kulutus=10000')
            ->assertOk()
            ->assertSee('Sijoitus laskettu 25.7.2026.')
            ->assertDontSee('Sijoitus laskettu 26.7.2026.');
        // A custom consumption prices this contract on GET; the rank keeps the retained
        // nearest-preset date (user decision 2026-12-02).
        $this->get('/sahkosopimus/sopimus/'.$contract->id.'?kulutus=11000')
            ->assertOk()
            ->assertDontSee('Vuosihinta ei ole vielä saatavilla tällä kulutuksella')
            ->assertSee('Sijoitus laskettu 25.7.2026.')
            ->assertDontSee('0,00 €/kk');
    }

    public function test_cost_faq_states_the_vat_basis_of_the_target_group(): void
    {
        $household = $this->contract('faq-vat-household');
        $company = $this->contract('faq-vat-company', ['target_group' => 'Company']);
        $this->warmPrices();

        $answer = fn (ElectricityContract $contract): string => collect(
            Livewire::test(ContractDetail::class, ['contractId' => $contract->id])->instance()->faqItems
        )->firstWhere('id', 'faq-hinta')['answer'];

        $this->assertStringContainsString('sisältää arvonlisäveron 25,5 %', $answer($household));
        $this->assertStringContainsString('ilman arvonlisäveroa', $answer($company));
        $this->assertStringNotContainsString('25,5 %', $answer($company));
    }

    public static function rankCalculationDates(): array
    {
        return [
            'Helsinki date differs from UTC' => ['2026-07-24T22:30:00+00:00', 'Sijoitus laskettu 25.7.2026.'],
            'missing date' => [null, ''],
        ];
    }

    #[DataProvider('rankCalculationDates')]
    public function test_hero_rank_note_uses_helsinki_or_omits_an_unavailable_date(?string $calculatedAt, string $expected): void
    {
        $contract = $this->contract('rank-date');
        $this->warmPrices();
        // The rank date comes from the snapped 10 000 kWh set of the page's metrics batch.
        $realCache = app(ContractListCacheService::class);
        $marketCache = \Mockery::mock($realCache);
        $marketCache->shouldReceive('getCachedMetricsForConsumptions')
            ->andReturnUsing(function (array $levels) use ($realCache, $calculatedAt): array {
                $sets = $realCache->getCachedMetricsForConsumptions($levels);
                $payload = $sets[10000]->toArray();
                $payload['calculated_at'] = $calculatedAt;
                $sets[10000] = ContractMetricSet::fromArray($payload);

                return $sets;
            });
        $this->instance(ContractListCacheService::class, $marketCache);
        $component = new ContractDetail;
        $component->mount($contract->id);
        $component->consumption = 11000;

        $this->assertSame($expected, $component->heroVerdict['note']);
    }

    public static function tablePricingModes(): array
    {
        return [
            'canonical' => [true, 8.45, 4.90],
            'legacy' => [false, 7.2, 3.9],
        ];
    }

    #[DataProvider('tablePricingModes')]
    public function test_reference_table_tiers_read_shared_warm_metrics(
        bool $canonical,
        float $energyPrice,
        float $monthlyFee,
    ): void {
        config(['canonical_pricing.enabled' => $canonical]);
        $contract = $this->contract('table-cache-policy', [
            ...CanonicalPricingFixture::fixedAttributes(),
            'contract_type' => 'FixedTerm',
            'fixed_time_range' => '24',
        ]);

        app()->forgetScopedInstances();
        $this->warmPrices();
        $marketCache = app(ContractListCacheService::class);
        $requested = [];
        $mock = \Mockery::mock($marketCache);
        $mock->shouldReceive('getCachedMetricsForConsumptions')->atLeast()->once()
            ->andReturnUsing(function (array $levels) use ($marketCache, &$requested): array {
                array_push($requested, ...$levels);

                return $marketCache->getCachedMetricsForConsumptions($levels);
            });
        $this->instance(ContractListCacheService::class, $mock);

        $response = $this->get('/sahkosopimus/sopimus/'.$contract->id);
        $response->assertOk()->assertSee('Arvioitu kustannus eri vuosikulutuksilla');
        $this->assertSame([], array_diff([2000, 5000, 10000, 18000], $requested));

        foreach ([2000, 5000, 10000, 18000] as $consumption) {
            $response->assertSee(number_format($consumption, 0, ',', ' '))
                ->assertSee(number_format($consumption * $energyPrice / 100 + 12 * $monthlyFee, 0, ',', ' '));
        }

        // All reference tiers share cached metrics, regardless of the selected tier.
        $requested = [];
        $mock = \Mockery::mock($marketCache);
        $mock->shouldReceive('getCachedMetricsForConsumptions')->atLeast()->once()
            ->andReturnUsing(function (array $levels) use ($marketCache, &$requested): array {
                array_push($requested, ...$levels);

                return $marketCache->getCachedMetricsForConsumptions($levels);
            });
        $this->instance(ContractListCacheService::class, $mock);
        $component = new ContractDetail;
        $component->mount($contract->id);
        $component->consumption = 10000;
        $rows = $component->getConsumptionCostTableProperty();
        $this->assertSame([2000, 5000, 10000, 18000], array_column($rows, 'consumption'));
        $this->assertSame([], array_diff([2000, 5000, 10000, 18000], $requested));

        $pricing = new \ReflectionMethod(ContractDetail::class, 'pricingViewDataFor');
        foreach ($rows as $row) {
            $this->assertEqualsWithDelta(
                $row['consumption'] * $energyPrice / 100 + 12 * $monthlyFee,
                $row['total_cost'],
                0.01,
            );
            $this->assertSame(
                $pricing->invoke($component, $row['consumption']),
                $pricing->invoke($component, $row['consumption']),
            );
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, float>  $components
     * @param  list<array<string, mixed>>  $additionalComponents
     */
    private function contract(
        string $id,
        array $attributes = [],
        array $components = ['General' => 7.2, 'Monthly' => 3.9],
        array $additionalComponents = [],
    ): ElectricityContract {
        $relationalComponents = [];

        foreach ($components as $type => $price) {
            $relationalComponents[] = [
                'id' => $id.'-'.strtolower($type),
                'price_component_type' => $type,
                'price_date' => now()->format('Y-m-d'),
                'price' => $price,
                'payment_unit' => $type === 'Monthly' ? 'EUR/month' : 'c/kWh',
            ];
        }

        $factory = ElectricityContract::factory()
            ->forCompany($this->company)
            ->legacy()
            ->active();

        if ($relationalComponents !== [] || $additionalComponents !== []) {
            $factory = $factory->withRelationalPrices([
                ...$relationalComponents,
                ...$additionalComponents,
            ]);
        }

        return $factory->create([
            'id' => $id,
            'name' => 'Testisopimus '.$id,
            'contract_type' => 'OpenEnded',
            'pricing_model' => 'FixedPrice',
            'metering' => 'General',
            'target_group' => 'Household',
            'availability_is_national' => true,
            'order_link' => 'https://testienergia.fi/tilaa',
            ...$attributes,
        ]);
    }

    /**
     * @param  list<array{0: ComponentType, 1: float|null, 2?: ComponentUnit, 3?: float|null, 4?: PriceRole}>  $components
     * @return array<string, mixed>
     */
    private function phase(
        PhaseKind $kind,
        BoundaryKind $starts,
        BoundaryKind $ends,
        array $components,
        ?string $startsValue = null,
        ?string $endsValue = null,
    ): array {
        return CanonicalPricingFixture::phase(
            label: $kind->value,
            kind: $kind,
            starts: CanonicalPricingFixture::boundary($starts, $startsValue),
            ends: CanonicalPricingFixture::boundary($ends, $endsValue),
            components: array_map(
                fn (array $component): array => CanonicalPricingFixture::component(
                    type: $component[0],
                    amount: $component[1],
                    unit: $component[2] ?? ComponentUnit::CentsPerKwh,
                    priceRole: $component[4] ?? PriceRole::Current,
                    normalAmount: $component[3] ?? null,
                ),
                $components,
            ),
        );
    }

    /**
     * @param  list<array<string, mixed>>  $phases
     * @param  list<string>  $issueCodes
     * @return array<string, mixed>
     */
    private function canonicalAttributes(
        array $phases,
        CalculationStatus $status = CalculationStatus::Exact,
        ?array $recurringSchedule = null,
        ?array $consumptionEffect = null,
        MisleadingState $misleading = MisleadingState::NotDetected,
        string $structuredPricingStatus = 'complete',
        array $issueCodes = [],
    ): array {
        return CanonicalPricingFixture::attributes(
            phases: $phases,
            calculationStatus: $status,
            recurringSchedule: $recurringSchedule,
            consumptionEffect: $consumptionEffect,
            misleading: $misleading,
            structuredPricingStatus: $structuredPricingStatus,
            issueCodes: $issueCodes,
        );
    }

    // ------------------------------------------------------------------- category band

    public function test_the_page_states_the_same_pricing_category_as_the_card(): void
    {
        $fixed = $this->contract('band-fixed');
        $this->mountWithPrices('contract-detail', ['contractId' => $fixed->id])
            ->assertSee('Ennalta ilmoitettu energianhinta')
            // Redesign: the shared ledger category line, in the category colour token.
            ->assertSeeHtml('vk-cat-label text-cat-fixed');

        $spot = $this->contract('band-spot', ['pricing_model' => 'Spot'], ['General' => 0.45, 'Monthly' => 4.99]);
        $this->mountWithPrices('contract-detail', ['contractId' => $spot->id])
            ->assertSee('Hinta seuraa pörssin tuntihintaa')
            ->assertSeeHtml('vk-cat-label text-cat-spot');

        $hybrid = $this->contract('band-hybrid', ['pricing_model' => 'Hybrid'], ['General' => 6.1, 'Monthly' => 3.9]);
        $this->mountWithPrices('contract-detail', ['contractId' => $hybrid->id])
            ->assertSee('Kiinteä hinta + kulutusvaikutus')
            ->assertSeeHtml('vk-cat-label text-cat-usage');
    }

    // ------------------------------------------------------------------- receipt rows

    public function test_a_hybrid_states_its_consumption_effect_instead_of_a_zero_energy_price(): void
    {
        // The page used to print "Energiahinta 0,00 c/kWh" here, with no effect row at all.
        $contract = $this->contract('effect-contract', [
            'pricing_model' => 'Hybrid',
            ...$this->canonicalAttributes(
                phases: [],
                status: CalculationStatus::Unsupported,
                consumptionEffect: CanonicalPricingFixture::consumptionEffect(
                    appliesTo: 'base_contract',
                    cadence: 'none',
                    expectedCentsPerKwh: null,
                    typicalMinCentsPerKwh: null,
                    typicalMaxCentsPerKwh: null,
                    hardMinCentsPerKwh: null,
                    hardMaxCentsPerKwh: null,
                    uncapped: null,
                ),
            ),
        ], ['General' => 8.59, 'Monthly' => 0.0]);

        $this->mountWithPrices('contract-detail', ['contractId' => $contract->id])
            ->assertSee('Perushinta')
            ->assertSee('Kulutusvaikutus')
            ->assertSee('± käyttöajan mukaan');
    }

    public function test_a_spot_contract_labels_its_margin_and_its_market_baseline(): void
    {
        $contract = $this->contract('spot-contract', ['pricing_model' => 'Spot'], ['General' => 0.45, 'Monthly' => 4.99]);

        $this->mountWithPrices('contract-detail', ['contractId' => $contract->id])
            ->assertSee('Pörssin toteutunut päiväkeskiarvo 12 kk')
            ->assertSee('Marginaali')
            // The old block computed "Energiahinta (arvio) (spot + marginaali)" here.
            ->assertDontSee('spot + marginaali');
    }

    public function test_canonical_current_values_win_over_relational_values_on_all_detail_surfaces(): void
    {
        config(['canonical_pricing.enabled' => true]);

        $contract = $this->contract('canonical-conflict', $this->canonicalAttributes([
            $this->phase(PhaseKind::CurrentStructured, BoundaryKind::ContractStart, BoundaryKind::None, [
                [ComponentType::EnergyGeneral, 8.4],
                [ComponentType::MonthlyFee, 4.2, ComponentUnit::EurPerMonth],
            ]),
        ]), ['General' => 1.11, 'Monthly' => 0.55], [[
            'id' => 'canonical-conflict-general-old',
            'price_component_type' => 'General',
            'price_date' => now()->subMonth()->format('Y-m-d'),
            'price' => 2.22,
            'payment_unit' => 'c/kWh',
        ]]);

        $component = $this->mountWithPrices('contract-detail', ['contractId' => $contract->id])->instance();
        $receiptValues = array_map(fn ($line) => $line->value, $component->card->receiptLines);
        $offers = collect($component->productSchema['offers'] ?? [])->keyBy('name');

        $this->assertSame(['8,40', '8,40', '4,20'], $receiptValues);
        $this->assertStringContainsString('8,40 c/kWh', $component->pageTitle);
        $this->assertStringContainsString('maksaa nyt 8,40 c/kWh + 4,20 €/kk', $component->metaDescription);
        $this->assertSame(8.4, $offers['Energiahinta']['priceSpecification']['price']);
        $this->assertSame(4.2, $offers['Perusmaksu']['priceSpecification']['price']);

        // Historical surfaces remain the observed relational record.
        $this->assertSame(1.11, $component->priceHistory['General'][0]['price']);
        $this->assertContains(1.11, collect($component->contractHistory[0]['prices'])->pluck('price')->all());
    }

    public function test_canonical_missing_unit_value_is_omitted_instead_of_filled_from_relational_data(): void
    {
        config(['canonical_pricing.enabled' => true]);

        $contract = $this->contract('canonical-missing-unit', $this->canonicalAttributes([
            $this->phase(PhaseKind::CurrentStructured, BoundaryKind::ContractStart, BoundaryKind::None, [
                [ComponentType::MonthlyFee, 4.2, ComponentUnit::EurPerMonth],
            ]),
        ]), ['General' => 1.11, 'Monthly' => 0.55]);

        $component = $this->mountWithPrices('contract-detail', ['contractId' => $contract->id])->instance();
        $offers = collect($component->productSchema['offers'] ?? [])->keyBy('name');

        // A fee without an identifiable energy mechanism is unavailable, not free energy.
        $this->assertTrue($component->isPricingExcluded);
        $this->assertSame([], $component->card->receiptLines);
        $this->assertStringNotContainsString('1,11 c/kWh', $component->pageTitle);
        $this->assertStringNotContainsString('maksaa nyt 1,11 c/kWh', $component->metaDescription);
        $this->assertFalse($offers->has('Energiahinta'));
        $this->assertFalse($offers->has('Perusmaksu'));
    }

    public function test_a_canonical_package_labels_its_included_energy_and_excess_rate_without_an_ordinary_energy_price(): void
    {
        config(['canonical_pricing.enabled' => true]);

        $phase = CanonicalPricingFixture::packagePhase(
            label: PhaseKind::CurrentStructured->value,
            kind: PhaseKind::CurrentStructured,
            starts: CanonicalPricingFixture::boundary(BoundaryKind::ContractStart),
            ends: CanonicalPricingFixture::boundary(BoundaryKind::None),
            monthlyFeeEur: 21.0,
            includedKwh: 150.0,
            allowanceCadence: AllowanceCadence::Monthly,
            excessRateCentsPerKwh: 16.6,
        );
        $contract = $this->contract(
            'canonical-package',
            $this->canonicalAttributes([$phase]),
            ['General' => 1.11, 'Monthly' => 0.55],
        );

        $component = $this->mountWithPrices('contract-detail', ['contractId' => $contract->id])->instance();
        $offers = collect($component->productSchema['offers'] ?? [])->keyBy('name');
        $additional = collect($component->productSchema['additionalProperty'] ?? [])->keyBy('name');
        $mechanism = collect($component->faqItems)->firstWhere('id', 'faq-miten');

        $this->assertEqualsWithDelta(783.2, $component->calculatedCost['total_cost'], 0.001);
        $this->assertSame(
            ['Kuukausipaketti', 'Sisältää', 'Ylittävä kulutus'],
            array_map(fn ($line) => $line->label, $component->card->receiptLines),
        );
        $this->assertStringNotContainsString('16,60 c/kWh', $component->pageTitle);
        $this->assertStringNotContainsString('maksaa nyt 16,60 c/kWh', $component->metaDescription);
        $this->assertFalse($offers->has('Energiahinta'));
        $this->assertSame(16.6, $offers['Ylittävä kulutus']['priceSpecification']['price']);
        $this->assertSame(21.0, $offers['Perusmaksu']['priceSpecification']['price']);
        $this->assertSame(150.0, $additional['includedEnergyPerMonth']['value']);
        $this->assertStringContainsString('Kuukausimaksu 21,00 €/kk sisältää 150 kWh', $component->priceQualifier);
        $this->assertSame('Miten kuukausipaketin hinta muodostuu?', $mechanism['question']);
        $this->assertStringContainsString('ylittävä kulutus maksaa 16,60 c/kWh', $mechanism['answer']);
    }

    public function test_a_canonical_only_contract_emits_its_available_current_values(): void
    {
        config(['canonical_pricing.enabled' => true]);

        $contract = $this->contract('canonical-only', $this->canonicalAttributes([
            $this->phase(PhaseKind::CurrentStructured, BoundaryKind::ContractStart, BoundaryKind::None, [
                [ComponentType::EnergyGeneral, 7.35],
                [ComponentType::MonthlyFee, 3.25, ComponentUnit::EurPerMonth],
            ]),
        ]), []);

        $component = $this->mountWithPrices('contract-detail', ['contractId' => $contract->id])->instance();
        $offers = collect($component->productSchema['offers'] ?? [])->keyBy('name');

        $this->assertSame(['7,35', '7,35', '3,25'], array_map(fn ($line) => $line->value, $component->card->receiptLines));
        $this->assertStringContainsString('7,35 c/kWh', $component->pageTitle);
        $this->assertSame(7.35, $offers['Energiahinta']['priceSpecification']['price']);
        $this->assertSame(3.25, $offers['Perusmaksu']['priceSpecification']['price']);
    }

    public function test_an_excluded_contract_emits_no_current_unit_value_or_json_ld_offer(): void
    {
        config(['canonical_pricing.enabled' => true]);

        $contract = $this->contract('canonical-excluded', $this->canonicalAttributes(
            phases: [],
            status: CalculationStatus::Incomplete,
        ), [
            'General' => 1.11,
            'Monthly' => 0.55,
        ]);

        $component = $this->mountWithPrices('contract-detail', ['contractId' => $contract->id])->instance();

        $this->assertTrue($component->isPricingExcluded);
        $this->assertSame([], $component->card->receiptLines);
        $this->assertStringNotContainsString('1,11 c/kWh', $component->pageTitle);
        $this->assertStringNotContainsString('maksaa nyt 1,11 c/kWh', $component->metaDescription);
        $this->assertArrayNotHasKey('offers', $component->productSchema);
    }

    public function test_feature_off_detail_surfaces_keep_relational_current_values(): void
    {
        config(['canonical_pricing.enabled' => false]);

        $contract = $this->contract('legacy-current-value', $this->canonicalAttributes([
            $this->phase(PhaseKind::CurrentStructured, BoundaryKind::ContractStart, BoundaryKind::None, [
                [ComponentType::EnergyGeneral, 8.4],
                [ComponentType::MonthlyFee, 4.2, ComponentUnit::EurPerMonth],
            ]),
        ]), ['General' => 1.11, 'Monthly' => 0.55]);

        $component = $this->mountWithPrices('contract-detail', ['contractId' => $contract->id])->instance();
        $offers = collect($component->productSchema['offers'] ?? [])->keyBy('name');

        $this->assertSame(['1,11', '0,55'], array_map(fn ($line) => $line->value, $component->card->receiptLines));
        $this->assertStringContainsString('1,11 c/kWh', $component->pageTitle);
        $this->assertSame(1.11, $offers['Energiahinta']['priceSpecification']['price']);
    }

    public static function continuationCases(): array
    {
        return [[false], [true]];
    }

    #[DataProvider('continuationCases')]
    public function test_six_month_detail_copy_uses_the_real_term_benefit_not_the_annualized_saving(bool $publishedContinuation): void
    {
        $this->travelTo('2026-08-01 12:00:00');
        config(['canonical_pricing.enabled' => true]);

        $contract = $this->contract('canonical-six-month', array_merge(
            [
                'contract_type' => 'FixedTerm',
                'fixed_time_range' => 'Fixed6',
            ],
            $this->canonicalAttributes([
                $this->phase(
                    PhaseKind::Introductory,
                    BoundaryKind::ContractStart,
                    BoundaryKind::AfterMonths,
                    [
                        [ComponentType::EnergyGeneral, 7.0],
                        [ComponentType::MonthlyFee, 5.0, ComponentUnit::EurPerMonth, 10.0, PriceRole::Introductory],
                    ],
                    endsValue: '6',
                ),
            ]),
        ), ['General' => 1.11, 'Monthly' => 0.55]);

        if ($publishedContinuation) {
            $canonical = $contract->canonical_pricing;
            $canonical['phases'][] = $this->phase(
                PhaseKind::Normal, BoundaryKind::AfterMonths, BoundaryKind::None,
                [[ComponentType::EnergyGeneral, 9.0], [ComponentType::MonthlyFee, 10.0, ComponentUnit::EurPerMonth]],
                startsValue: '6',
            );
            $contract->update(['canonical_pricing' => $canonical]);
        }

        $component = $this->mountWithPrices('contract-detail', ['contractId' => $contract->id])->instance();
        $notes = implode(' ', $component->receiptNotes);
        $faq = json_encode($component->faqItems, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('sopimuskauden kustannus muunnettuna vuositasolle', $faq);
        $this->assertStringNotContainsString('loppuvuoden osuus', $faq);
        $this->assertStringNotContainsString('Myyjä ei ole julkaissut hintaa', $faq);
        $this->assertStringNotContainsString('jatkohinta ei tiedossa', json_encode($component->card, JSON_UNESCAPED_UNICODE));
        $this->assertStringContainsString('6 kk sopimus, vertailuhinta vuositasolla', json_encode($component->card, JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString('Hinta määräajan jälkeen', json_encode($component->contractTerms, JSON_UNESCAPED_UNICODE));
        $qualifier = (new \ReflectionMethod(ContractDetail::class, 'fixedPriceQualifier'))->invoke(
            $component, ContractPricingViewData::fromArray($component->calculatedCost), $contract,
        );
        $this->assertStringContainsString('sopimuskauden kustannus muunnettuna vuositasolle', $qualifier);
        $this->assertStringNotContainsString('myyjä ei ole kertonut', $qualifier);

        $this->mountWithPrices('contract-detail', ['contractId' => $contract->id])
            ->assertSee('Vuositasolle laskettu vertailuhinta')
            ->assertDontSee('Hinta seuraavalle 12 kuukaudelle');
        $this->assertSame(60.0, $component->calculatedCost['discount_savings_total']);
        $this->assertSame(30.0, $component->calculatedCost['contract_term']['discount_savings_total']);
        $this->assertStringContainsString('30 € 6 kuukauden sopimuskauden aikana', $notes);
        $this->assertStringNotContainsString('60 € ensimmäisenä vuonna', $notes);
    }

    public static function shortTermEnergyPrices(): array
    {
        return ['constant' => [6.0], 'known price change' => [8.0]];
    }

    #[DataProvider('shortTermEnergyPrices')]
    public function test_v4_short_term_qualifier_does_not_infer_a_constant_energy_price(float $laterPrice): void
    {
        $this->travelTo('2026-08-01 12:00:00');
        config(['canonical_pricing.enabled' => true]);

        $contract = $this->contract('v4-short-term-phases', [
            'contract_type' => 'FixedTerm',
            'fixed_time_range' => 'Fixed6',
            ...$this->canonicalAttributes([
                $this->phase(
                    PhaseKind::Introductory, BoundaryKind::ContractStart, BoundaryKind::AfterMonths,
                    [[ComponentType::EnergyGeneral, 6.0]], endsValue: '3',
                ),
                $this->phase(
                    PhaseKind::Normal, BoundaryKind::AfterMonths, BoundaryKind::AfterMonths,
                    [[ComponentType::EnergyGeneral, $laterPrice]], startsValue: '3', endsValue: '6',
                ),
            ]),
        ]);

        if ($laterPrice === 6.0) {
            $contract->update($this->canonicalAttributes([
                $this->phase(
                    PhaseKind::CurrentStructured, BoundaryKind::ContractStart, BoundaryKind::AfterMonths,
                    [[ComponentType::EnergyGeneral, 6.0]], endsValue: '6',
                ),
            ]));
        }

        $test = $this->mountWithPrices('contract-detail', ['contractId' => $contract->id]);
        $component = $test->instance();
        $pricing = ContractPricingViewData::fromArray($component->calculatedCost);
        $this->assertNull($pricing->energyRuleComparison());
        $this->assertSame(6, $pricing->termMonths());
        $this->assertSame('term_price_only', $component->calculatedCost['comparability']);
        $this->assertEqualsWithDelta(
            $component->calculatedCost['contract_term']['total_cost'] * 2,
            $component->calculatedCost['total_cost'],
            0.01,
        );
        $energyRows = array_values(array_filter(
            $component->card->receiptLines, fn ($line) => $line->unit === 'c/kWh',
        ));
        if ($laterPrice === 8.0) {
            $this->assertSame(['6,00', '8,00'], array_column($energyRows, 'value'));
            $this->assertSame(['Energia 31.10. asti', 'Energia 1.11. alkaen'], array_column($energyRows, 'label'));
            $this->assertSame([false, false], array_column($energyRows, 'soft'));
        } else {
            $this->assertSame(['6,00'], array_column($energyRows, 'value'));
        }
        $expected = 'Vertailuhinta perustuu ilmoitettuihin hintoihin 6 kuukauden sopimuskauden aikana.';
        $this->assertSame($expected, $component->priceQualifier);
        $this->assertStringNotContainsString('ei muutu', $component->priceQualifier);
        $this->assertNotNull($component->card->estimate);
        $withoutExplainer = (new \ReflectionMethod(ContractDetail::class, 'fixedPriceQualifier'))->invoke(
            $component, $pricing, $contract,
        );
        $this->assertSame($expected.' Vertailuhinta on sopimuskauden kustannus muunnettuna vuositasolle.', $withoutExplainer);
        $test->assertSee($expected)->assertSee('Vuositasolle laskettu vertailuhinta');
    }

    public static function longTermEnergyPrices(): array
    {
        return [
            'Fixed12 constant' => [12, 4.0],
            'Fixed12 known price change' => [12, 8.0],
            'Fixed24 constant' => [24, 4.0],
            'Fixed24 known price change' => [24, 8.0],
        ];
    }

    #[DataProvider('longTermEnergyPrices')]
    public function test_long_term_qualifier_does_not_infer_a_contract_wide_price_guarantee(int $months, float $laterPrice): void
    {
        $this->travelTo('2026-08-01 12:00:00');
        config(['canonical_pricing.enabled' => true]);

        $phases = $laterPrice === 4.0
            ? [$this->phase(
                PhaseKind::CurrentStructured, BoundaryKind::ContractStart, BoundaryKind::AfterMonths,
                [[ComponentType::EnergyGeneral, 4.0]], endsValue: (string) $months,
            )]
            : [
                $this->phase(
                    PhaseKind::Introductory, BoundaryKind::ContractStart, BoundaryKind::AfterMonths,
                    [[ComponentType::EnergyGeneral, 4.0]], endsValue: '3',
                ),
                $this->phase(
                    PhaseKind::Normal, BoundaryKind::AfterMonths, BoundaryKind::AfterMonths,
                    [[ComponentType::EnergyGeneral, $laterPrice]], startsValue: '3', endsValue: (string) $months,
                ),
            ];
        $contract = $this->contract('long-term-phases', [
            'contract_type' => 'FixedTerm',
            'fixed_time_range' => 'Fixed'.$months,
            ...$this->canonicalAttributes($phases),
        ]);
        $storedPricing = $contract->fresh()->canonical_pricing;
        $test = $this->mountWithPrices('contract-detail', ['contractId' => $contract->id]);
        $component = $test->instance();
        $payload = $component->calculatedCost;
        $this->assertNull(ContractPricingViewData::fromArray($payload)->energyRuleComparison());
        $energyRows = array_values(array_filter(
            $component->card->receiptLines, fn ($line) => $line->unit === 'c/kWh',
        ));
        $this->assertSame($laterPrice === 4.0 ? ['4,00'] : ['4,00', '8,00'], array_column($energyRows, 'value'));
        $this->assertSame(array_fill(0, count($energyRows), false), array_column($energyRows, 'soft'));
        $this->assertGreaterThan(0, $payload['total_cost']);
        $expected = 'Määräaikaisuus kertoo sopimuksen kestosta. Tarkista energian hinnat, hintajaksot ja hinnanmuutosehdot.';
        $this->assertSame($expected, $component->priceQualifier);
        $this->assertStringNotContainsString('ei muutu', $component->priceQualifier);
        $this->assertSame($payload, $component->calculatedCost);
        $this->assertSame($storedPricing, $contract->fresh()->canonical_pricing);
        $test->assertSee($expected);
    }

    public function test_fixed24_card_does_not_extend_the_first_year_price_over_a_later_known_change(): void
    {
        $this->travelTo('2026-08-01 12:00:00');
        config(['canonical_pricing.enabled' => true]);
        $contract = $this->contract('fixed24-second-year-change', [
            'contract_type' => 'FixedTerm',
            'fixed_time_range' => 'Fixed24',
            ...$this->canonicalAttributes([
                $this->phase(
                    PhaseKind::Introductory, BoundaryKind::ContractStart, BoundaryKind::AfterMonths,
                    [[ComponentType::EnergyGeneral, 6.0]], endsValue: '12',
                ),
                $this->phase(
                    PhaseKind::Normal, BoundaryKind::AfterMonths, BoundaryKind::AfterMonths,
                    [[ComponentType::EnergyGeneral, 8.0]], startsValue: '12', endsValue: '24',
                ),
            ]),
        ]);
        $storedPricing = $contract->fresh()->canonical_pricing;
        $test = $this->mountWithPrices('contract-detail', ['contractId' => $contract->id]);
        $component = $test->instance();
        $payload = $component->calculatedCost;
        $this->assertNull(ContractPricingViewData::fromArray($payload)->energyRuleComparison());
        $this->assertSame([6.0], array_column($payload['phase_breakdown'], 'energy_cents'));
        $this->assertEqualsWithDelta($component->consumption * 0.06, $payload['total_cost'], 0.01);
        $this->assertSame('Ennalta ilmoitettu energianhinta', $component->card->band->headline);
        $this->assertSame('Määräaikainen 24 kk', $component->card->band->detail);
        $this->assertSame($payload, $component->calculatedCost);
        $this->assertSame($storedPricing, $contract->fresh()->canonical_pricing);
        $this->assertStringNotContainsString('ei muutu', $component->card->band->headline.' '.$component->priceQualifier);
        $test->assertSee('Ennalta ilmoitettu energianhinta');
    }

    public function test_open_ended_qualifier_names_hourly_spot_prices_and_keeps_change_notice(): void
    {
        config(['canonical_pricing.enabled' => false]);
        $contract = $this->contract('open-ended-qualifier', [
            'contract_type' => 'OpenEnded',
            ...$this->canonicalAttributes([
                $this->phase(
                    PhaseKind::CurrentStructured, BoundaryKind::ContractStart, BoundaryKind::None,
                    [[ComponentType::EnergyGeneral, 4.0]],
                ),
            ]),
        ], ['General' => 4.0]);
        $test = $this->mountWithPrices('contract-detail', ['contractId' => $contract->id]);
        $qualifier = $test->instance()->priceQualifier;
        $this->assertSame('Energian hinta 4,00 c/kWh ei seuraa pörssin tuntihintaa, ja myyjän on ilmoitettava hinnanmuutoksesta etukäteen.', $qualifier);
        $this->assertStringNotContainsString('ei seuraa markkinahintaa', $qualifier);
        $test->assertSee($qualifier);
    }

    public function test_a_promotional_flat_price_before_a_spot_margin_shows_two_dated_rows(): void
    {
        // Cheap Markkinahintasähkö: one flat month at 6,99 c/kWh with no monthly fee, then
        // the market's monthly average + 1,29 c/kWh with a 4,99 EUR/kk fee. The page hard-
        // labelled the relational General component "Marginaali", so it printed
        // "Marginaali 6,99" above the seller's own text saying the margin is 1,29.
        config(['canonical_pricing.enabled' => true]);

        $contract = $this->contract('promo-then-spot', [
            'pricing_model' => 'Spot',
            ...$this->canonicalAttributes(
                phases: [
                    $this->phase(
                        PhaseKind::Introductory,
                        BoundaryKind::ContractStart,
                        BoundaryKind::AfterMonths,
                        [
                            [ComponentType::EnergyGeneral, 6.99],
                            [ComponentType::MonthlyFee, 0.0, ComponentUnit::EurPerMonth],
                        ],
                        endsValue: '1',
                    ),
                    $this->phase(
                        PhaseKind::Continuation,
                        BoundaryKind::AfterMonths,
                        BoundaryKind::None,
                        [
                            [ComponentType::SpotMargin, 1.29],
                            [ComponentType::MonthlyFee, 4.99, ComponentUnit::EurPerMonth],
                        ],
                        startsValue: '1',
                    ),
                ],
                status: CalculationStatus::EstimateRequired,
            ),
        ], ['General' => 6.99, 'Monthly' => 0.0]);

        // Relative contract dates use no-overflow anniversaries (31.10. + 1 kk = 30.11.).
        $switchDay = now('Europe/Helsinki')->startOfDay()->addMonthNoOverflow();
        $lastPromoDay = $switchDay->copy()->subDay();

        $this->mountWithPrices('contract-detail', ['contractId' => $contract->id])
            ->assertSee('Energia '.$lastPromoDay->format('j.n.').' asti')
            ->assertSee('Marginaali '.$switchDay->format('j.n.').' alkaen')
            ->assertSee('Perusmaksu '.$switchDay->format('j.n.').' alkaen')
            ->assertSee('6,99')
            ->assertSee('1,29')
            ->assertSee('4,99')
            ->assertDontSee('Marginaali 6,99');
    }

    public function test_a_market_reset_shows_the_known_period_price_above_the_estimated_tail(): void
    {
        config([
            'canonical_pricing.enabled' => true,
            'canonical_pricing.reset_forward_shift.enabled' => true,
            'price_forecasting.fixed_term.vat_multiplier' => 1.255,
        ]);
        // PricingMode is a scoped snapshot of the flags; start a new scope after changing them.
        app()->forgetScopedInstances();

        $periodStart = now('Europe/Helsinki')->startOfQuarter();
        $periodEnd = now('Europe/Helsinki')->startOfDay()->addMonths(2)->endOfMonth()->startOfDay();

        // Two curve vintages, as in production: the forward months read the latest curve before
        // today, and the reference reads the pricing vintage, the latest curve before the current
        // period began. With only yesterday's curve, the reference is missing on every day except
        // the first day of a quarter, and current pricing then holds the price flat.
        $tradeDates = array_unique([
            $periodStart->copy()->subDay()->format('Y-m-d'),
            now('Europe/Helsinki')->subDay()->format('Y-m-d'),
        ]);

        // A rising forward curve, so the estimated tail is visibly above the current price.
        $rows = [];
        foreach (['month', 'quarter', 'year'] as $type) {
            for ($i = 0; $i < 16; $i++) {
                $delivery = now('Europe/Helsinki')->startOfMonth()->addMonths($i);
                $maturity = match ($type) {
                    'month' => $delivery->format('Ym'),
                    'quarter' => $delivery->copy()->firstOfQuarter()->format('Ym'),
                    default => $delivery->format('Y').'01',
                };

                // Quarter and year maturities repeat across delivery months; keep the first.
                $rows[$type.$maturity] ??= [
                    'short_code' => match ($type) {
                        'month' => 'FNBM', 'quarter' => 'FNBQ', default => 'FNBY'
                    },
                    'maturity' => $maturity,
                    'maturity_type' => $type,
                    'settlement_price' => 30.0 + ($i * 4),
                ];
            }
        }

        foreach ($tradeDates as $tradeDate) {
            foreach ($rows as $row) {
                ElectricityFuturesEodPrice::create(array_merge([
                    'exchange' => 'EEX', 'commodity' => 'POWER', 'pricing' => 'F', 'product' => 'Base', 'area' => 'FI',
                    'trade_date' => $tradeDate,
                ], $row));
            }
        }

        $contract = $this->contract('reset-contract', [
            ...$this->canonicalAttributes(
                phases: [
                    $this->phase(PhaseKind::RecurringPeriod, BoundaryKind::ContractStart, BoundaryKind::None, [
                        [ComponentType::EnergyGeneral, 8.0],
                        [ComponentType::MonthlyFee, 2.53, ComponentUnit::EurPerMonth],
                    ]),
                ],
                status: CalculationStatus::EstimateRequired,
                recurringSchedule: CanonicalPricingFixture::recurringSchedule(
                    cadence: 'quarterly',
                    currentPeriodStart: $periodStart->format('Y-m-d'),
                    currentPeriodEnd: $periodEnd->format('Y-m-d'),
                    futurePriceKnown: false,
                ),
                issueCodes: ['recurring_reset_requires_estimate'],
            ),
        ], ['General' => 8.0, 'Monthly' => 2.53]);

        // Check the estimate basis first, so a fixture or estimator change fails with the basis
        // that was used instead of a missing copy string in a page dump.
        $this->warmPrices();
        $pricing = app(ContractListCacheService::class)->getCachedMetrics(5000)?->metric($contract->id)?->pricing()->toArray();
        $this->assertSame('recurring_forward_curve_shift', $pricing['estimate_method'] ?? null);
        $this->assertSame('forward_curve_shift', $pricing['reset_estimate']['basis'] ?? null);
        $this->assertGreaterThan(8.0, $pricing['reset_estimate']['annual_equivalent_energy_price']);

        $this->mountWithPrices('contract-detail', ['contractId' => $contract->id])
            ->assertSee('Energia nyt, '.$periodEnd->format('j.n.').' asti')
            ->assertSee('12 kk keskihinta, arvio')
            ->assertSee('Hinta tarkistetaan neljännesvuosittain');
    }

    public function test_the_detail_render_checks_contract_availability_once_for_all_cost_table_levels(): void
    {
        config(['canonical_pricing.enabled' => true]);
        app()->forgetScopedInstances();

        $contract = $this->contract('availability-batch', $this->canonicalAttributes([
            $this->phase(PhaseKind::CurrentStructured, BoundaryKind::ContractStart, BoundaryKind::None, [
                [ComponentType::EnergyGeneral, 7.2],
                [ComponentType::MonthlyFee, 3.9, ComponentUnit::EurPerMonth],
            ]),
        ]));
        $this->warmPrices();
        app()->forgetScopedInstances();

        // The availability query is the only one that selects these JSON leaves.
        $availabilityQueries = 0;
        DB::listen(function ($query) use (&$availabilityQueries): void {
            if (str_contains($query->sql, 'reset_present')) {
                $availabilityQueries++;
            }
        });

        $component = Livewire::test('contract-detail', ['contractId' => $contract->id]);

        // All four reference levels are priced. The page reads them in one batch, so the render
        // has two availability reads: that batch and the ranking service's own read. It had six
        // when every level and the rank date read the metrics one by one.
        $this->assertCount(4, array_filter(
            $component->instance()->consumptionCostTable,
            fn (array $row): bool => $row['total_cost'] !== null,
        ));
        $this->assertSame(2, $availabilityQueries);
    }

    public function test_supplier_adjusted_detail_keeps_current_facts_separate_and_shows_arvio_on_hold_flat(): void
    {
        config(['canonical_pricing.enabled' => true]);
        app()->forgetScopedInstances();

        $contract = $this->contract('supplier-adjusted-detail', $this->canonicalAttributes([
            $this->phase(PhaseKind::CurrentStructured, BoundaryKind::ContractStart, BoundaryKind::None, [
                [ComponentType::EnergyGeneral, 7.4],
                [ComponentType::MonthlyFee, 4.2, ComponentUnit::EurPerMonth],
            ]),
        ]), ['General' => 1.11, 'Monthly' => 0.55]);

        $test = $this->mountWithPrices('contract-detail', ['contractId' => $contract->id])
            ->assertSee('Arvio')
            ->assertSee('Energia nyt')
            ->assertSee('12 kk keskihinta, arvio')
            ->assertSee('Nykyinen energianhinta on kiinteä')
            ->assertDontSee('Energian hinta ei muutu');
        $component = $test->instance();

        $this->assertSame('hold_current_supplier_price', $component->calculatedCost['estimate_method']);
        $this->assertSame('hold_flat', $component->calculatedCost['supplier_adjusted_estimate']['basis']);
        $this->assertNotNull($component->card->estimate);
        $this->assertNotSame('', trim($component->card->estimate->body));
        $this->assertSame(
            ['Energia nyt', '12 kk keskihinta, arvio', 'Perusmaksu'],
            array_map(fn ($line) => $line->label, $component->card->receiptLines),
        );
        $this->assertStringContainsString('Nykyinen energianhinta 7,40 c/kWh on myyjän julkaisema hinta.', $component->priceQualifier);
        $this->assertStringContainsString('Vertailun 12 kuukauden vastaava keskihinta 7,40 c/kWh on Voltikan arvio.', $component->priceQualifier);
        $this->assertCount(1, $component->receiptNotes);
        $this->assertStringContainsString('Tulevia energiahintoja tai niiden muutosaikataulua ei tiedetä', $component->receiptNotes[0]);

        $publicCopy = implode(' ', [
            $component->card->estimate->body,
            $component->card->band->headline,
            $component->card->band->detail,
            $component->priceQualifier,
            ...$component->receiptNotes,
        ]);
        $this->assertDoesNotMatchRegularExpression('/kuukausittain|neljännesvuosittain|kausittain|hinta tarkistetaan/ui', $publicCopy);
    }

    public function test_named_supplier_adjusted_examples_show_the_correct_band_arvio_and_exact_tariffs(): void
    {
        config(['canonical_pricing.enabled' => true]);
        app()->forgetScopedInstances();

        $examples = [
            [
                'akhbwv-parikkalan-valo-oy-q-valo',
                'Q-Valo',
                'General',
                BoundaryKind::Unknown,
                [
                    [ComponentType::EnergyGeneral, 7.53],
                    [ComponentType::MonthlyFee, 4.65, ComponentUnit::EurPerMonth],
                ],
                ['Energia nyt', '12 kk keskihinta, arvio', 'Perusmaksu'],
                'Nykyinen energianhinta 7,53 c/kWh on myyjän julkaisema hinta.',
            ],
            [
                'gxeryx-parikkalan-valo-oy-kesto-valo-kanta-asiakas',
                'Kesto Valo kanta-asiakas',
                'Time',
                BoundaryKind::ContractStart,
                [
                    [ComponentType::EnergyDay, 8.0],
                    [ComponentType::EnergyNight, 4.0],
                    [ComponentType::MonthlyFee, 4.65, ComponentUnit::EurPerMonth],
                ],
                ['Päivä', 'Yö', '12 kk keskihinta, arvio', 'Perusmaksu'],
                'Nykyiset päivä- ja yöhinnat 8,00 ja 4,00 c/kWh ovat myyjän julkaisemia hintoja.',
            ],
            [
                'jrrlvh-parikkalan-valo-oy-kesto-valo-kanta-asiakas',
                'Kesto Valo kanta-asiakas',
                'Season',
                BoundaryKind::ContractStart,
                [
                    [ComponentType::EnergySeasonalWinter, 12.0],
                    [ComponentType::EnergySeasonalOther, 4.0],
                    [ComponentType::MonthlyFee, 4.65, ComponentUnit::EurPerMonth],
                ],
                ['Talvi', 'Muu aika', '12 kk keskihinta, arvio', 'Perusmaksu'],
                'Nykyiset talvi- ja muun ajan hinnat 12,00 ja 4,00 c/kWh ovat myyjän julkaisemia hintoja.',
            ],
        ];

        foreach ($examples as [$id, $name, $metering, $starts, $components, $receiptLabels, $qualifier]) {
            $contract = $this->contract($id, [
                'name' => $name,
                'metering' => $metering,
                ...$this->canonicalAttributes([
                    $this->phase(PhaseKind::CurrentStructured, $starts, BoundaryKind::None, $components),
                ]),
            ]);

            $test = $this->mountWithPrices('contract-detail', ['contractId' => $contract->id])
                ->assertSee('Arvio')
                ->assertSee('Nykyinen energianhinta on kiinteä')
                ->assertSee('Myyjä voi muuttaa hintaa ilmoittamalla siitä')
                ->assertDontSee('Energian hinta ei muutu');
            $component = $test->instance();

            $this->assertSame('comparable_estimate', $component->calculatedCost['comparability'], $id);
            $this->assertNotNull($component->calculatedCost['supplier_adjusted_estimate'], $id);
            $this->assertSame($receiptLabels, array_map(fn ($line) => $line->label, $component->card->receiptLines), $id);
            $this->assertStringContainsString($qualifier, $component->priceQualifier, $id);
            $this->assertStringContainsString('Voltikan arvio', $component->priceQualifier, $id);
        }
    }

    // ------------------------------------------------------------------- warnings and CTA

    public function test_a_consumption_cap_warns_on_the_page_and_not_only_on_the_card(): void
    {
        $contract = $this->contract('capped-contract', [
            'consumption_limitation_max_x_kwh_per_y' => 12000,
        ]);

        $this->mountWithPrices('contract-detail', ['contractId' => $contract->id])
            ->assertSee('Max 12 000 kWh/v');
    }

    public function test_a_scheduled_price_increase_warns_on_the_page(): void
    {
        config(['canonical_pricing.enabled' => true]);

        $change = now('Europe/Helsinki')->startOfDay()->addMonths(3);

        $contract = $this->contract('rising-contract', [
            ...$this->canonicalAttributes(
                phases: [
                    $this->phase(
                        PhaseKind::Introductory,
                        BoundaryKind::ContractStart,
                        BoundaryKind::Date,
                        [
                            [ComponentType::EnergyGeneral, 5.49],
                            [ComponentType::MonthlyFee, 2.99, ComponentUnit::EurPerMonth],
                        ],
                        endsValue: $change->copy()->subDay()->format('Y-m-d'),
                    ),
                    $this->phase(
                        PhaseKind::Normal,
                        BoundaryKind::Date,
                        BoundaryKind::None,
                        [
                            [ComponentType::EnergyGeneral, 13.65],
                            [ComponentType::MonthlyFee, 2.99, ComponentUnit::EurPerMonth],
                        ],
                        startsValue: $change->format('Y-m-d'),
                    ),
                ],
                misleading: MisleadingState::Detected,
                issueCodes: ['structured_matches_intro_only'],
            ),
        ], ['General' => 5.49, 'Monthly' => 2.99]);

        $this->mountWithPrices('contract-detail', ['contractId' => $contract->id])
            ->assertSee('Hinta nousee '.$change->format('j.n.Y'))
            // Both dated prices back the warning up in the receipt.
            ->assertSee('Energia '.$change->copy()->subDay()->format('j.n.').' asti')
            ->assertSee('Energia '.$change->format('j.n.').' alkaen');
    }

    public function test_every_active_contract_offers_a_way_to_the_seller(): void
    {
        $withOrderLink = $this->contract('cta-order', [
            'order_link' => 'https://testienergia.fi/tilaa?offer=green&utm_campaign=old#checkout',
        ]);
        $this->mountWithPrices('contract-detail', ['contractId' => $withOrderLink->id])
            ->assertSee('Siirry myyjän sivuille')
            ->assertSeeHtml('href="https://testienergia.fi/tilaa?offer=green&amp;utm_source=voltikka.fi&amp;utm_medium=referral&amp;utm_campaign=voltikka_sahkovertailu#checkout"')
            ->assertSee('Tilaus tehdään suoraan sähköyhtiön sivuilla');

        // One live contract carried neither an order link nor a product link, and its page
        // rendered no call to action at all. It falls back to the seller's own site.
        $withNeither = $this->contract('cta-none', ['order_link' => null, 'product_link' => null]);
        $this->mountWithPrices('contract-detail', ['contractId' => $withNeither->id])
            ->assertSee('Siirry myyjän sivuille')
            ->assertSeeHtml('href="https://testienergia.fi?utm_source=voltikka.fi&amp;utm_medium=referral&amp;utm_campaign=voltikka_sahkovertailu"');

        $this->company->update(['company_url' => null]);
        $internalFallback = $this->contract('cta-internal', ['order_link' => null, 'product_link' => null]);
        $this->mountWithPrices('contract-detail', ['contractId' => $internalFallback->id])
            ->assertSee('Katso myyjän tiedot')
            ->assertSeeHtml('href="/sahkosopimus/sahkoyhtiot/testi-energia-oy"')
            ->assertDontSee('utm_source');
    }

    // ------------------------------------------------------------------- name normalization

    public function test_a_shouted_name_is_normalized_on_the_alternative_contract_tiles(): void
    {
        $viewed = $this->contract('name-viewed', [], ['General' => 12.0, 'Monthly' => 9.9]);
        $this->contract('name-cheaper', ['name' => 'Halpa SÄHKÖSOPIMUS TARJOUS'], ['General' => 3.0, 'Monthly' => 1.0]);

        $this->mountWithPrices('contract-detail', ['contractId' => $viewed->id])
            ->assertSee('Halpa Sähkösopimus tarjous')
            ->assertDontSee('Halpa SÄHKÖSOPIMUS TARJOUS');
    }

    private function warmPrices(): void
    {
        app(ContractListCacheService::class)->refresh(app(CompanyListCacheService::class));
    }

    private function mountWithPrices(string $component, array $parameters = []): Testable
    {
        $this->warmPrices();

        return Livewire::test($component, $parameters);
    }

    private function getWithPrices(string $uri): TestResponse
    {
        $this->warmPrices();

        return $this->get($uri);
    }
}
