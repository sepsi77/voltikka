<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * The guard runs when the application boots, so a worktree's copied .env cannot reach the main
 * checkout's database through any request or Artisan command (VOL-57).
 */
class LocalSqliteDatabaseGuardBootTest extends TestCase
{
    public function test_local_boot_refuses_a_sqlite_database_outside_the_checkout(): void
    {
        $this->app['env'] = 'local';
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => dirname(base_path()).'-other-checkout/laravel/database/database.sqlite',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('is outside this checkout');

        (new AppServiceProvider($this->app))->boot();
    }

    public function test_local_boot_accepts_the_checkouts_own_database(): void
    {
        $this->app['env'] = 'local';
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => database_path('database.sqlite'),
        ]);

        (new AppServiceProvider($this->app))->boot();

        $this->addToAssertionCount(1);
    }
}
