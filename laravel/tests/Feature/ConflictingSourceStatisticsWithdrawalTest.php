<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\ContractPriceAnnualCost;
use App\Models\ContractPriceDailyStatistic;
use App\Models\ContractPriceSnapshot;
use App\Models\ContractSourceObservation;
use App\Models\ContractSourceSnapshot;
use App\Models\ElectricityContract;
use App\Services\ContractStatistics\AnnualCostStatisticsWriter;
use App\Services\ContractStatistics\ContractPriceBasis;
use App\Services\ContractStatistics\ContractPriceStatisticsService;
use App\Services\ContractStatistics\Enums\AnnualCostMethodVersion;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConflictingSourceStatisticsWithdrawalTest extends TestCase
{
    use RefreshDatabase;

    private const DATE = '2026-11-29';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01 09:00:00 Europe/Helsinki');
        config()->set('contract_statistics.annual_cost.active_method_version', 'annual_cost_as_of_v3');
        Company::create(['name' => 'Withdraw Energy Oy', 'name_slug' => 'withdraw-energy-oy']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_only_rows_from_a_conflicting_source_are_withdrawn_and_aggregates_follow(): void
    {
        // Huoleton since 2026-11-20: the 4.90 €/kk fee published as a second General row.
        $this->contractWithStatistics('conflict', [[4.9, 'CentPerKiwattHour'], [13.9, 'CentPerKiwattHour']], 4.9, 245.0);
        $this->contractWithStatistics('clean', [[13.9, 'CentPerKiwattHour'], [4.9, 'EurPerMonth']], 13.9, 753.8);
        // A retained row of another method is never changed.
        $this->annualRow('conflict', 245.0, AnnualCostMethodVersion::AsOfV2);
        app(ContractPriceStatisticsService::class)->recalculateDailyStatistics(self::DATE, ContractPriceBasis::CanonicalCalculation);
        app(AnnualCostStatisticsWriter::class)->rebuildAggregatesFromStoredRows(self::DATE, AnnualCostMethodVersion::AsOfV3);
        $this->assertSame(2, $this->v3Aggregate()->contract_count);

        $this->artisan('contracts:withdraw-conflicting-statistics', ['--from' => self::DATE])
            ->expectsOutputToContain('Dry run (rolled back): 1 dates, 1 snapshots, 1 annual rows')
            ->assertExitCode(0);
        $this->assertSame(2, ContractPriceSnapshot::query()->count());

        $this->artisan('contracts:withdraw-conflicting-statistics', ['--from' => self::DATE, '--apply' => true])
            ->expectsOutputToContain('Applied: 1 dates, 1 snapshots, 1 annual rows')
            ->assertExitCode(0);

        $this->assertSame(['clean'], ContractPriceSnapshot::query()->pluck('contract_id')->all());
        $this->assertSame(
            [['clean', 'annual_cost_as_of_v3'], ['conflict', 'annual_cost_as_of_v2']],
            ContractPriceAnnualCost::query()->orderBy('contract_id')->get()
                ->map(fn (ContractPriceAnnualCost $row): array => [$row->contract_id, $row->getRawOriginal('method_version')])->all(),
        );
        $aggregate = $this->v3Aggregate();
        $this->assertSame(1, $aggregate->contract_count);
        $this->assertEqualsWithDelta(753.8, (float) $aggregate->median_value, 0.0001);
        $energy = ContractPriceDailyStatistic::query()
            ->where('method_version', ContractPriceDailyStatistic::UNIT_STATISTICS_METHOD_VERSION)
            ->where('metric_key', 'energy_price')->sole();
        $this->assertSame(1, $energy->contract_count);
        $this->assertEqualsWithDelta(13.9, (float) $energy->min_value, 0.0001);

        // A second run finds nothing left to withdraw.
        $this->artisan('contracts:withdraw-conflicting-statistics', ['--from' => self::DATE, '--apply' => true])
            ->expectsOutputToContain('Applied: 0 dates')
            ->assertExitCode(0);
    }

    public function test_today_is_refused(): void
    {
        $this->contractWithStatistics('conflict', [[4.9, 'CentPerKiwattHour'], [13.9, 'CentPerKiwattHour']], 4.9, 245.0, '2026-12-01');

        $this->expectExceptionMessage('only dates before today');
        $this->artisan('contracts:withdraw-conflicting-statistics', ['--from' => '2026-12-01']);
    }

    /** @param list<array{0: float, 1: string}> $components */
    private function contractWithStatistics(string $id, array $components, float $energyPrice, float $annualCost, string $date = self::DATE): void
    {
        ElectricityContract::factory()->forCompany('Withdraw Energy Oy')->create(['id' => $id, 'name' => $id]);
        $source = ContractSourceSnapshot::create([
            'contract_id' => $id,
            'source_fingerprint' => hash('sha256', 'withdraw-'.$id),
            'source_payload' => ['Details' => ['Pricing' => ['PriceComponents' => array_map(fn (array $component): array => [
                'PriceComponentType' => $component[1] === 'EurPerMonth' ? 'Monthly' : 'General',
                'FuseSize' => 'Any',
                'OriginalPayment' => ['Price' => $component[0], 'PaymentUnit' => $component[1]],
            ], $components)]]],
            'first_observed_at' => '2026-11-20 04:00:00',
            'last_observed_at' => '2026-12-01 04:00:00',
        ]);
        ContractSourceObservation::create([
            'contract_id' => $id,
            'source_snapshot_id' => $source->id,
            'first_observed_at' => '2026-11-20 04:00:00',
            'last_observed_at' => '2026-12-01 04:00:00',
        ]);
        ContractPriceSnapshot::query()->create([
            'snapshot_date' => $date,
            'contract_id' => $id,
            'company_name' => 'Withdraw Energy Oy',
            'contract_name' => $id,
            'segment_key' => 'open_ended',
            'pricing_basis' => ContractPriceBasis::CanonicalCalculation->value,
            'energy_price_cents_per_kwh' => $energyPrice,
            'annual_cost_5000_kwh' => $annualCost,
        ]);
        $this->annualRow($id, $annualCost, AnnualCostMethodVersion::AsOfV3, $date);
    }

    private function annualRow(string $id, float $annualCost, AnnualCostMethodVersion $method, string $date = self::DATE): void
    {
        ContractPriceAnnualCost::query()->insert([
            'snapshot_date' => $date,
            'contract_id' => $id,
            'segment_key' => 'open_ended',
            'pricing_basis' => 'canonical_calculation',
            'consumption_kwh' => 5000,
            'annual_cost' => $annualCost,
            'method_version' => $method->value,
            'calculation_basis' => 'canonical_outcome',
            'estimate_method' => null,
            'estimate_basis' => null,
            'compatibility_key' => 'test-'.$id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function v3Aggregate(): ContractPriceDailyStatistic
    {
        return ContractPriceDailyStatistic::query()
            ->where('method_version', AnnualCostMethodVersion::AsOfV3->value)
            ->where('metric_key', 'annual_cost')
            ->sole();
    }
}
