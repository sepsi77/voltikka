<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * scripts/check-release-migrations.php with small throwaway migrations, one per kind of change. Run
 * it with scripts/test-mysql-release-paths.sh. The checker makes its own databases on that server.
 */
#[Group('mysql-release-paths')]
class ReleaseMigrationCheckMysqlTest extends TestCase
{
    private const LIVE = [
        '2026_01_01_000001_live' => <<<'PHP'
            foreach (['a', 'b', 'c', 'parents'] as $name) {
                Schema::create($name, function (Blueprint $table) {
                    $table->id();
                    $table->string('code', 40);
                    $table->string('note')->nullable();
                });
            }
            PHP,
    ];

    /** One release per entry would take minutes, so all of these run in one release: [body of up(), expected reason]. */
    private const UNSAFE = [
        'drop_table' => ["Schema::create('gone', fn (Blueprint \$t) => \$t->id()); Schema::drop('b');", 'schema change: drop'],
        'drop_column' => ["Schema::table('a', fn (Blueprint \$t) => \$t->dropColumn('note'));", 'drop on an existing table'],
        'drop_and_add_same_column' => ["DB::statement('alter table c drop column note, add column note varchar(255) null');", 'drop on an existing table'],
        'rename_column' => ["Schema::table('c', fn (Blueprint \$t) => \$t->renameColumn('note', 'remark'));", 'rename on an existing table'],
        'change_type' => ["Schema::table('c', fn (Blueprint \$t) => \$t->text('remark')->nullable()->change());", 'changes the type, nullability or default'],
        'not_null_without_default' => ["Schema::table('a', fn (Blueprint \$t) => \$t->integer('required'));", 'NOT NULL without a default'],
        'default_expression' => ["Schema::table('a', fn (Blueprint \$t) => \$t->timestamp('seen_at')->useCurrent());", 'its default is not a constant'],
        'unique_index' => ["Schema::table('a', fn (Blueprint \$t) => \$t->unique('code'));", 'unique index: existing rows'],
        'foreign_key' => ["Schema::table('a', function (Blueprint \$t) { \$t->foreignId('parent_id')->nullable()->constrained('parents')->cascadeOnDelete(); });", 'foreign key constraint: existing rows'],
        'check_constraint' => ["DB::statement('alter table a add constraint code_length check (char_length(code) > 1)');", 'check constraint: existing rows'],
        'new_child_blocks_deletes' => ["Schema::create('children', function (Blueprint \$t) { \$t->id(); \$t->foreignId('parent_id')->constrained('parents'); });", 'would refuse deletes that the old version makes in `parents`'],
        'blocking_index' => ["DB::statement('alter table a add index slow_index (code), algorithm=copy');", 'neither ALGORITHM=INSTANT nor'],
        'fulltext_index' => ["DB::statement('create fulltext index words on a (code)');", 'FULLTEXT index is not on the allow-list'],
        'rebuild' => ["DB::statement('alter table a engine=InnoDB');", 'ALTER clause that is not on the allow-list'],
        'table_exists_already' => ["DB::statement('create table if not exists a (id int)');", 'no change that is on the allow-list'],
        'copied_table' => ["DB::statement('create table a_copy as select * from a');", 'not on the allow-list'],
        'truncate' => ["DB::table('a')->truncate();", 'data write'],
        'insert' => ["DB::table('a')->insert(['code' => 'x; drop table a', 'required' => 1]);", 'data write'],
        'trigger' => ["DB::unprepared('create trigger a_trigger before insert on a for each row set new.code = 1');", 'not on the allow-list'],
        'two_statements' => ["DB::unprepared('create table two_a (id int); drop table c');", 'schema change: drop'],
        'session_setting' => ["DB::statement('set foreign_key_checks = 0');", 'setting that is not on the allow-list'],
        'reads_rows' => ["if (DB::table('a')->where('code', 'never')->exists()) { Schema::drop('a'); }", 'reads rows'],
        'called_class' => ['app(\App\Services\UncheckedWriter::class)->write();', 'data write'],
        'nothing' => ["if (config('app.env') !== 'production') { Schema::drop('a'); }", 'it changed nothing on this copy'],
    ];

    private string $work;

    protected function setUp(): void
    {
        parent::setUp();
        if (! getenv('RELEASE_PATHS_MYSQL_PORT') || ! getenv('RELEASE_PATHS_MYSQL_PASSWORD')) {
            $this->markTestSkipped('Run scripts/test-mysql-release-paths.sh.');
        }
        $this->work = sys_get_temp_dir().'/voltikka-migration-check-'.bin2hex(random_bytes(6));
        mkdir($this->work);
    }

    protected function tearDown(): void
    {
        if (isset($this->work)) {
            exec('rm -rf '.escapeshellarg($this->work));
        }
        parent::tearDown();
    }

    public function test_additions_that_the_old_version_does_not_notice_are_safe(): void
    {
        [$exit, $output] = $this->check([
            '2026_02_01_000001_additions' => <<<'PHP'
                if (! Schema::hasTable('children')) {
                    Schema::create('children', function (Blueprint $table) {
                        $table->id();
                        $table->foreignId('parent_id')->constrained('parents')->cascadeOnDelete();
                        $table->string('code')->unique();
                    });
                }
                Schema::table('children', fn (Blueprint $table) => $table->string('code', 50)->change());
                Schema::table('a', fn (Blueprint $table) => $table->string('label', 20)->nullable()->after('code'));
                Schema::table('a', fn (Blueprint $table) => $table->integer('amount')->default(0));
                Schema::table('a', fn (Blueprint $table) => $table->index(['code', 'note'], 'a_code_note'));
                DB::statement('create index a_note on a (note)');
                DB::statement('set session lock_wait_timeout = 5');
                DB::statement("alter table a add column comma varchar(10) not null default 'x, drop', add index a_amount (amount), algorithm=inplace, lock=none");
                PHP,
            // The drop is only in down(), which a release never runs.
            '2026_02_01_000002_another_table' => "Schema::create('second', fn (Blueprint \$table) => \$table->id());",
        ]);

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('**Result: safe.**', $output);
        $this->assertStringContainsString('new nullable column label on the existing table `a`. MySQL accepts it with ALGORITHM=INSTANT', $output);
        $this->assertStringContainsString('column amount with a constant default on the existing table `a`', $output);
        $this->assertStringContainsString('new non-unique index a_code_note on the existing table `a`. MySQL accepts it with ALGORITHM=INPLACE, LOCK=NONE', $output);
        $this->assertStringContainsString('new non-unique index a_note on the existing table `a`. MySQL accepts it with ALGORITHM=INPLACE LOCK=NONE', $output);
        $this->assertStringContainsString('ALGORITHM=INPLACE, LOCK=NONE (its own option)', $output);
        $this->assertStringNotContainsString('not safe', $output);
        $this->assertStringNotContainsString('drop table', $output);
    }

    public function test_every_other_change_is_refused_with_its_reason(): void
    {
        $migrations = [];
        foreach (array_keys(self::UNSAFE) as $index => $name) {
            $migrations[sprintf('2026_02_01_%06d_%s', $index, $name)] = self::UNSAFE[$name][0];
        }

        [$exit, $output] = $this->check($migrations);

        $this->assertSame(1, $exit, $output);
        $this->assertStringContainsString('**Result: NOT SAFE.**', $output);
        $sections = preg_split('/^### `\d{4}_\d\d_\d\d_\d{6}_/m', $output);
        $this->assertCount(count(self::UNSAFE) + 1, $sections, $output);
        foreach (array_values(self::UNSAFE) as $index => [, $reason]) {
            $this->assertMatchesRegularExpression('/^\w+`: NOT SAFE/', $sections[$index + 1]);
            $this->assertStringContainsString($reason, $sections[$index + 1]);
        }
    }

    public function test_a_failure_after_the_first_change_is_refused_and_names_what_is_left(): void
    {
        [$exit, $output] = $this->check([
            '2026_02_01_000001_half' => "Schema::create('left_over', fn (Blueprint \$t) => \$t->id()); DB::statement('alter table a add index bad (missing)');",
            '2026_02_01_000002_never_reached' => "Schema::create('later', fn (Blueprint \$t) => \$t->id());",
        ]);

        $this->assertSame(1, $exit, $output);
        $this->assertStringContainsString('Not recorded in the ledger after `artisan migrate`: `2026_02_01_000001_half`, `2026_02_01_000002_never_reached`', $output);
        $this->assertStringContainsString('ended with exit code 1', $output);
        $this->assertStringContainsString('new table `left_over`', $output);
    }

    public function test_an_edited_or_removed_live_migration_is_refused(): void
    {
        [$exit, $output] = $this->check(
            ['2026_01_01_000001_live' => self::LIVE['2026_01_01_000001_live'].' // edited'],
            ['2026_01_01_000002_removed' => "Schema::create('removed', fn (Blueprint \$t) => \$t->id());"],
        );

        $this->assertSame(1, $exit, $output);
        $this->assertStringContainsString('`2026_01_01_000001_live` was edited after the live version', $output);
        $this->assertStringContainsString('`2026_01_01_000002_removed` is in the live version but not in the release', $output);
    }

    /**
     * @param  array<string, string>  $release  migration name => body of up(), on top of the live ones
     * @param  array<string, string>  $onlyLive
     * @return array{int, string}
     */
    private function check(array $release, array $onlyLive = []): array
    {
        $this->app('live', self::LIVE + $onlyLive);
        $this->app('release', $release + self::LIVE);
        file_put_contents($this->work.'/env', "APP_ENV=production\nDB_CONNECTION=mysql\nCACHE_STORE=redis\n");

        $process = new Process(
            [PHP_BINARY, dirname(__DIR__, 3).'/scripts/check-release-migrations.php', $this->work.'/live', $this->work.'/release', $this->work.'/env', getenv('RELEASE_PATHS_MYSQL_PORT')],
            env: ['MYSQL_ROOT_PASSWORD' => getenv('RELEASE_PATHS_MYSQL_PASSWORD')],
            timeout: 120,
        );

        return [$process->run(), $process->getOutput().$process->getErrorOutput()];
    }

    /** @param array<string, string> $migrations */
    private function app(string $side, array $migrations): void
    {
        $laravel = dirname(__DIR__, 2);
        $app = "$this->work/$side";
        mkdir("$app/bootstrap/cache", recursive: true);
        mkdir("$app/database/migrations", recursive: true);
        mkdir("$app/app/Services", recursive: true);
        foreach (['artisan', 'composer.json', 'bootstrap/app.php', 'bootstrap/providers.php'] as $file) {
            copy("$laravel/$file", "$app/$file");
        }
        foreach (['config', 'resources', 'routes', 'storage'] as $directory) {
            symlink("$laravel/$directory", "$app/$directory");
        }
        foreach (glob("$laravel/app/*") as $path) {
            basename($path) === 'Services' || symlink($path, "$app/app/".basename($path));
        }
        foreach (glob("$laravel/app/Services/*") as $path) {
            symlink($path, "$app/app/Services/".basename($path));
        }
        file_put_contents("$app/app/Services/UncheckedWriter.php", <<<'PHP'
            <?php
            namespace App\Services;
            class UncheckedWriter
            {
                public function write(): void
                {
                    \Illuminate\Support\Facades\DB::table('parents')->update(['note' => 'x']);
                }
            }
            PHP);
        foreach ($migrations as $name => $up) {
            file_put_contents("$app/database/migrations/$name.php", <<<PHP
                <?php
                use Illuminate\Database\Migrations\Migration;
                use Illuminate\Database\Schema\Blueprint;
                use Illuminate\Support\Facades\DB;
                use Illuminate\Support\Facades\Schema;
                return new class extends Migration
                {
                    public function up(): void
                    {
                        $up
                    }
                    public function down(): void
                    {
                        Schema::drop('a');
                    }
                };
                PHP);
        }
    }
}
