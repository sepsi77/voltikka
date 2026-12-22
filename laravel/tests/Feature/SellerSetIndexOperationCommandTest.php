<?php

namespace Tests\Feature;

use App\Livewire\ContractPriceStatistics;
use App\Services\ContractMarketInsights\ContractMarketInsightService;
use App\Services\ContractStatistics\SellerSetEnergyPriceIndexService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\SeedsSellerSetIndexEvidence;
use Tests\TestCase;

class SellerSetIndexOperationCommandTest extends TestCase
{
    use RefreshDatabase;
    use SeedsSellerSetIndexEvidence;

    private const DATE = '2026-08-01';

    private const OPERATION = '0b5f6a52-0f0e-4d6b-9a5e-6f2f3f1c9a01';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-08-20 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_apply_and_undo_restore_the_exact_rows_with_ids_and_times(): void
    {
        $this->seedMixedIndexChange(self::DATE);
        $this->storeIndexRow('2026-08-02', SellerSetEnergyPriceIndexService::SEGMENT_FIXED_TERM, 4.0);
        $before = $this->statisticsRows();
        $digest = $this->previewDigest(self::DATE);
        $this->assertSame($before, $this->statisticsRows());
        $this->travel(1)->hours();
        $this->assertSame($digest, $this->previewDigest(self::DATE), 'The clock is not part of the digest.');

        $this->assertSame(0, $this->applyOperation(self::DATE, self::OPERATION, $digest));
        $this->assertStringContainsString('state=applied', Artisan::output());
        $applied = $this->statisticsRows();
        $this->assertSame(
            ['seller_set_fixed_term' => 9.0, 'seller_set_hybrid_base' => 7.0],
            DB::table('contract_price_daily_statistics')->where('stat_date', '<', '2026-08-02')
                ->orderBy('segment_key')->pluck('avg_value', 'segment_key')->map(fn ($value) => (float) $value)->all(),
        );
        $this->assertContains($before[2], $applied, 'Another date must stay unchanged.');

        $this->travel(1)->hours();
        $this->assertSame(0, $this->indexCommand(['--undo' => self::OPERATION]));
        $this->assertStringContainsString('Dry run', Artisan::output());
        $this->assertSame($applied, $this->statisticsRows());

        $this->assertSame(0, $this->indexCommand(['--undo' => self::OPERATION, '--apply' => true]));
        $this->assertStringContainsString('state=undone', $output = Artisan::output());
        $this->assertStringNotContainsString('5.1234', $output, 'Rows stay in the database.');
        $this->assertSame($before, $this->statisticsRows());

        $operation = DB::table('seller_set_index_operations')->sole();
        $this->travel(1)->hours();
        $this->assertSame(0, $this->indexCommand(['--undo' => self::OPERATION, '--apply' => true]));
        $this->assertStringContainsString('Already undone', Artisan::output());
        $this->assertSame($before, $this->statisticsRows());
        $this->assertEquals($operation, DB::table('seller_set_index_operations')->sole());
    }

    public function test_repeat_reports_the_recorded_result_and_other_parameters_are_refused(): void
    {
        $this->seedMixedIndexChange(self::DATE);
        $digest = $this->previewDigest(self::DATE);
        $this->assertSame(0, $this->applyOperation(self::DATE, self::OPERATION, $digest));
        $applied = $this->statisticsRows();
        $this->travel(1)->hours();

        $this->assertSame(0, $this->applyOperation(self::DATE, strtoupper(self::OPERATION), $digest));
        $this->assertStringContainsString('Already applied', Artisan::output());
        $this->assertSame(1, $this->applyOperation(self::DATE, self::OPERATION, str_repeat('a', 64)));
        $this->assertSame(1, $this->applyOperation('2026-08-02', self::OPERATION, $digest));
        $this->assertStringContainsString('another date or digest', Artisan::output());
        $this->assertSame($applied, $this->statisticsRows());

        $this->assertSame(0, $this->indexCommand(['--undo' => self::OPERATION, '--apply' => true]));
        $restored = $this->statisticsRows();
        $this->assertSame(1, $this->applyOperation(self::DATE, self::OPERATION, $digest));
        $this->assertStringContainsString('already undone', Artisan::output());
        $this->assertSame($restored, $this->statisticsRows());
        $this->assertSame(1, DB::table('seller_set_index_operations')->count());
    }

    public function test_apply_refuses_when_evidence_stored_rows_or_method_changed_after_the_preview(): void
    {
        $this->seedMixedIndexChange(self::DATE);
        $changes = [
            'a stored value' => fn () => DB::table('contract_price_daily_statistics')->where('segment_key', 'seller_set_open_ended')->update(['avg_value' => 6.6]),
            'only the time of a stored row' => fn () => DB::table('contract_price_daily_statistics')->where('segment_key', 'seller_set_open_ended')->update(['updated_at' => '2026-08-20 11:11:11']),
            'an evidence row with the same price' => fn () => DB::table('contract_interpretations')->where('contract_id', 'f2')->update(['id' => 9999]),
            'a price inside the same median' => fn () => $this->seedIndexEvidence(self::DATE, 'h2', 'hybrid_base', 7.0),
            'the active method' => fn () => config()->set('contract_statistics.annual_cost.active_method_version', 'annual_cost_as_of_v3'),
        ];
        foreach ($changes as $name => $change) {
            $digest = $this->previewDigest(self::DATE);
            $change();
            $rows = $this->statisticsRows();
            $this->assertSame(1, $this->applyOperation(self::DATE, self::OPERATION, $digest), $name);
            $this->assertStringContainsString('digest does not match', Artisan::output(), $name);
            $this->assertSame($rows, $this->statisticsRows(), $name);
        }
        $this->assertSame(0, DB::table('seller_set_index_operations')->count());
    }

    public function test_undo_refuses_after_a_changed_removed_or_added_row(): void
    {
        $this->seedMixedIndexChange(self::DATE);
        $this->assertSame(0, $this->applyOperation(self::DATE, self::OPERATION, $this->previewDigest(self::DATE)));
        $applied = $this->statisticsRows();
        $table = fn () => DB::table('contract_price_daily_statistics');
        $changes = [
            fn () => $table()->where('segment_key', 'seller_set_fixed_term')->update(['avg_value' => 9.1]),
            fn () => $table()->where('segment_key', 'seller_set_fixed_term')->delete(),
            fn () => $this->storeIndexRow(self::DATE, SellerSetEnergyPriceIndexService::SEGMENT_MARKET_RESET, 5.0),
        ];
        foreach ($changes as $change) {
            $change();
            $rows = $this->statisticsRows();
            foreach ([[], ['--apply' => true]] as $mode) {
                $this->assertSame(1, $this->indexCommand(['--undo' => self::OPERATION, ...$mode]));
                $this->assertStringContainsString('nothing was changed', Artisan::output());
                $this->assertSame($rows, $this->statisticsRows());
                $this->assertSame('applied', DB::table('seller_set_index_operations')->value('state'));
            }
            $table()->delete();
            $table()->insert($applied);
        }
        $this->assertSame(0, $this->indexCommand(['--undo' => self::OPERATION, '--apply' => true]));
    }

    public function test_undo_works_for_a_date_without_earlier_rows(): void
    {
        $this->seedIndexEvidence(self::DATE, 'h1', 'hybrid_base', 7.0);
        $this->assertSame(0, $this->applyOperation(self::DATE, self::OPERATION, $this->previewDigest(self::DATE)));
        $this->assertCount(1, $this->statisticsRows());
        $this->assertSame(0, $this->indexCommand(['--undo' => self::OPERATION, '--apply' => true]));
        $this->assertSame([], $this->statisticsRows());
    }

    /** The current daily writer and older rows store the SQLite date with and without a time. */
    public function test_both_stored_date_forms_belong_to_the_same_date(): void
    {
        $this->seedMixedIndexChange(self::DATE);
        DB::table('contract_price_daily_statistics')->where('segment_key', 'seller_set_fixed_term')->update(['stat_date' => self::DATE]);
        DB::table('contract_price_daily_statistics')->where('segment_key', 'seller_set_open_ended')->update(['stat_date' => self::DATE.' 00:00:00']);
        $before = $this->statisticsRows();
        $this->assertSame(0, $this->applyOperation(self::DATE, self::OPERATION, $this->previewDigest(self::DATE)));
        $this->assertCount(2, json_decode(DB::table('seller_set_index_operations')->value('before_rows'), true));
        $this->assertCount(2, $this->statisticsRows());
        $this->assertSame(0, $this->indexCommand(['--undo' => self::OPERATION, '--apply' => true]));
        $this->assertSame($before, $this->statisticsRows());
    }

    public function test_apply_without_an_operation_stays_the_manual_path(): void
    {
        $this->seedMixedIndexChange(self::DATE);
        $this->assertSame(0, $this->indexCommand(['--date' => self::DATE, '--apply' => true]));
        $this->assertStringNotContainsString('digest', Artisan::output());
        $this->assertCount(2, $this->statisticsRows());
        $this->assertSame(0, DB::table('seller_set_index_operations')->count());
    }

    public function test_incomplete_or_mixed_options_are_refused_without_a_write(): void
    {
        $this->seedMixedIndexChange(self::DATE);
        $digest = $this->previewDigest(self::DATE);
        $rows = $this->statisticsRows();
        $full = ['--date' => self::DATE, '--apply' => true, '--operation' => self::OPERATION, '--digest' => $digest];
        $cases = [
            array_diff_key($full, ['--apply' => 1]),
            array_diff_key($full, ['--operation' => 1]),
            array_diff_key($full, ['--digest' => 1]),
            array_diff_key($full, ['--date' => 1]),
            ['--from' => self::DATE, '--to' => self::DATE] + array_diff_key($full, ['--date' => 1]),
            ['--from' => self::DATE] + $full,
            ['--operation' => 'not-a-uuid'] + $full,
            ['--digest' => 'abc'] + $full,
            ['--operation' => ''] + array_diff_key($full, ['--digest' => 1]),
            ['--undo' => self::OPERATION] + $full,
            ['--undo' => '', '--date' => self::DATE, '--apply' => true],
            ['--undo' => 'not-a-uuid', '--apply' => true],
            ['--undo' => '11111111-1111-4111-8111-111111111111', '--apply' => true],
        ];
        foreach ($cases as $index => $options) {
            $this->assertSame(1, $this->indexCommand($options), 'Case '.$index);
        }
        $this->assertSame($rows, $this->statisticsRows());
        $this->assertSame(0, DB::table('seller_set_index_operations')->count());
    }

    public function test_a_database_failure_rolls_back_and_prints_no_row_values(): void
    {
        $this->seedMixedIndexChange(self::DATE);
        $digest = $this->previewDigest(self::DATE);
        $rows = $this->statisticsRows();
        DB::statement("CREATE TRIGGER fail_operation BEFORE INSERT ON seller_set_index_operations BEGIN SELECT RAISE(ABORT, 'stop'); END");
        $this->assertSame(1, $this->applyOperation(self::DATE, self::OPERATION, $digest));
        $output = Artisan::output();
        $this->assertStringContainsString(QueryException::class, $output);
        $this->assertStringContainsString('SQLSTATE 23000', $output);
        $this->assertStringNotContainsString('5.1234', $output);
        $this->assertSame($rows, $this->statisticsRows());
    }

    /**
     * A row of another date that is written after the apply keeps the newest date and update time equal
     * before and after the undo. The page and the pill must still see that the older date has changed.
     */
    public function test_statistics_page_csv_and_pill_follow_an_apply_and_an_undo(): void
    {
        config()->set('canonical_pricing.enabled', true);
        app()->forgetScopedInstances();
        Cache::flush();
        foreach (['fixed_term', 'open_ended', 'market_reset'] as $family) {
            foreach ([1, 2, 3] as $number) {
                $this->seedIndexEvidence(self::DATE, $family.$number, $family, 10.0);
            }
        }
        foreach (['overall', 'fixed_term', 'open_ended', 'market_reset'] as $segment) {
            $this->storeIndexRow(self::DATE, 'seller_set_'.$segment, 8.0);
        }
        $digest = $this->previewDigest(self::DATE);
        $this->travelTo('2026-08-31 10:00:00');
        $this->storeIndexRow('2026-08-31', SellerSetEnergyPriceIndexService::SEGMENT_OVERALL, 12.0);
        $this->assertPublicIndexComparison(8.0, 50.0);

        $this->travel(1)->minutes();
        $this->assertSame(0, $this->applyOperation(self::DATE, self::OPERATION, $digest));
        $this->assertPublicIndexComparison(10.0, 20.0);

        $this->travel(11)->minutes();
        DB::table('contract_price_daily_statistics')->where('stat_date', '>', '2026-08-30')->update(['updated_at' => now()]);
        $this->assertPublicIndexComparison(10.0, 20.0);

        $this->travel(1)->minutes();
        $this->assertSame(0, $this->indexCommand(['--undo' => self::OPERATION, '--apply' => true]));
        $this->assertPublicIndexComparison(8.0, 50.0);
    }

    private function assertPublicIndexComparison(float $value, float $change): void
    {
        app()->forgetScopedInstances();
        $page = Livewire::test(ContractPriceStatistics::class)->viewData('sellerSetEnergyPriceIndexPayload');
        $this->assertSame([$value, $change], [$page['comparison_value'], $page['delta_30d_pct']], 'Statistics page');

        $rows = array_filter(
            explode("\n", $this->get('/sahkosopimus/tilastot.csv')->assertOk()->streamedContent()),
            fn (string $row): bool => str_contains($row, self::DATE) && str_contains($row, 'seller_set_overall'),
        );
        $this->assertCount(1, $rows);
        $this->assertContains($value, array_map(floatval(...), str_getcsv(array_values($rows)[0], escape: '')), 'CSV');

        $trend = app(ContractMarketInsightService::class)->insight(null, 5000)['trend'];
        $this->assertSame(self::DATE, $trend['previous_as_of']);
        $this->assertEqualsWithDelta($change, $trend['change_percent'], 0.05, 'Market pill');
    }
}
