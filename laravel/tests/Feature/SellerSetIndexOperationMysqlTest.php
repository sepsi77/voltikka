<?php

namespace Tests\Feature;

use App\Services\ContractStatistics\SellerSetEnergyPriceIndexService;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\Concerns\SeedsSellerSetIndexEvidence;
use Tests\TestCase;

/**
 * The reversible index apply on the production MySQL version. Run it with
 * scripts/test-mysql-release-paths.sh, which starts a throwaway migrated server. The host, user and
 * database name are fixed, so that these tests, which delete rows, cannot reach another database.
 */
#[Group('mysql-release-paths')]
class SellerSetIndexOperationMysqlTest extends TestCase
{
    use SeedsSellerSetIndexEvidence;

    private const DATABASE = 'voltikka_release_tests';

    private const DATE = '2026-08-01';

    private const OPERATION = '0b5f6a52-0f0e-4d6b-9a5e-6f2f3f1c9a01';

    private const TABLES = [
        'seller_set_index_operations', 'contract_price_daily_statistics', 'contract_price_snapshots',
        'contract_interpretations', 'contract_source_observations', 'contract_source_snapshots',
        'electricity_contracts', 'companies',
    ];

    /** @var array<string, string> */
    private array $databaseEnvironment;

    protected function setUp(): void
    {
        parent::setUp();
        $port = getenv('RELEASE_PATHS_MYSQL_PORT');
        $password = getenv('RELEASE_PATHS_MYSQL_PASSWORD');
        if (! $port || ! $password) {
            $this->markTestSkipped('Run scripts/test-mysql-release-paths.sh.');
        }
        $this->databaseEnvironment = [
            'DB_CONNECTION' => 'mysql', 'DB_URL' => '', 'DB_SOCKET' => '', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => $port,
            'DB_DATABASE' => self::DATABASE, 'DB_USERNAME' => 'root', 'DB_PASSWORD' => $password,
        ];
        $connection = [
            ...config('database.connections.mysql'), 'url' => null, 'unix_socket' => '', 'host' => '127.0.0.1', 'port' => $port,
            'database' => self::DATABASE, 'username' => 'root', 'password' => $password,
        ];
        config(['database.default' => 'mysql', 'database.connections.mysql' => $connection, 'database.connections.competitor' => $connection]);
        DB::purge('mysql');
        $this->competitor()->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $this->assertSame('REPEATABLE-READ', DB::selectOne('SELECT @@transaction_isolation AS level')->level);

        DB::statement('SET FOREIGN_KEY_CHECKS = 0');
        foreach (self::TABLES as $table) {
            DB::table($table)->delete();
        }
        DB::statement('SET FOREIGN_KEY_CHECKS = 1');
    }

    protected function tearDown(): void
    {
        if (isset($this->databaseEnvironment)) {
            DB::purge('competitor');
            DB::purge('mysql');
        }
        parent::tearDown();
    }

    public function test_apply_updates_deletes_and_inserts_and_undo_restores_exactly_once(): void
    {
        $before = $this->seedFilledDate();
        $digest = $this->previewDigest(self::DATE);
        $this->assertSame(0, $this->applyOperation(self::DATE, self::OPERATION, $digest), Artisan::output());
        $applied = $this->statisticsRows();
        $this->assertSame(
            ['seller_set_fixed_term' => '9.0000', 'seller_set_hybrid_base' => '7.0000'],
            collect($applied)->where('stat_date', self::DATE)->sortBy('segment_key')->pluck('avg_value', 'segment_key')->all(),
        );
        $this->assertSame(0, $this->applyOperation(self::DATE, self::OPERATION, $digest));
        $this->assertStringContainsString('Already applied', Artisan::output());
        $this->assertSame($applied, $this->statisticsRows());

        foreach (['Undone.', 'Already undone'] as $message) {
            $this->assertSame(0, $this->undo());
            $this->assertStringContainsString($message, Artisan::output());
            $this->assertSame($before, $this->statisticsRows());
        }
    }

    public function test_another_metric_of_the_date_is_independent(): void
    {
        $this->assertAnotherMetricIsIndependent(self::DATE, self::OPERATION);
    }

    /** @return array<string, array{float, float, float, string}> */
    public static function roundingBoundaries(): array
    {
        return [
            // At two decimals this is 8.05, not 8.04.
            '8.0449999' => [8.0, 8.0, 8.22, '8.0450'],
            // The float is just below the half tick, its 14 digits are on it.
            '7.5749499999999994' => [8.03, 7.1199, 7.1199, '7.5750'],
        ];
    }

    #[DataProvider('roundingBoundaries')]
    public function test_the_preview_has_the_value_that_mysql_stores_at_a_rounding_boundary(float $fixed, float $open, float $reset, string $overall): void
    {
        foreach (['fixed_term' => $fixed, 'open_ended' => $open, 'market_reset' => $reset] as $family => $rate) {
            foreach ([1, 2, 3] as $number) {
                $this->seedIndexEvidence(self::DATE, $family.$number, $family, $rate);
            }
        }
        $previewed = collect(app(SellerSetEnergyPriceIndexService::class)->previewHistoricalForDate(self::DATE)->rows)
            ->pluck('avg_value', 'segment_key');
        $this->assertSame(0, $this->applyOperation(self::DATE, self::OPERATION, $this->previewDigest(self::DATE)), Artisan::output());
        $stored = collect($this->statisticsRows())->pluck('avg_value', 'segment_key');

        $this->assertSame($overall, $stored['seller_set_overall']);
        $this->assertEquals($stored->map(floatval(...))->sortKeys(), $previewed->sortKeys());
    }

    /** @return array<string, array{bool}> */
    public static function dateRanges(): array
    {
        return ['filled date' => [true], 'empty date' => [false]];
    }

    #[DataProvider('dateRanges')]
    public function test_apply_and_undo_lock_the_date_by_index_before_any_other_read(bool $filled): void
    {
        $filled ? $this->seedFilledDate() : $this->seedEmptyDate();
        $digest = $this->previewDigest(self::DATE);
        $commands = [
            'apply' => fn (): int => $this->applyOperation(self::DATE, self::OPERATION, $digest),
            'undo' => fn (): int => $this->undo(),
        ];
        $first = null;
        $blocked = [];
        $expectFirst = false;
        Event::listen(TransactionBeginning::class, function (TransactionBeginning $event) use (&$expectFirst): void {
            if ($event->connectionName === 'mysql') {
                $expectFirst = $event->connection->transactionLevel() === 1;
            }
        });
        DB::listen(function (QueryExecuted $query) use (&$first, &$blocked, &$expectFirst): void {
            if ($expectFirst && $query->connectionName === 'mysql') {
                $expectFirst = false;
                $first = $query;
                // Only the range lock is held now, so this proves what that one statement covers.
                $blocked['insert'] = $this->competitorIsBlocked(fn (Connection $other) => $other->table('contract_price_daily_statistics')->insert($this->foreignRow()));
                $blocked['update'] = $this->competitorIsBlocked(fn (Connection $other) => $other->table('contract_price_daily_statistics')
                    ->where('stat_date', self::DATE)->update(['avg_value' => 1]));
            }
        });

        foreach ($commands as $name => $command) {
            $first = null;
            $hasRows = $filled || $name === 'undo';
            $this->assertSame(0, $command(), $name.': '.Artisan::output());
            $this->assertStringContainsString('for update', $first->sql, $name);
            $this->assertSame(['insert' => true, 'update' => $hasRows], $blocked, $name);

            $plan = DB::selectOne('EXPLAIN FORMAT=TRADITIONAL '.$first->sql, $first->bindings);
            $this->assertSame('range', $plan->type, $name);
            $this->assertSame('contract_price_daily_statistics_stat_date_index', $plan->key, $name);
        }
    }

    /** @return array<string, array{bool, Closure(self, Connection): void}> */
    public static function competingChanges(): array
    {
        return [
            'evidence of a filled date' => [true, static function (self $test, Connection $other): void {
                $other->table('contract_price_daily_statistics')->where('stat_date', self::DATE)->lockForUpdate()->get();
                $other->table('contract_price_snapshots')->where('contract_id', 'h1')->delete();
            }],
            'a new row on an empty date' => [false, static function (self $test, Connection $other): void {
                $other->table('contract_price_daily_statistics')->insert($test->foreignRow());
            }],
        ];
    }

    /** Fails when a plain read comes before the lock: the preview would then use the old snapshot. */
    #[DataProvider('competingChanges')]
    public function test_apply_that_waited_for_another_writer_sees_its_change_and_refuses(bool $filled, Closure $change): void
    {
        $filled ? $this->seedFilledDate() : $this->seedEmptyDate();
        $digest = $this->previewDigest(self::DATE);
        $this->competitor()->beginTransaction();
        $change($this, $this->competitor());
        $apply = $this->startApply($digest);
        $this->waitForLockWaits($apply);
        $this->competitor()->commit();
        $rows = $this->statisticsRows();

        $this->assertSame(1, $apply->wait(), $apply->getOutput().$apply->getErrorOutput());
        $this->assertStringContainsString('digest does not match', $apply->getOutput());
        $this->assertSame($rows, $this->statisticsRows());
        $this->assertSame(0, DB::table('seller_set_index_operations')->count());
    }

    public function test_two_simultaneous_applies_with_one_operation_id_write_once(): void
    {
        $this->seedFilledDate();
        $digest = $this->previewDigest(self::DATE);
        $this->competitor()->beginTransaction();
        $this->competitor()->table('contract_price_daily_statistics')->where('stat_date', self::DATE)->lockForUpdate()->get();
        $processes = [$this->startApply($digest), $this->startApply($digest)];
        $this->waitForLockWaits(...$processes);
        $this->competitor()->rollBack();

        $output = '';
        foreach ($processes as $process) {
            $this->assertSame(0, $process->wait(), $process->getOutput().$process->getErrorOutput());
            $output .= $process->getOutput();
        }
        $this->assertSame(1, substr_count($output, 'Applied.'));
        $this->assertSame(1, substr_count($output, 'Already applied'));
        $this->assertSame(1, DB::table('seller_set_index_operations')->count());
        $this->assertSame(0, $this->undo(), Artisan::output());
    }

    public function test_a_lost_connection_before_commit_changes_nothing_and_the_same_command_resumes(): void
    {
        $before = $this->seedFilledDate();
        $digest = $this->previewDigest(self::DATE);

        $this->killConnectionAfter('insert into `seller_set_index_operations`');
        $this->assertSame(1, $this->applyOperation(self::DATE, self::OPERATION, $digest));
        $this->assertStringContainsString('Run the same command again', Artisan::output());
        DB::purge('mysql');
        $this->assertSame($before, $this->statisticsRows());
        $this->assertSame(0, DB::table('seller_set_index_operations')->count());
        $this->assertSame(0, $this->applyOperation(self::DATE, self::OPERATION, $digest));
        $this->assertStringContainsString('Applied.', Artisan::output());
        $applied = $this->statisticsRows();

        $this->killConnectionAfter('update `seller_set_index_operations`');
        $this->assertSame(1, $this->undo());
        DB::purge('mysql');
        $this->assertSame($applied, $this->statisticsRows());
        $this->assertSame(0, $this->undo());
        $this->assertStringContainsString('Undone.', Artisan::output());
        $this->assertSame($before, $this->statisticsRows());
    }

    public function test_an_interruption_after_commit_resumes_without_a_second_write(): void
    {
        $before = $this->seedFilledDate();
        $digest = $this->previewDigest(self::DATE);

        $this->failAfterNextCommit();
        $this->assertSame(1, $this->applyOperation(self::DATE, self::OPERATION, $digest));
        $applied = $this->statisticsRows();
        $this->assertNotSame($before, $applied);
        $this->assertSame(0, $this->applyOperation(self::DATE, self::OPERATION, $digest));
        $this->assertStringContainsString('Already applied', Artisan::output());
        $this->assertSame($applied, $this->statisticsRows());

        $this->failAfterNextCommit();
        $this->assertSame(1, $this->undo());
        $this->assertSame($before, $this->statisticsRows());
        $this->assertSame(0, $this->undo());
        $this->assertStringContainsString('Already undone', Artisan::output());
        $this->assertSame($before, $this->statisticsRows());
    }

    public function test_undo_refuses_and_keeps_a_later_update_or_insert(): void
    {
        $this->seedFilledDate();
        $this->assertSame(0, $this->applyOperation(self::DATE, self::OPERATION, $this->previewDigest(self::DATE)));
        $row = fn () => $this->competitor()->table('contract_price_daily_statistics')->where('segment_key', 'seller_set_fixed_term')->where('stat_date', self::DATE);

        $row()->update(['avg_value' => '9.0001']);
        $edited = $this->statisticsRows();
        $this->assertSame(1, $this->undo());
        $this->assertStringContainsString('nothing was changed', Artisan::output());
        $this->assertSame($edited, $this->statisticsRows());

        $row()->update(['avg_value' => '9.0000']);
        $this->competitor()->table('contract_price_daily_statistics')->insert($this->foreignRow());
        $extended = $this->statisticsRows();
        $this->assertSame(1, $this->undo());
        $this->assertSame($extended, $this->statisticsRows());
        $this->assertSame('applied', DB::table('seller_set_index_operations')->value('state'));
    }

    /** @return list<array<string, mixed>> */
    private function seedFilledDate(): array
    {
        $this->seedMixedIndexChange(self::DATE);
        $this->storeNeighbourDates();

        return $this->statisticsRows();
    }

    private function seedEmptyDate(): void
    {
        $this->seedIndexEvidence(self::DATE, 'h1', 'hybrid_base', 7.0);
        $this->storeNeighbourDates();
    }

    private function storeNeighbourDates(): void
    {
        $this->storeIndexRow('2026-07-31', SellerSetEnergyPriceIndexService::SEGMENT_FIXED_TERM, 4.0);
        $this->storeIndexRow('2026-08-02', SellerSetEnergyPriceIndexService::SEGMENT_FIXED_TERM, 4.0);
    }

    /** @return array<string, mixed> */
    private function foreignRow(): array
    {
        return [
            'stat_date' => self::DATE, 'segment_key' => SellerSetEnergyPriceIndexService::SEGMENT_MARKET_RESET,
            'metric_key' => SellerSetEnergyPriceIndexService::METRIC_KEY, 'avg_value' => 5, 'contract_count' => 3,
        ];
    }

    private function undo(): int
    {
        return $this->indexCommand(['--undo' => self::OPERATION, '--apply' => true]);
    }

    private function competitor(): Connection
    {
        return DB::connection('competitor');
    }

    /** True when the write waits for a lock until its timeout; false when it ran. The write is never kept. */
    private function competitorIsBlocked(Closure $write): bool
    {
        $this->competitor()->beginTransaction();
        try {
            $write($this->competitor());

            return false;
        } catch (QueryException $exception) {
            $this->assertSame(1205, $exception->errorInfo[1], $exception->getMessage());

            return true;
        } finally {
            $this->competitor()->rollBack();
        }
    }

    private function startApply(string $digest): Process
    {
        $process = new Process([
            PHP_BINARY, 'artisan', 'contracts:backfill-seller-set-energy-price-index', '--date='.self::DATE,
            '--apply', '--operation='.self::OPERATION, '--digest='.$digest,
        ], base_path(), $this->databaseEnvironment, timeout: 30);
        $process->start();

        return $process;
    }

    private function waitForLockWaits(Process ...$processes): void
    {
        $deadline = microtime(true) + 15;
        do {
            usleep(150_000); // MySQL refreshes innodb_trx only when it was not read for 0.1 s.
            $waiting = DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.innodb_trx WHERE trx_state = 'LOCK WAIT'")->n;
            foreach ($processes as $process) {
                $this->assertTrue($process->isRunning(), 'Ended before the lock: '.$process->getOutput().$process->getErrorOutput());
            }
        } while ($waiting < count($processes) && microtime(true) < $deadline);
        $this->assertSame(count($processes), $waiting, 'The apply process must wait for the lock.');
    }

    private function killConnectionAfter(string $sqlStart): void
    {
        $id = DB::selectOne('SELECT CONNECTION_ID() AS id')->id;
        $done = false;
        DB::listen(function (QueryExecuted $query) use ($sqlStart, $id, &$done): void {
            if (! $done && str_starts_with($query->sql, $sqlStart)) {
                $done = true;
                $this->competitor()->statement('KILL '.$id);
            }
        });
    }

    private function failAfterNextCommit(): void
    {
        $done = false;
        Event::listen(TransactionCommitted::class, function (TransactionCommitted $event) use (&$done): void {
            if (! $done && $event->connection->transactionLevel() === 0) {
                $done = true;
                throw new RuntimeException('Interrupted after commit.');
            }
        });
    }
}
