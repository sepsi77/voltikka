<?php

namespace Tests\Concerns;

use App\Models\Company;
use App\Models\ContractInterpretation;
use App\Models\ContractPriceDailyStatistic;
use App\Models\ContractSourceObservation;
use App\Models\ContractSourceSnapshot;
use App\Models\ElectricityContract;
use App\Services\CanonicalPricing\Enums\BoundaryKind;
use App\Services\CanonicalPricing\Enums\CalculationStatus;
use App\Services\CanonicalPricing\Enums\ComponentType;
use App\Services\CanonicalPricing\Enums\ComponentUnit;
use App\Services\CanonicalPricing\Enums\PhaseKind;
use App\Services\ContractStatistics\SellerSetEnergyPriceIndexService;
use Database\Factories\Support\CanonicalPricingFixture;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Real dated evidence and stored rows for the reversible seller-set index apply. */
trait SeedsSellerSetIndexEvidence
{
    /** One contract with a dated snapshot and a published source interpretation. */
    protected function seedIndexEvidence(string $date, string $id, string $family, float $rate, ?string $company = null): void
    {
        $company ??= 'Company '.$id;
        Company::firstOrCreate(['name' => $company], ['name_slug' => Str::slug($company)]);
        [$model, $type, $segment] = match ($family) {
            'fixed_term' => ['FixedPrice', 'FixedTerm', 'fixed_term_12m'],
            'open_ended' => ['FixedPrice', 'OpenEnded', 'open_ended'],
            'market_reset' => ['FixedPrice', 'OpenEnded', 'quarterly'],
            'hybrid_base' => ['Hybrid', 'OpenEnded', 'hybrid'],
        };
        $range = $type === 'FixedTerm' ? 'Fixed12' : null;
        $contract = ElectricityContract::factory()->forCompany($company)->legacy()->create([
            'id' => $id, 'name' => $id, 'pricing_model' => $model, 'contract_type' => $type, 'fixed_time_range' => $range,
        ]);
        DB::table('contract_price_snapshots')->insert([
            'snapshot_date' => $date, 'contract_id' => $id, 'company_name' => $company, 'contract_name' => $id,
            'pricing_model' => $model, 'contract_type' => $type, 'fixed_time_range' => $range, 'metering' => 'General',
            'segment_key' => $segment, 'pricing_basis' => 'observed_seller_data', 'energy_price_cents_per_kwh' => $rate,
            'monthly_fee_eur' => 0, 'has_discount' => false, 'includes_spot_price' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $observed = ['first_observed_at' => $date.' 05:00:00', 'last_observed_at' => $date.' 18:00:00'];
        $source = ContractSourceSnapshot::create([
            'contract_id' => $id, 'source_fingerprint' => hash('sha256', $id),
            'source_payload' => ['id' => $id, 'Details' => ['PricingModel' => $model, 'ContractType' => $type, 'Metering' => 'General', 'TargetGroup' => 'Household']],
            ...$observed,
        ]);
        $observation = ContractSourceObservation::create(['contract_id' => $id, 'source_snapshot_id' => $source->id, ...$observed]);
        $attributes = CanonicalPricingFixture::attributes(
            phases: [CanonicalPricingFixture::phase(
                'Hinta',
                PhaseKind::CurrentStructured,
                CanonicalPricingFixture::boundary(BoundaryKind::ContractStart),
                CanonicalPricingFixture::boundary(BoundaryKind::None),
                [CanonicalPricingFixture::component(ComponentType::EnergyGeneral, $rate, ComponentUnit::CentsPerKwh)],
            )],
            calculationStatus: CalculationStatus::Exact,
        );
        ContractInterpretation::create([
            'contract_id' => $contract->id, 'source_snapshot_id' => $source->id,
            'analysis_source_observation_id' => $observation->id,
            'analysis_fingerprint' => hash('sha256', 'interpretation-'.$id), 'status' => 'published',
            'schema_version' => 'schema-v4', 'prompt_version' => 'prompt-v19', 'validator_version' => 'validator-v17',
            'provider' => 'test', 'model' => 'test',
            'output' => [
                'pricing' => $attributes['canonical_pricing'],
                'source_consistency' => $attributes['canonical_source_consistency'],
                'calculation' => $attributes['canonical_calculation'],
            ],
            'validation_errors' => [], 'completed_at' => $date.' 06:00:00',
        ]);
    }

    /** Evidence that updates the fixed-term row, removes the open-ended row and adds a Hybrid row. */
    protected function seedMixedIndexChange(string $date): void
    {
        foreach (['f1' => 8.0, 'f2' => 9.0, 'f3' => 10.0] as $id => $rate) {
            $this->seedIndexEvidence($date, $id, 'fixed_term', $rate);
        }
        $this->seedIndexEvidence($date, 'h1', 'hybrid_base', 7.0);
        $this->storeIndexRow($date, SellerSetEnergyPriceIndexService::SEGMENT_FIXED_TERM, 5.1234);
        $this->storeIndexRow($date, SellerSetEnergyPriceIndexService::SEGMENT_OPEN_ENDED, 6.5);
    }

    protected function storeIndexRow(string $date, string $segment, float $value): int
    {
        return ContractPriceDailyStatistic::create([
            'stat_date' => $date, 'segment_key' => $segment,
            'metric_key' => SellerSetEnergyPriceIndexService::METRIC_KEY,
            'pricing_basis' => 'canonical_calculation',
            'method_version' => ContractPriceDailyStatistic::UNIT_STATISTICS_METHOD_VERSION,
            'calculation_basis' => SellerSetEnergyPriceIndexService::CALCULATION_BASIS,
            'estimate_basis' => SellerSetEnergyPriceIndexService::ESTIMATE_BASIS,
            'compatibility_key' => SellerSetEnergyPriceIndexService::COMPATIBILITY_KEY,
            'basis_counts' => ['supplier_count' => 9, 'contract_count' => 9, 'family_weights' => SellerSetEnergyPriceIndexService::FAMILY_WEIGHTS],
            'avg_value' => $value, 'contract_count' => 9,
        ])->id;
    }

    /** Apply and undo must neither touch, record nor depend on another metric of the same date. */
    protected function assertAnotherMetricIsIndependent(string $date, string $operation): void
    {
        $this->seedMixedIndexChange($date);
        $id = $this->storeIndexRow($date, 'fixed_term_12', 7.7);
        $row = fn () => DB::table('contract_price_daily_statistics')->where('id', $id);
        $row()->update(['metric_key' => 'energy_price']);
        $original = (array) $row()->sole();

        $this->assertSame(0, $this->applyOperation($date, $operation, $this->previewDigest($date)), Artisan::output());
        $this->assertSame($original, (array) $row()->first());
        $record = DB::table('seller_set_index_operations')->sole();
        foreach ([$record->before_rows, $record->result_rows] as $rows) {
            $this->assertNotContains($id, array_column(json_decode($rows, true), 'id'));
        }

        $row()->update(['avg_value' => 7.8]);
        $edited = (array) $row()->sole();
        $this->assertSame(0, $this->indexCommand(['--undo' => $operation, '--apply' => true]), Artisan::output());
        $this->assertSame($edited, (array) $row()->first());
    }

    /** @return list<array<string, mixed>> Every column of every stored statistics row */
    protected function statisticsRows(): array
    {
        return DB::table('contract_price_daily_statistics')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
    }

    protected function indexCommand(array $options): int
    {
        return Artisan::call('contracts:backfill-seller-set-energy-price-index', $options);
    }

    protected function previewDigest(string $date): string
    {
        $exit = $this->indexCommand(['--date' => $date]);
        $output = Artisan::output();
        $this->assertSame(0, $exit, $output);
        $this->assertSame(1, preg_match('/digest: ([0-9a-f]{64})/', $output, $match), $output);

        return $match[1];
    }

    protected function applyOperation(string $date, string $operation, string $digest): int
    {
        return $this->indexCommand(['--date' => $date, '--apply' => true, '--operation' => $operation, '--digest' => $digest]);
    }
}
