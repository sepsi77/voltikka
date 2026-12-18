<?php

namespace Tests\Feature;

use App\Models\ActiveContract;
use App\Models\Company;
use App\Models\ContractInterpretation;
use App\Models\ContractSourceObservation;
use App\Models\ContractSourceSnapshot;
use App\Models\DataFreshnessCheckpoint;
use App\Models\ElectricityContract;
use App\Models\RetailPremiumObservation;
use App\Services\MorningFreshness\MorningFreshnessResult;
use App\Services\MorningFreshness\MorningJobFreshnessService;
use App\Services\RetailPremium\RetailPremiumObservationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RetailPremiumCollectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_collects_exact_spot_premium_with_fee_and_vat_basis(): void
    {
        $contract = $this->publishedSpotContract(
            'spot-contract',
            margin: 0.49,
            monthlyFee: 4.90,
            vatStatus: 'included',
        );

        $this->artisan('retail-premiums:collect --as-of=2026-07-25')
            ->assertExitCode(0);

        $observation = RetailPremiumObservation::sole();
        $this->assertSame($contract->id, $observation->contract_id);
        $this->assertSame('spot_disclosed', $observation->reference_kind);
        $this->assertSame('exact', $observation->quality);
        $this->assertSame('included', $observation->vat_basis);
        $this->assertSame(5000, $observation->reference_consumption_kwh);
        $this->assertEqualsWithDelta(0.49, $observation->retail_premium_cents_per_kwh, 0.0001);
        $this->assertEqualsWithDelta(4.90, $observation->monthly_fee_eur, 0.0001);
        $this->assertEqualsWithDelta(1.666, $observation->retail_premium_with_fee_cents_per_kwh, 0.0001);
        $this->assertNull($observation->reference_trade_date);
        $this->assertNull($observation->reference_price_cents_per_kwh);
        $this->assertSame('2026-07-01', $observation->period_start->toDateString());
        $this->assertSame('2026-07-31', $observation->period_end->toDateString());
        $this->assertSame(RetailPremiumObservationService::METHOD_VERSION, $observation->method_version);
        $this->assertSame([], $observation->quality_flags);
    }

    public function test_existing_observation_is_immutable_unless_overwrite_is_requested(): void
    {
        $this->publishedSpotContract('immutable-spot', margin: 0.50, monthlyFee: 3.00);
        $this->artisan('retail-premiums:collect')->assertExitCode(0);

        $observation = RetailPremiumObservation::sole();
        $observation->update(['retail_premium_cents_per_kwh' => 9.99]);

        $this->artisan('retail-premiums:collect')->assertExitCode(0);
        $this->assertEqualsWithDelta(9.99, $observation->fresh()->retail_premium_cents_per_kwh, 0.0001);

        $this->artisan('retail-premiums:collect --overwrite')->assertExitCode(0);
        $this->assertEqualsWithDelta(0.50, $observation->fresh()->retail_premium_cents_per_kwh, 0.0001);
    }

    public function test_same_price_in_a_new_source_episode_starts_a_new_period(): void
    {
        $contract = $this->publishedSpotContract('versioned-spot', margin: 0.55, monthlyFee: 3.50);
        $this->artisan('retail-premiums:collect')->assertExitCode(0);
        $first = RetailPremiumObservation::sole();

        $this->publishVersion($contract, margin: 0.55, monthlyFee: 3.50, firstObserved: '2026-07-26');
        $this->artisan('retail-premiums:collect')->assertExitCode(0);

        $this->assertSame(2, RetailPremiumObservation::count());
        $recurrent = RetailPremiumObservation::query()->orderByDesc('first_observed_date')->firstOrFail();
        $this->assertNotSame($first->observation_key, $recurrent->observation_key);
        $this->assertSame('2026-07-26', $recurrent->first_observed_date->toDateString());
        $this->assertNotSame(
            $first->source_metadata['source_observation_id'],
            $recurrent->source_metadata['source_observation_id'],
        );
    }

    public function test_same_day_a_b_a_recurrence_keeps_two_a_records(): void
    {
        $contract = $this->publishedSpotContract('same-day-spot', margin: 0.55, monthlyFee: 3.50);
        $this->artisan('retail-premiums:collect')->assertExitCode(0);
        $first = RetailPremiumObservation::sole();
        $contract->refresh();
        $snapshotA = $contract->currentSourceObservation->sourceSnapshot;
        $interpretationA = $contract->publishedInterpretation;
        $pricingA = $contract->canonical_pricing;

        $this->publishVersion($contract, margin: 0.75, monthlyFee: 3.50, firstObserved: '2026-07-25');
        $observationA2 = ContractSourceObservation::create([
            'contract_id' => $contract->id,
            'source_snapshot_id' => $snapshotA->id,
            'first_observed_at' => '2026-07-25 18:00:00',
            'last_observed_at' => '2026-07-25 18:00:00',
        ]);
        $contract->update([
            'current_source_observation_id' => $observationA2->id,
            'published_interpretation_id' => $interpretationA->id,
            'canonical_pricing' => $pricingA,
        ]);

        $this->artisan('retail-premiums:collect')->assertExitCode(0);

        $this->assertSame(2, RetailPremiumObservation::count());
        $recurrent = RetailPremiumObservation::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame($first->first_observed_date->toDateString(), $recurrent->first_observed_date->toDateString());
        $this->assertNotSame($first->observation_key, $recurrent->observation_key);
        $this->assertNotSame(
            $first->source_metadata['source_observation_id'],
            $recurrent->source_metadata['source_observation_id'],
        );
    }

    public function test_a_changed_spot_price_starts_a_new_observation_period(): void
    {
        $contract = $this->publishedSpotContract('changing-spot', margin: 0.45, monthlyFee: 3.00);
        $this->artisan('retail-premiums:collect')->assertExitCode(0);

        $this->publishVersion($contract, margin: 0.65, monthlyFee: 3.00, firstObserved: '2026-07-26');
        $this->artisan('retail-premiums:collect')->assertExitCode(0);

        $this->assertSame(2, RetailPremiumObservation::count());
        $this->assertEqualsCanonicalizing(
            [0.45, 0.65],
            RetailPremiumObservation::query()->pluck('retail_premium_cents_per_kwh')->map(fn ($value) => (float) $value)->all(),
        );
    }

    public function test_command_records_outliers_and_flags_missing_fee_instead_of_dropping_them(): void
    {
        $this->publishedSpotContract('zero-spot', margin: 0.00, monthlyFee: null, vatStatus: 'unknown');

        $this->artisan('retail-premiums:collect')->assertExitCode(0);

        $observation = RetailPremiumObservation::sole();
        $this->assertEqualsWithDelta(0.0, $observation->retail_premium_cents_per_kwh, 0.0001);
        $this->assertNull($observation->retail_premium_with_fee_cents_per_kwh);
        $this->assertContains('monthly_fee_missing', $observation->quality_flags);
        $this->assertContains('zero_or_negative_retail_premium', $observation->quality_flags);
        $this->assertContains('vat_unknown', $observation->quality_flags);
    }

    public function test_dry_run_does_not_write_and_inactive_contracts_are_not_collected(): void
    {
        $active = $this->publishedSpotContract('active-spot', margin: 0.40, monthlyFee: 2.50);
        $inactive = $this->publishedSpotContract('inactive-spot', margin: 0.60, monthlyFee: 2.50);
        ActiveContract::query()->whereKey($inactive->id)->delete();

        $this->artisan("retail-premiums:collect --dry-run --contract={$active->id}")
            ->assertExitCode(0);

        $this->assertSame(0, RetailPremiumObservation::count());
    }

    public function test_scheduled_collection_checks_existing_financial_values_and_completes_once(): void
    {
        CarbonImmutable::setTestNow('2026-08-01 08:00 Europe/Helsinki');
        try {
            $this->publishedSpotContract('scheduled-spot', margin: 0.50, monthlyFee: 3.00);
            $this->artisan('retail-premiums:collect --as-of=2026-07-31')->assertSuccessful();
            $freshness = $this->createMock(MorningJobFreshnessService::class);
            $freshness->expects($this->once())->method('checkRetailPremium')
                ->willReturn(new MorningFreshnessResult([]));
            $this->app->instance(MorningJobFreshnessService::class, $freshness);
            $this->artisan('retail-premiums:collect --scheduled')->assertSuccessful();
            $this->artisan('retail-premiums:collect --scheduled')->assertSuccessful();
            $this->assertDatabaseCount('retail_premium_observations', 1);
            $this->assertTrue(DataFreshnessCheckpoint::where('key', 'morning_retail')
                ->whereDate('effective_date', '2026-08-01')->sole()->metadata['scheduled_complete']);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_scheduled_collection_accepts_the_mysql_four_decimal_read_back_of_a_midpoint_value(): void
    {
        // Production 2026-12-18: 6.01 × 1.255 = 7.542549999999999 is bound as the string "7.54255"
        // and MySQL's decimal(9,4) stores 7.5426, while round(…, 4) of the computed value is 7.5425.
        // The check read the new row back, saw a difference and failed the whole morning collection.
        // SQLite does not round decimal columns, so a test-only trigger stores what MySQL stores.
        CarbonImmutable::setTestNow('2026-07-26 08:00 Europe/Helsinki');
        try {
            $this->publishedSpotContract('rounding-edge-spot', margin: 6.01 * 1.255, monthlyFee: 3.00);
            DB::statement("CREATE TRIGGER simulate_mysql_decimal_read_back AFTER INSERT ON retail_premium_observations
                WHEN NEW.contract_id = 'rounding-edge-spot'
                BEGIN UPDATE retail_premium_observations SET retail_premium_cents_per_kwh = 7.5426 WHERE id = NEW.id; END");
            $freshness = $this->createMock(MorningJobFreshnessService::class);
            $freshness->method('checkRetailPremium')->willReturn(new MorningFreshnessResult([]));
            $this->app->instance(MorningJobFreshnessService::class, $freshness);

            $this->artisan('retail-premiums:collect --scheduled')->assertSuccessful();

            $checkpoint = DataFreshnessCheckpoint::where('key', 'morning_retail')->whereDate('effective_date', '2026-07-26')->sole();
            $this->assertSame('ready', $checkpoint->status);
            $this->assertSame(7.5426, RetailPremiumObservation::sole()->retail_premium_cents_per_kwh);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_scheduled_collection_still_rejects_a_stored_value_one_unit_off_in_the_fourth_decimal(): void
    {
        CarbonImmutable::setTestNow('2026-08-01 08:00 Europe/Helsinki');
        try {
            $this->publishedSpotContract('fourth-decimal-spot', margin: 0.50, monthlyFee: 3.00);
            $this->artisan('retail-premiums:collect --as-of=2026-07-31')->assertSuccessful();
            RetailPremiumObservation::sole()->update(['retail_premium_cents_per_kwh' => 0.5001]);
            $freshness = $this->createMock(MorningJobFreshnessService::class);
            $freshness->method('checkRetailPremium')->willReturn(new MorningFreshnessResult([]));
            $this->app->instance(MorningJobFreshnessService::class, $freshness);

            $this->artisan('retail-premiums:collect --scheduled')
                ->expectsOutputToContain('differs in retail_premium_cents_per_kwh')
                ->assertSuccessful();

            $this->assertDatabaseHas('data_freshness_checkpoints', ['key' => 'morning_retail', 'effective_date' => '2026-08-01', 'status' => 'failed']);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_scheduled_collection_does_not_certify_or_overwrite_incompatible_existing_output(): void
    {
        CarbonImmutable::setTestNow('2026-08-01 08:00 Europe/Helsinki');
        try {
            $this->publishedSpotContract('incompatible-spot', margin: 0.50, monthlyFee: 3.00);
            $this->artisan('retail-premiums:collect --as-of=2026-07-31')->assertSuccessful();
            RetailPremiumObservation::sole()->update(['retail_premium_cents_per_kwh' => 9.99]);
            $freshness = $this->createMock(MorningJobFreshnessService::class);
            $freshness->method('checkRetailPremium')->willReturn(new MorningFreshnessResult([]));
            $this->app->instance(MorningJobFreshnessService::class, $freshness);
            $this->artisan('retail-premiums:collect --scheduled')->assertSuccessful();
            $this->artisan('retail-premiums:collect --scheduled')->assertSuccessful();
            $this->assertDatabaseHas('data_freshness_checkpoints', ['key' => 'morning_retail', 'effective_date' => '2026-08-01', 'status' => 'failed']);
            $this->assertEqualsWithDelta(9.99, RetailPremiumObservation::sole()->retail_premium_cents_per_kwh, 0.0001);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_scheduled_republication_of_the_same_episode_keeps_original_interpretation_provenance(): void
    {
        CarbonImmutable::setTestNow('2026-07-26 08:00 Europe/Helsinki');
        try {
            $contract = $this->publishedSpotContract('republished-spot', margin: 0.50, monthlyFee: 3.00);
            $this->artisan('retail-premiums:collect --as-of=2026-07-25')->assertSuccessful();
            $original = RetailPremiumObservation::sole();
            $interpretation = $contract->publishedInterpretation->replicate();
            $interpretation->analysis_fingerprint = hash('sha256', 'new-analysis');
            $interpretation->published_at = '2026-07-26 06:05:00';
            $interpretation->save();
            $contract->update(['published_interpretation_id' => $interpretation->id]);
            $contract->currentSourceObservation->update(['last_observed_at' => '2026-07-26 06:00:00']);
            $freshness = $this->createMock(MorningJobFreshnessService::class);
            $freshness->method('checkRetailPremium')->willReturn(new MorningFreshnessResult([]));
            $this->app->instance(MorningJobFreshnessService::class, $freshness);

            $this->artisan('retail-premiums:collect --scheduled')->assertSuccessful();
            $stored = RetailPremiumObservation::sole();
            $this->assertSame($original->id, $stored->id);
            $this->assertSame($original->published_interpretation_id, $stored->published_interpretation_id);
            $this->assertNotSame($interpretation->id, $stored->published_interpretation_id);
            $this->assertSame('2026-07-26', $stored->last_observed_date->toDateString());
            $this->assertTrue(DataFreshnessCheckpoint::where('key', 'morning_retail')
                ->whereDate('effective_date', '2026-07-26')->sole()->metadata['scheduled_complete']);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_scheduled_reinterpretation_with_rewritten_label_and_evidence_completes_without_changing_stored_row(): void
    {
        // Production 2026-09-21..10-16: a schema-v4 reinterpretation of the same payload rewrote the
        // phase label and evidence quotes, and every scheduled run stopped at that row.
        CarbonImmutable::setTestNow('2026-07-26 08:00 Europe/Helsinki');
        try {
            $contract = $this->publishedSpotContract('relabelled-spot', margin: 0.50, monthlyFee: 3.00);
            $this->artisan('retail-premiums:collect --as-of=2026-07-25')->assertSuccessful();
            $original = RetailPremiumObservation::sole();
            $this->republishSameEpisode($contract, function (array $pricing): array {
                $pricing['phases'][0]['label'] = 'Nykyinen spot-hinnoittelu';
                foreach ($pricing['phases'][0]['components'] as $index => $component) {
                    $pricing['phases'][0]['components'][$index]['source_kind'] = 'both';
                    $pricing['phases'][0]['components'][$index]['evidence'][] = ['source' => 'extra_information_fi', 'quote' => 'Pörssihinta + marginaali.'];
                }

                return $pricing;
            });

            $this->artisan('retail-premiums:collect --scheduled')->assertSuccessful();

            $stored = RetailPremiumObservation::sole();
            $this->assertSame($original->id, $stored->id);
            $this->assertSame($original->published_interpretation_id, $stored->published_interpretation_id);
            $this->assertSame('Current price', $stored->phase_label);
            $this->assertEquals($original->energy_components, $stored->energy_components);
            $this->assertSame('2026-07-26', $stored->last_observed_date->toDateString());
            $checkpoint = DataFreshnessCheckpoint::where('key', 'morning_retail')->whereDate('effective_date', '2026-07-26')->sole();
            $this->assertSame('ready', $checkpoint->status);
            $this->assertTrue($checkpoint->metadata['scheduled_complete']);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    public function test_scheduled_reinterpretation_that_changes_an_unsigned_component_amount_still_requires_inspection(): void
    {
        CarbonImmutable::setTestNow('2026-07-26 08:00 Europe/Helsinki');
        try {
            $contract = $this->publishedSpotContract('unsigned-change-spot', margin: 0.50, monthlyFee: 3.00);
            $pricing = $contract->canonical_pricing;
            $pricing['phases'][0]['components'][] = ['component_type' => 'one_time_fee', 'amount' => 10.0, 'normal_amount' => null,
                'unit' => 'eur', 'vat_status' => 'included', 'price_role' => 'current', 'source_kind' => 'structured', 'evidence' => []];
            $contract->update(['canonical_pricing' => $pricing]);
            $this->artisan('retail-premiums:collect --as-of=2026-07-25')->assertSuccessful();
            $this->republishSameEpisode($contract, function (array $pricing): array {
                $pricing['phases'][0]['label'] = 'Nykyinen hinta';
                $pricing['phases'][0]['components'][2]['amount'] = 25.0;

                return $pricing;
            });

            $this->artisan('retail-premiums:collect --scheduled')
                ->expectsOutputToContain('differs in energy_components')
                ->assertSuccessful();

            $this->assertDatabaseHas('data_freshness_checkpoints', ['key' => 'morning_retail', 'effective_date' => '2026-07-26', 'status' => 'failed']);
            $this->assertSame('Current price', RetailPremiumObservation::sole()->phase_label);
            $this->assertSame('2026-07-25', RetailPremiumObservation::sole()->last_observed_date->toDateString());
        } finally {
            CarbonImmutable::setTestNow();
        }
    }

    /** Publish a new interpretation of the same snapshot and episode, with ready freshness. */
    private function republishSameEpisode(ElectricityContract $contract, callable $rewrite): void
    {
        $contract->refresh();
        $pricing = $rewrite($contract->canonical_pricing);
        $interpretation = $contract->publishedInterpretation->replicate();
        $interpretation->analysis_fingerprint = hash('sha256', 'reinterpretation');
        $interpretation->schema_version = 'schema-v4';
        $interpretation->output = ['pricing' => $pricing, 'confidence' => ['pricing' => 'high']];
        $interpretation->published_at = '2026-07-26 06:05:00';
        $interpretation->save();
        $contract->update(['published_interpretation_id' => $interpretation->id, 'canonical_pricing' => $pricing]);
        $contract->currentSourceObservation->update(['last_observed_at' => '2026-07-26 06:00:00']);
        $freshness = $this->createMock(MorningJobFreshnessService::class);
        $freshness->method('checkRetailPremium')->willReturn(new MorningFreshnessResult([]));
        $this->app->instance(MorningJobFreshnessService::class, $freshness);
    }

    private function publishedSpotContract(
        string $id,
        float $margin,
        ?float $monthlyFee,
        string $vatStatus = 'included',
    ): ElectricityContract {
        Company::firstOrCreate(['name' => 'Premium Energy']);
        $contract = ElectricityContract::create([
            'id' => $id,
            'company_name' => 'Premium Energy',
            'name' => $id,
            'contract_type' => 'OpenEnded',
            'metering' => 'General',
            'pricing_model' => 'Spot',
            'target_group' => 'Household',
            'availability_is_national' => true,
        ]);
        ActiveContract::create(['id' => $contract->id]);
        $this->publishVersion($contract, $margin, $monthlyFee, $vatStatus, '2026-07-25');

        return $contract->fresh();
    }

    private function publishVersion(
        ElectricityContract $contract,
        float $margin,
        ?float $monthlyFee,
        string $vatStatus = 'included',
        string $firstObserved = '2026-07-25',
    ): void {
        $pricing = $this->pricing($margin, $monthlyFee, $vatStatus);
        $snapshot = ContractSourceSnapshot::create([
            'contract_id' => $contract->id,
            'source_fingerprint' => hash('sha256', $contract->id.$margin.$monthlyFee.$firstObserved.microtime(true)),
            'source_payload' => ['id' => $contract->id, 'price' => $margin],
            'first_observed_at' => $firstObserved.' 06:00:00',
            'last_observed_at' => $firstObserved.' 06:00:00',
        ]);
        $observation = ContractSourceObservation::create([
            'contract_id' => $contract->id,
            'source_snapshot_id' => $snapshot->id,
            'first_observed_at' => $firstObserved.' 06:00:00',
            'last_observed_at' => $firstObserved.' 06:00:00',
        ]);
        // Deliberately preserve pre-rollout interpretation provenance. Retail-premium
        // collection must continue to read a currently published legacy version while
        // the schema-v4 reinterpretation stage is pending.
        $interpretation = ContractInterpretation::create([
            'contract_id' => $contract->id,
            'source_snapshot_id' => $snapshot->id,
            'analysis_fingerprint' => hash('sha256', $snapshot->source_fingerprint.'analysis'),
            'status' => ContractInterpretation::STATUS_PUBLISHED,
            'schema_version' => 'schema-v3',
            'prompt_version' => 'prompt-v17',
            'validator_version' => 'validator-v14',
            'provider' => 'test',
            'model' => 'test-model',
            'output' => [
                'pricing' => $pricing,
                'confidence' => ['pricing' => 'high'],
            ],
            'published_at' => $firstObserved.' 06:05:00',
        ]);

        $contract->update([
            'current_source_observation_id' => $observation->id,
            'published_interpretation_id' => $interpretation->id,
            'canonical_pricing' => $pricing,
            'canonical_source_consistency' => ['structured_pricing_status' => 'complete'],
            'canonical_calculation' => ['status' => 'estimate_required'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function pricing(float $margin, ?float $monthlyFee, string $vatStatus): array
    {
        $components = [[
            'component_type' => 'spot_margin',
            'amount' => $margin,
            'normal_amount' => null,
            'unit' => 'cents_per_kwh',
            'vat_status' => $vatStatus,
            'price_role' => 'current',
            'source_kind' => 'structured',
            'evidence' => [['source' => 'components[0].price', 'quote' => "margin={$margin}"]],
        ]];

        if ($monthlyFee !== null) {
            $components[] = [
                'component_type' => 'monthly_fee',
                'amount' => $monthlyFee,
                'normal_amount' => null,
                'unit' => 'eur_per_month',
                'vat_status' => $vatStatus,
                'price_role' => 'current',
                'source_kind' => 'structured',
                'evidence' => [['source' => 'components[1].price', 'quote' => "fee={$monthlyFee}"]],
            ];
        }

        return [
            'phases' => [[
                'label' => 'Current price',
                'phase_kind' => 'current_structured',
                'starts' => ['kind' => 'date', 'value' => '2026-07-01'],
                'ends' => ['kind' => 'date', 'value' => '2026-07-31'],
                'components' => $components,
                'evidence' => [],
            ]],
            'recurring_schedule' => [
                'present' => false,
                'cadence' => 'none',
                'current_period_start' => null,
                'current_period_end' => null,
            ],
            'consumption_effect' => ['present' => false],
        ];
    }
}
