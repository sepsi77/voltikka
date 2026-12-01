<?php

namespace Tests\Feature;

use App\Livewire\SahkosopimusIndex;
use App\Models\ActiveContract;
use App\Models\Company;
use App\Models\ElectricityContract;
use App\Models\PriceComponent;
use App\Models\SpotPriceAverage;
use App\Models\SpotPriceHour;
use App\Services\BillComparison\BillComparisonService;
use App\Services\CompanyListCacheService;
use App\Services\ContractListCacheService;
use App\Services\DTO\BillComparisonRequest;
use Carbon\Carbon;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class BillComparisonCanonicalPricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('canonical_pricing.enabled', true);
        app()->forgetScopedInstances();

        Company::create([
            'name' => 'Canonical Energia Oy',
            'name_slug' => 'canonical-energia-oy',
            'company_url' => 'https://canonical.example',
        ]);
    }

    public function test_all_three_surfaces_use_the_same_corrected_canonical_period_cost(): void
    {
        $contract = $this->createContract('canonical-conflict', [
            $this->phase([
                $this->canonicalComponent('energy_general', 5),
                $this->canonicalComponent('monthly_fee', 3, 'eur_per_month'),
            ]),
        ]);
        $this->addRelationalPrices($contract, 99, 99);

        $serviceData = app(BillComparisonService::class)->periodRowsForContracts([$contract->load('company')], $this->request());
        $this->assertEqualsWithDelta(18.0, $serviceData['rows'][$contract->id]->periodCostEur, 0.001);
        $this->assertSame('canonical', $serviceData['rows'][$contract->id]->pricingBasis);

        app(ContractListCacheService::class)->refresh(app(CompanyListCacheService::class));

        $standalone = Livewire::test('bill-comparison')
            ->set('periodPreset', 'custom')
            ->set('startDate', '2026-05-01')
            ->set('endDate', '2026-05-30')
            ->set('kwh', 300)
            ->set('totalEur', 40)
            ->set('annualKwh', 5000)
            ->viewData('resultArray');
        $standaloneRow = collect($standalone['rows'])->firstWhere('contract_id', $contract->id);
        $this->assertSame(18.0, $standaloneRow['period_cost_eur']);

        $listing = Livewire::test(SahkosopimusIndex::class)
            ->set('billPeriodPreset', 'custom')
            ->set('billStartDate', '2026-05-01')
            ->set('billEndDate', '2026-05-30')
            ->set('billKwh', 300)
            ->set('billTotalEur', 40);
        $listingContract = $listing->viewData('contracts')->firstWhere('id', $contract->id);
        $this->assertEqualsWithDelta(18.0, $listingContract->period_comparison['period_cost'], 0.001);

        $detail = Livewire::test('contract-detail', ['contractId' => $contract->id])
            ->set('billPeriodPreset', 'custom')
            ->set('billStartDate', '2026-05-01')
            ->set('billEndDate', '2026-05-30')
            ->set('billKwh', 300)
            ->set('billTotalEur', 40)
            ->instance()
            ->billComparison;
        $this->assertTrue($detail['available']);
        $this->assertEqualsWithDelta(18.0, $detail['contract_cost'], 0.001);
    }

    public function test_historical_company_and_household_spot_bills_use_real_hourly_tax_and_utc_facts(): void
    {
        $originalTimezone = date_default_timezone_get();
        config()->set('app.timezone', 'Europe/Helsinki');
        date_default_timezone_set('Europe/Helsinki');

        try {
            SpotPriceAverage::create([
                'region' => 'FI',
                'period_type' => SpotPriceAverage::PERIOD_ROLLING_365D,
                'period_start' => '2022-07-01',
                'period_end' => '2023-06-30',
                'avg_price_without_tax' => 5,
                'avg_price_with_tax' => 6.2,
                'day_avg_with_tax' => 6.2,
                'night_avg_with_tax' => 6.2,
                'hours_count' => 8760,
            ]);
            $contracts = [];
            foreach (['Company', 'Household'] as $target) {
                $contract = $this->createContract('historical-'.$target, [
                    $this->phase([$this->canonicalComponent('spot_margin', 0)]),
                ], status: 'estimate_required', pricingModel: 'Spot');
                $contract->update(['target_group' => $target]);
                $contracts[] = $contract->load('company');
            }

            $start = Carbon::parse('2023-07-01', 'Europe/Helsinki')->startOfDay();
            for ($hour = 0; $hour < 24; $hour++) {
                $utc = $start->copy()->utc()->addHours($hour);
                SpotPriceHour::create([
                    'region' => 'FI',
                    'timestamp' => $utc->timestamp,
                    'utc_datetime' => $utc->format('Y-m-d H:i:s'),
                    'price_without_tax' => $hour + 1,
                    'vat_rate' => 0.24,
                ]);
            }

            $data = app(BillComparisonService::class)->periodRowsForContracts($contracts, new BillComparisonRequest(
                startDate: $start,
                endDate: $start->copy(),
                kwh: 240,
                userTotalEur: 50,
                annualKwhOverride: 5000,
            ));
            foreach (['Company' => 30.0, 'Household' => 37.2] as $target => $expected) {
                $row = $data['rows']['historical-'.$target];
                $this->assertEqualsWithDelta($expected, $row->periodCostEur, 1e-8);
                $this->assertContains('actual_hourly_spot_prices', $row->assumptions);
                $this->assertNotContains('missing_spot_hours_filled_with_observed_average', $row->assumptions);
            }
        } finally {
            date_default_timezone_set($originalTimezone);
        }
    }

    public function test_partial_spot_history_remains_available_in_the_service_and_contract_detail(): void
    {
        $contract = $this->createContract('canonical-spot-gap', [
            $this->phase([$this->canonicalComponent('spot_margin', 1)]),
        ], status: 'estimate_required', pricingModel: 'Spot');

        SpotPriceAverage::create([
            'region' => 'FI',
            'period_type' => SpotPriceAverage::PERIOD_ROLLING_365D,
            'period_start' => '2025-05-01',
            'period_end' => '2026-04-30',
            'avg_price_without_tax' => 5,
            'avg_price_with_tax' => 5,
            'day_avg_with_tax' => 5,
            'night_avg_with_tax' => 5,
            'hours_count' => 8760,
        ]);

        $cursor = Carbon::parse('2026-05-01', 'Europe/Helsinki')->startOfDay()->utc();
        $periodEnd = Carbon::parse('2026-05-02', 'Europe/Helsinki')->startOfDay()->utc();
        $missingHour = $cursor->copy()->addHours(12)->timestamp;

        while ($cursor->lt($periodEnd)) {
            if ($cursor->timestamp !== $missingHour) {
                SpotPriceHour::create([
                    'region' => 'FI',
                    'timestamp' => $cursor->timestamp,
                    'utc_datetime' => $cursor->copy(),
                    'price_without_tax' => 5,
                    'vat_rate' => 0,
                ]);
            }
            $cursor->addHour();
        }

        $request = new BillComparisonRequest(
            startDate: Carbon::parse('2026-05-01', 'Europe/Helsinki'),
            endDate: Carbon::parse('2026-05-01', 'Europe/Helsinki'),
            kwh: 240,
            userTotalEur: 20,
            annualKwhOverride: 5000,
        );
        $serviceData = app(BillComparisonService::class)->periodRowsForContracts([$contract->load('company')], $request);
        $row = $serviceData['rows'][$contract->id];

        $this->assertEqualsWithDelta(14.4, $row->periodCostEur, 0.001);
        $this->assertContains('actual_hourly_spot_prices', $row->assumptions);
        $this->assertContains('missing_spot_hours_filled_with_observed_average', $row->assumptions);

        app(ContractListCacheService::class)->refresh(app(CompanyListCacheService::class));

        $detail = Livewire::test('contract-detail', ['contractId' => $contract->id])
            ->set('billPeriodPreset', 'custom')
            ->set('billStartDate', '2026-05-01')
            ->set('billEndDate', '2026-05-01')
            ->set('billKwh', 240)
            ->set('billTotalEur', 20)
            ->instance()
            ->billComparison;

        $this->assertTrue($detail['available']);
        $this->assertEqualsWithDelta(14.4, $detail['contract_cost'], 0.001);
    }

    public function test_canonical_only_missing_excluded_and_consumption_capped_contracts_fail_or_price_honestly(): void
    {
        $canonicalOnly = $this->createContract('canonical-only-bill', [
            $this->phase([$this->canonicalComponent('energy_general', 6)]),
        ]);
        $missing = $this->createContract('canonical-missing-bill', [], canonicalPricing: null, status: null);
        $this->addRelationalPrices($missing, 1, 0);
        $excluded = $this->createContract('canonical-excluded-bill', [
            $this->phase([$this->canonicalComponent('other', 1)], endKind: 'after_months', endValue: '1'),
        ], misleading: 'detected');
        $this->addRelationalPrices($excluded, 1, 0);
        $capped = $this->createContract('canonical-capped-bill', [
            $this->phase([$this->canonicalComponent('energy_general', 2)]),
        ], maxKwh: 2000);

        $contracts = collect([$canonicalOnly, $missing, $excluded, $capped])->each->load('company');
        $data = app(BillComparisonService::class)->periodRowsForContracts($contracts, $this->request(annualKwh: 5000));

        $this->assertEqualsWithDelta(18.0, $data['rows'][$canonicalOnly->id]->periodCostEur, 0.001);
        $this->assertArrayNotHasKey($missing->id, $data['rows']);
        $this->assertSame('not_comparable', $data['unavailable'][$missing->id]);
        $this->assertSame('not_comparable', $data['unavailable'][$excluded->id]);
        $this->assertSame('consumption_cap', $data['unavailable'][$capped->id]);
    }

    public function test_promo_membership_comes_from_measured_canonical_period_savings(): void
    {
        $contract = $this->createContract('canonical-period-offer', [
            $this->phase([$this->canonicalComponent('energy_general', 5, 'cents_per_kwh', 10)], endKind: 'after_months', endValue: '12'),
        ]);
        $this->addRelationalPrices($contract, 5, 0);

        $data = app(BillComparisonService::class)->periodRowsForContracts([$contract->load('company')], $this->request());
        $row = $data['rows'][$contract->id];

        $this->assertTrue($row->hasPromo);
        $this->assertSame('canonical', $row->pricingBasis);
    }

    public function test_feature_off_keeps_the_relational_period_calculation(): void
    {
        config()->set('canonical_pricing.enabled', false);
        app()->forgetScopedInstances();
        $contract = $this->createContract('legacy-bill', [
            $this->phase([
                $this->canonicalComponent('energy_general', 5),
                $this->canonicalComponent('monthly_fee', 3, 'eur_per_month'),
            ]),
        ]);
        $this->addRelationalPrices($contract, 9, 6);

        $data = app(BillComparisonService::class)->periodRowsForContracts([$contract->load('company')], $this->request());

        $this->assertEqualsWithDelta(33.0, $data['rows'][$contract->id]->periodCostEur, 0.001);
        $this->assertSame('legacy', $data['rows'][$contract->id]->pricingBasis);
    }

    public function test_feature_off_row_uses_measured_period_discount_and_bill_start_for_annual_price(): void
    {
        config()->set('canonical_pricing.enabled', false);
        app()->forgetScopedInstances();
        $contract = $this->createContract('legacy-period-offer', []);
        $this->addRelationalPrices($contract, 9, 6);
        PriceComponent::query()
            ->where('electricity_contract_id', $contract->id)
            ->where('price_component_type', 'General')
            ->update([
                'has_discount' => true,
                'discount_value' => 3,
                'discount_is_percentage' => false,
                'discount_type' => 'UntilDate',
                'discount_discount_until_date' => '2026-05-15',
            ]);

        $data = app(BillComparisonService::class)->periodRowsForContracts(
            [$contract->load('company')],
            $this->request(annualKwh: 1200),
        );
        $row = $data['rows'][$contract->id];

        $this->assertEqualsWithDelta(28.5, $row->periodCostEur, 0.0001);
        $this->assertEqualsWithDelta(180 - (3 * 100 / 100 * 15 / 31), $row->annualCostEur, 0.0001);
        $this->assertTrue($row->hasPromo);
        $this->assertSame('legacy', $row->pricingBasis);
    }

    public function test_canonical_period_batch_does_not_query_price_components_and_has_bounded_queries(): void
    {
        $contracts = collect();
        for ($i = 1; $i <= 8; $i++) {
            $contracts->push($this->createContract('canonical-batch-'.$i, [
                $this->phase([$this->canonicalComponent('energy_general', 5 + $i / 10)]),
            ]));
        }
        $contracts->each->load('company');

        $queries = [];
        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $data = app(BillComparisonService::class)->periodRowsForContracts($contracts, $this->request());

        $this->assertCount(8, $data['rows']);
        $this->assertFalse(collect($queries)->contains(
            static fn (string $sql): bool => str_contains(strtolower($sql), 'price_components')
        ));
        // Ordinary normal phases now share the current energy-episode path. Its four
        // evidence reads are batched, including for this eight-contract period request.
        $this->assertLessThanOrEqual(7, count($queries), 'The canonical period batch must not add one query per contract.');
    }

    public function test_period_rows_pass_hourly_consumption_weights_to_the_canonical_engine(): void
    {
        $contract = $this->createContract('canonical-time-profile', [
            $this->phase([
                $this->canonicalComponent('energy_day', 10),
                $this->canonicalComponent('energy_night', 2),
            ]),
        ]);
        $contract->update(['metering' => 'Time']);
        $contract->load('company');

        $nightOnly = [];
        $cursor = Carbon::parse('2026-05-01', 'Europe/Helsinki')->startOfDay()->utc();
        $limit = Carbon::parse('2026-05-31', 'Europe/Helsinki')->startOfDay()->utc();
        while ($cursor->lessThan($limit)) {
            $localHour = $cursor->copy()->setTimezone('Europe/Helsinki')->hour;
            $nightOnly[$cursor->getTimestamp()] = ($localHour >= 22 || $localHour < 7) ? 1.0 : 0.0;
            $cursor->addHour();
        }

        $service = app(BillComparisonService::class);
        $flat = $service->periodRowsForContracts([$contract], $this->request());
        $weighted = $service->periodRowsForContracts([$contract], $this->request(weights: $nightOnly));

        $this->assertEqualsWithDelta(26.4, $flat['rows'][$contract->id]->periodCostEur, 0.001);
        $this->assertEqualsWithDelta(6.0, $weighted['rows'][$contract->id]->periodCostEur, 0.001);

        // The first missing hour is the period start, 1.5. 00:00 Helsinki, named in UTC.
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('2026-04-30T21:00:00+00:00');
        $service->periodRowsForContracts([$contract], $this->request(weights: [$limit->getTimestamp() => 1.0]));
    }

    /**
     * A Helsinki DST day has 23 or 25 UTC hours. Each hour gets its own Spot price, so losing an
     * hour or merging the repeated 03:00 hour changes the total. The bill also covers the next day
     * at 100 c/kWh, so filling the gap from the period mean or another day changes it too. Hours are
     * integer UTC timestamps since 2026-12-01 (Sentry VOLTIKKA-3K).
     */
    public function test_dst_day_spot_bill_prices_every_utc_hour_and_fills_from_the_same_helsinki_day(): void
    {
        $contract = $this->createContract('canonical-spot-dst', [
            $this->phase([$this->canonicalComponent('spot_margin', 1)]),
        ], status: 'estimate_required', pricingModel: 'Spot');
        $contract->load('company');
        $this->createRollingSpotAverage();

        foreach (['2026-03-29' => 23, '2026-10-25' => 25] as $date => $hours) {
            $cursor = Carbon::parse($date, 'Europe/Helsinki')->startOfDay()->utc();
            $nextDay = Carbon::parse($date, 'Europe/Helsinki')->addDay()->startOfDay()->utc();
            $this->assertSame($hours, (int) $cursor->diffInHours($nextDay));

            // On the DST day hour index i costs i + 1 c/kWh and index 5 has no observation.
            for ($i = 0; $i < $hours; $i++, $cursor->addHour()) {
                if ($i !== 5) {
                    $this->createSpotHour($cursor, $i + 1);
                }
            }
            // The next Helsinki day is a normal 24-hour day at 100 c/kWh.
            for ($i = 0; $i < 24; $i++, $cursor->addHour()) {
                $this->createSpotHour($cursor, 100);
            }

            $request = new BillComparisonRequest(
                startDate: Carbon::parse($date, 'Europe/Helsinki'),
                endDate: Carbon::parse($date, 'Europe/Helsinki')->addDay(),
                kwh: 10 * ($hours + 24),
                userTotalEur: 20,
                annualKwhOverride: 5000,
            );
            $row = app(BillComparisonService::class)->periodRowsForContracts([$contract], $request)['rows'][$contract->id];

            // 10 kWh per hour at (price + 1 c/kWh margin); the gap uses the DST day's observed mean.
            $observedSum = $hours * ($hours + 1) / 2 - 6;
            $dstDayCents = $observedSum + $observedSum / ($hours - 1) + $hours;
            $expectedEur = 10 * ($dstDayCents + 24 * 101) / 100;
            $this->assertEqualsWithDelta($expectedEur, $row->periodCostEur, 0.0001, $date);
            $this->assertContains('missing_spot_hours_filled_with_observed_average', $row->assumptions, $date);
        }
    }

    public function test_dst_day_hourly_profile_keeps_both_repeated_local_hours_on_a_time_tariff(): void
    {
        $contract = $this->createContract('canonical-time-dst', [
            $this->phase([
                $this->canonicalComponent('energy_day', 10),
                $this->canonicalComponent('energy_night', 2),
            ]),
        ]);
        $contract->update(['metering' => 'Time']);
        $contract->load('company');

        // 2026-10-25 Helsinki: 00:00 and 01:00 UTC are both local 03:00 (night); 10:00 UTC is 12:00 (day).
        $weights = [];
        $cursor = Carbon::parse('2026-10-25', 'Europe/Helsinki')->startOfDay()->utc();
        for ($i = 0; $i < 25; $i++, $cursor->addHour()) {
            $weights[$cursor->getTimestamp()] = 0.0;
        }
        $weights[Carbon::parse('2026-10-25 00:00', 'UTC')->getTimestamp()] = 1.0;
        $weights[Carbon::parse('2026-10-25 01:00', 'UTC')->getTimestamp()] = 1.0;
        $weights[Carbon::parse('2026-10-25 10:00', 'UTC')->getTimestamp()] = 2.0;

        $request = new BillComparisonRequest(
            startDate: Carbon::parse('2026-10-25', 'Europe/Helsinki'),
            endDate: Carbon::parse('2026-10-25', 'Europe/Helsinki'),
            kwh: 40,
            userTotalEur: 20,
            annualKwhOverride: 5000,
            hourlyConsumptionWeights: $weights,
        );
        $row = app(BillComparisonService::class)->periodRowsForContracts([$contract], $request)['rows'][$contract->id];

        // 20 kWh at night (2 c/kWh) and 20 kWh in the day (10 c/kWh).
        $this->assertEqualsWithDelta(2.40, $row->periodCostEur, 0.0001);
    }

    private function createRollingSpotAverage(): void
    {
        SpotPriceAverage::create([
            'region' => 'FI',
            'period_type' => SpotPriceAverage::PERIOD_ROLLING_365D,
            'period_start' => '2025-05-01',
            'period_end' => '2026-04-30',
            'avg_price_without_tax' => 5,
            'avg_price_with_tax' => 5,
            'day_avg_with_tax' => 5,
            'night_avg_with_tax' => 5,
            'hours_count' => 8760,
        ]);
    }

    private function createSpotHour(Carbon $utcHour, float $price): void
    {
        SpotPriceHour::create([
            'region' => 'FI',
            'timestamp' => $utcHour->timestamp,
            'utc_datetime' => $utcHour->copy(),
            'price_without_tax' => $price,
            'vat_rate' => 0,
        ]);
    }

    private function request(int $annualKwh = 5000, ?array $weights = null): BillComparisonRequest
    {
        return new BillComparisonRequest(
            startDate: Carbon::parse('2026-05-01', 'Europe/Helsinki'),
            endDate: Carbon::parse('2026-05-30', 'Europe/Helsinki'),
            kwh: 300,
            userTotalEur: 40,
            annualKwhOverride: $annualKwh,
            hourlyConsumptionWeights: $weights,
        );
    }

    /** @param list<array<string, mixed>>|null $canonicalPricing */
    private function createContract(
        string $id,
        array $phases,
        ?array $canonicalPricing = [],
        ?string $status = 'exact',
        string $misleading = 'not_detected',
        ?int $maxKwh = null,
        string $pricingModel = 'FixedPrice',
    ): ElectricityContract {
        $pricing = $canonicalPricing === null ? null : [
            'phases' => $phases,
            'recurring_schedule' => [
                'present' => false,
                'cadence' => 'none',
                'current_period_start' => null,
                'current_period_end' => null,
                'future_price_known' => null,
                'description' => null,
                'evidence' => [],
            ],
            'consumption_effect' => [
                'present' => false,
                'applies_to' => 'unknown',
                'cadence' => 'none',
                'expected_cents_per_kwh' => null,
                'typical_min_cents_per_kwh' => null,
                'typical_max_cents_per_kwh' => null,
                'hard_min_cents_per_kwh' => null,
                'hard_max_cents_per_kwh' => null,
                'uncapped' => null,
                'description' => null,
                'evidence' => [],
            ],
        ];

        $contract = ElectricityContract::create([
            'id' => $id,
            'company_name' => 'Canonical Energia Oy',
            'name' => $id,
            'name_slug' => $id,
            'contract_type' => 'OpenEnded',
            'pricing_model' => $pricingModel,
            'metering' => 'General',
            'target_group' => 'Household',
            'availability_is_national' => true,
            'consumption_limitation_max_x_kwh_per_y' => $maxKwh,
            'canonical_pricing' => $pricing,
            'canonical_calculation' => $status === null ? null : [
                'status' => $status,
                'missing_facts' => [],
                'required_assumptions' => [],
            ],
            'canonical_source_consistency' => $pricing === null ? null : [
                'misleading_first_12_months' => $misleading,
                'structured_pricing_status' => 'complete',
                'issue_codes' => $misleading === 'detected' ? ['future_price_omitted'] : [],
            ],
        ]);
        ActiveContract::create(['id' => $id]);

        return $contract;
    }

    private function addRelationalPrices(ElectricityContract $contract, float $general, float $monthly): void
    {
        PriceComponent::create([
            'id' => 'rel-general-'.$contract->id,
            'electricity_contract_id' => $contract->id,
            'price_component_type' => 'General',
            'price_date' => '2026-05-01',
            'price' => $general,
            'payment_unit' => 'c/kWh',
        ]);
        PriceComponent::create([
            'id' => 'rel-monthly-'.$contract->id,
            'electricity_contract_id' => $contract->id,
            'price_component_type' => 'Monthly',
            'price_date' => '2026-05-01',
            'price' => $monthly,
            'payment_unit' => 'EUR/month',
        ]);
    }

    private function canonicalComponent(string $type, float $amount, string $unit = 'cents_per_kwh', ?float $normalAmount = null): array
    {
        return [
            'component_type' => $type,
            'amount' => $amount,
            'normal_amount' => $normalAmount,
            'unit' => $unit,
            'vat_status' => 'included',
            'price_role' => 'current',
            'source_kind' => 'both',
            'evidence' => [],
        ];
    }

    private function phase(array $components, string $endKind = 'none', ?string $endValue = null): array
    {
        return [
            'label' => 'phase',
            'phase_kind' => 'normal',
            'starts' => ['kind' => 'contract_start', 'value' => null],
            'ends' => ['kind' => $endKind, 'value' => $endValue],
            'components' => $components,
            'package' => null,
            'evidence' => [],
        ];
    }
}
