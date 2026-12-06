<?php

namespace Tests\Unit;

use App\Support\LocalSqliteDatabaseGuard;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class LocalSqliteDatabaseGuardTest extends TestCase
{
    private string $tempRoot;

    private string $basePath;

    private string $otherCheckout;

    private string $originalWorkingDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempRoot = sys_get_temp_dir().'/local-sqlite-guard-'.bin2hex(random_bytes(6));
        $this->basePath = $this->tempRoot.'/voltikka-worktree/laravel';
        $this->otherCheckout = $this->tempRoot.'/voltikka/laravel';

        foreach ([$this->basePath, $this->otherCheckout] as $laravel) {
            mkdir($laravel.'/database', 0777, true);
            touch($laravel.'/database/database.sqlite');
        }

        // SQLiteConnector resolves a relative path against the working directory first, so run
        // from the checkout like `php artisan` does, independent of where PHPUnit started.
        $this->originalWorkingDirectory = (string) getcwd();
        chdir($this->basePath);
    }

    protected function tearDown(): void
    {
        chdir($this->originalWorkingDirectory);

        foreach ([$this->basePath, $this->otherCheckout] as $laravel) {
            @unlink($laravel.'/database/database.sqlite');
            @rmdir($laravel.'/database');
            @rmdir($laravel);
            @rmdir(dirname($laravel));
        }
        @rmdir($this->tempRoot);

        parent::tearDown();
    }

    public function test_it_refuses_another_checkouts_database_in_local(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('is outside this checkout');

        LocalSqliteDatabaseGuard::check('local', $this->basePath, $this->sqlite(
            $this->otherCheckout.'/database/database.sqlite',
        ));
    }

    public function test_it_refuses_a_relative_path_that_leaves_the_checkout(): void
    {
        $this->expectException(RuntimeException::class);

        LocalSqliteDatabaseGuard::check('local', $this->basePath, $this->sqlite(
            '../../voltikka/laravel/database/database.sqlite',
        ));
    }

    public function test_it_refuses_a_missing_file_outside_the_checkout(): void
    {
        $this->expectException(RuntimeException::class);

        LocalSqliteDatabaseGuard::check('local', $this->basePath, $this->sqlite(
            $this->otherCheckout.'/database/not-created-yet.sqlite',
        ));
    }

    public function test_it_refuses_a_sibling_directory_that_shares_the_prefix(): void
    {
        $this->expectException(RuntimeException::class);

        LocalSqliteDatabaseGuard::check('local', $this->basePath, $this->sqlite(
            $this->basePath.'-old/database.sqlite',
        ));
    }

    public function test_a_relative_path_resolves_against_the_working_directory_first(): void
    {
        // Run from outside the checkout, like `php laravel/artisan` from the repository root.
        chdir($this->tempRoot);

        // An existing file inside the checkout only through the base path: allowed.
        LocalSqliteDatabaseGuard::check('local', $this->basePath, $this->sqlite('database/database.sqlite'));
        $this->addToAssertionCount(1);

        // Exists only relative to the working directory, which SQLiteConnector tries first.
        $this->expectException(RuntimeException::class);

        LocalSqliteDatabaseGuard::check('local', $this->basePath, $this->sqlite(
            'voltikka/laravel/database/database.sqlite',
        ));
    }

    public function test_a_missing_relative_file_is_checked_where_migrate_would_create_it(): void
    {
        // `migrate --force` touches the raw relative path, so from another checkout's directory
        // it would create the file there.
        chdir($this->otherCheckout);

        $this->expectException(RuntimeException::class);

        LocalSqliteDatabaseGuard::check('local', $this->basePath, $this->sqlite('database/not-created-yet.sqlite'));
    }

    public function test_it_allows_the_checkouts_own_database(): void
    {
        foreach ([
            $this->basePath.'/database/database.sqlite',
            'database/database.sqlite',
            $this->basePath.'/database/.production-sync-abc123',
            'database/not-created-yet.sqlite',
        ] as $database) {
            LocalSqliteDatabaseGuard::check('local', $this->basePath, $this->sqlite($database));
        }

        $this->addToAssertionCount(4);
    }

    public function test_it_ignores_memory_other_drivers_and_other_environments(): void
    {
        $outside = $this->otherCheckout.'/database/database.sqlite';

        LocalSqliteDatabaseGuard::check('local', $this->basePath, $this->sqlite(':memory:'));
        LocalSqliteDatabaseGuard::check('local', $this->basePath, $this->sqlite('file:shared?mode=memory&cache=shared'));
        LocalSqliteDatabaseGuard::check('local', $this->basePath, $this->sqlite('named?mode=memory'));
        LocalSqliteDatabaseGuard::check('local', $this->basePath, ['driver' => 'mysql', 'database' => 'voltikka']);
        LocalSqliteDatabaseGuard::check('production', $this->basePath, $this->sqlite($outside));
        LocalSqliteDatabaseGuard::check('testing', $this->basePath, $this->sqlite($outside));

        $this->addToAssertionCount(6);
    }

    /**
     * @return array{driver: string, database: string}
     */
    private function sqlite(string $database): array
    {
        return ['driver' => 'sqlite', 'database' => $database];
    }
}
