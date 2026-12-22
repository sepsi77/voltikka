<?php

namespace Tests\Feature;

use App\Livewire\ContractPriceStatistics;
use App\Services\CompanyListCacheService;
use App\Services\ContractListCacheService;
use App\Services\ContractStatistics\SellerSetEnergyPriceIndexService;
use Illuminate\Cache\Events\CacheMissed;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function test_the_preview_shows_what_changes_per_segment(): void
    {
        $this->seedMixedIndexChange(self::DATE);
        $this->previewDigest(self::DATE);
        $this->assertSame([
            'stored rows: 2, new rows: 2',
            'replaced seller_set_fixed_term: 5.1234 -> 9.0000',
            'added seller_set_hybrid_base: none -> 7.0000',
            'removed seller_set_open_ended: 6.5000 -> none',
        ], $this->previewedChanges());

        $this->assertSame(0, $this->indexCommand(['--date' => self::DATE, '--apply' => true]));
        $this->previewDigest(self::DATE);
        $this->assertSame([
            'stored rows: 2, new rows: 2',
            'unchanged seller_set_fixed_term: 9.0000 -> 9.0000',
            'unchanged seller_set_hybrid_base: 7.0000 -> 7.0000',
        ], $this->previewedChanges());
    }

    public function test_the_preview_shows_a_missing_value_and_extra_decimals_as_they_are_stored(): void
    {
        $this->seedMixedIndexChange(self::DATE);
        $this->assertSame(0, $this->indexCommand(['--date' => self::DATE, '--apply' => true]));
        $values = DB::table('contract_price_daily_statistics')->where('metric_key', SellerSetEnergyPriceIndexService::METRIC_KEY);
        (clone $values)->where('segment_key', 'seller_set_fixed_term')->update(['avg_value' => 9.00001]);
        (clone $values)->where('segment_key', 'seller_set_hybrid_base')->update(['avg_value' => null]);

        $this->assertSame([
            'stored rows: 2, new rows: 2',
            'replaced seller_set_fixed_term: 9.00001 -> 9.0000',
            'replaced seller_set_hybrid_base: null -> 7.0000',
        ], $this->previewedChanges());
    }

    public function test_the_preview_shows_a_change_that_only_removes_rows(): void
    {
        $this->seedIndexEvidence(self::DATE, 'f1', 'fixed_term', 8.0); // One supplier is too few for a family.
        $this->storeIndexRow(self::DATE, SellerSetEnergyPriceIndexService::SEGMENT_OVERALL, 5.5);
        $this->storeIndexRow(self::DATE, SellerSetEnergyPriceIndexService::SEGMENT_FIXED_TERM, 5.0);
        $digest = $this->previewDigest(self::DATE);
        $this->assertSame([
            'stored rows: 2, new rows: 0',
            'removed seller_set_fixed_term: 5.0000 -> none',
            'removed seller_set_overall: 5.5000 -> none',
        ], $this->previewedChanges());
        $this->assertSame(0, $this->applyOperation(self::DATE, self::OPERATION, $digest));
        $this->assertSame([], $this->statisticsRows());
    }

    public function test_apply_rolls_back_when_the_database_stores_other_values_than_the_preview(): void
    {
        $this->seedMixedIndexChange(self::DATE);
        $rows = $this->statisticsRows();
        $digest = $this->previewDigest(self::DATE);
        DB::statement('CREATE TRIGGER change_value AFTER INSERT ON contract_price_daily_statistics BEGIN
            UPDATE contract_price_daily_statistics SET avg_value = avg_value + 0.0001 WHERE id = NEW.id; END');
        $this->assertSame(1, $this->applyOperation(self::DATE, self::OPERATION, $digest));
        $this->assertStringContainsString('nothing was changed', Artisan::output());
        $this->assertSame($rows, $this->statisticsRows());
        $this->assertSame(0, DB::table('seller_set_index_operations')->count());
    }

    public function test_apply_refuses_when_equal_offers_of_one_supplier_swap_eligibility(): void
    {
        $this->seedMixedIndexChange(self::DATE);
        $this->seedIndexEvidence(self::DATE, 'f1b', 'fixed_term', 8.0, company: 'Company f1');
        $setNational = fn (string $id, bool $national) => DB::table('electricity_contracts')->where('id', $id)->update(['availability_is_national' => $national]);
        $setNational('f1b', false);
        $rows = $this->statisticsRows();
        $digest = $this->previewDigest(self::DATE);

        $setNational('f1', false);
        $setNational('f1b', true);
        $this->assertSame(1, $this->applyOperation(self::DATE, self::OPERATION, $digest));
        $this->assertStringContainsString('digest does not match', Artisan::output());
        $this->assertSame($rows, $this->statisticsRows());
    }

    public function test_another_metric_of_the_date_is_independent(): void
    {
        $this->assertAnotherMetricIsIndependent(self::DATE, self::OPERATION);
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
        $digest = $this->seedPublicIndexChange();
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

    /** @return array<string, array{string}> */
    public static function publicCacheKeys(): array
    {
        return [
            'statistics page' => ['contract-price-statistics:view-data:'],
            'insight fingerprint' => ['contract-market-insight:fingerprint:'],
            'insight payload' => ['contract-market-insight:v'],
            'listing' => ['seo-contracts-list:view-data:'],
        ];
    }

    /** The undo restores the old IDs and times. A key made only from them would find the applied payload. */
    #[DataProvider('publicCacheKeys')]
    public function test_a_payload_built_across_an_apply_is_not_served_after_the_undo(string $keyPrefix): void
    {
        $digest = $this->seedPublicIndexChange();
        $applied = false;
        Event::listen(CacheMissed::class, function (CacheMissed $event) use ($keyPrefix, $digest, &$applied): void {
            if (! $applied && str_starts_with($event->key, $keyPrefix) && ! str_ends_with($event->key, ':lock')) {
                $applied = true;
                $this->assertSame(0, $this->applyOperation(self::DATE, self::OPERATION, $digest), Artisan::output());
            }
        });
        $this->publicIndexComparison();
        $this->assertTrue($applied);

        $this->assertSame(0, $this->indexCommand(['--undo' => self::OPERATION, '--apply' => true]));
        $this->assertPublicIndexComparison(8.0, 50.0);
    }

    public function test_a_mounted_chart_is_replaced_only_when_its_values_changed(): void
    {
        $digest = $this->seedPublicIndexChange();
        $page = Livewire::test(ContractPriceStatistics::class);
        $chartKey = function () use ($page): string {
            $this->assertSame(1, preg_match('/wire:key="(seller-set-index-[^"]+)"/', $page->call('$refresh')->html(), $match));

            return $match[1];
        };
        $before = $chartKey();
        $this->assertSame($before, $chartKey());
        $this->assertSame(0, $this->applyOperation(self::DATE, self::OPERATION, $digest));
        $this->assertNotSame($before, $chartKey());
        $this->assertSame(0, $this->indexCommand(['--undo' => self::OPERATION, '--apply' => true]));
        $this->assertSame($before, $chartKey());
    }

    /** Index 8 on the test date, 10 from its evidence, and 12 thirty days later: +50 % becomes +20 %. */
    private function seedPublicIndexChange(): string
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
        app(ContractListCacheService::class)->refresh(app(CompanyListCacheService::class));

        return $digest;
    }

    /** @return list<string> */
    private function previewedChanges(): array
    {
        $this->indexCommand(['--date' => self::DATE]);

        return array_values(array_filter(
            array_map(trim(...), explode("\n", Artisan::output())),
            fn (string $line): bool => str_starts_with($line, 'stored rows') || str_contains($line, ' -> '),
        ));
    }

    private function assertPublicIndexComparison(float $value, float $change): void
    {
        $label = '+'.number_format($change, 1, ',', '').' %';
        $this->assertSame(
            ['page' => [$value, $change], 'csv' => $value, 'listing' => $label],
            $this->publicIndexComparison(),
        );
    }

    /**
     * What visitors get: the statistics page, its CSV, and the pill of the cached listing.
     *
     * @return array{page: array{float, float}, csv: float, listing: string}
     */
    private function publicIndexComparison(): array
    {
        app()->forgetScopedInstances();
        $page = Livewire::test(ContractPriceStatistics::class)->viewData('sellerSetEnergyPriceIndexPayload');

        $response = $this->get('/sahkosopimus/tilastot.csv')->assertOk();
        $this->assertStringContainsString('no-cache', $response->headers->get('Cache-Control'));
        $lines = array_map(fn (string $line): array => str_getcsv($line, escape: ''), explode("\n", $response->streamedContent()));
        $header = collect($lines)->sole(fn (array $line): bool => $line[0] === 'date');
        $row = collect($lines)->sole(fn (array $line): bool => $line[0] === self::DATE && $line[1] === 'seller_set_overall');

        // The listing uses its prepared-data cache only outside the testing environment.
        $environment = $this->app->environment();
        $this->app['env'] = 'production';
        try {
            $listing = $this->get('/sahkosopimus')->assertOk()->getContent();
        } finally {
            $this->app['env'] = $environment;
        }
        $this->assertSame(1, preg_match('/<span class="vk-index-number">([^<]+)</', $listing, $match));

        return [
            'page' => [$page['comparison_value'], $page['delta_30d_pct']],
            'csv' => (float) array_combine($header, $row)['avg'],
            'listing' => $match[1],
        ];
    }
}
