<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * The local release checks: scripts/check-release-migrations.php with small throwaway migrations, one
 * per kind of change, and the container helpers of scripts/throwaway-mysql.sh with a fake docker. Run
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
        'drop_table' => ["Schema::create('gone', fn (Blueprint \$t) => \$t->id()); Schema::drop('b');", 'removes the table `b`'],
        'drop_column' => ["Schema::table('a', fn (Blueprint \$t) => \$t->dropColumn('note'));", 'removes column note of the existing table `a`'],
        'rename_column' => ["Schema::table('c', fn (Blueprint \$t) => \$t->renameColumn('note', 'remark'));", 'removes column note of the existing table `c`'],
        'change_type' => ["Schema::table('c', fn (Blueprint \$t) => \$t->text('code')->change());", 'changes column code of the existing table `c`; MySQL accepts neither ALGORITHM=INSTANT nor'],
        'not_null_without_default' => ["Schema::table('a', fn (Blueprint \$t) => \$t->integer('required'));", 'NOT NULL without a default'],
        'default_expression' => ["Schema::table('a', fn (Blueprint \$t) => \$t->timestamp('seen_at')->useCurrent());", 'its default is not a constant'],
        'unique_index' => ["Schema::table('a', fn (Blueprint \$t) => \$t->unique('code'));", 'unique index: existing rows'],
        'foreign_key' => ["Schema::table('a', function (Blueprint \$t) { \$t->foreignId('parent_id')->nullable()->constrained('parents')->cascadeOnDelete(); });", 'foreign key constraint: existing rows'],
        'new_child_blocks_deletes' => ["Schema::create('children', function (Blueprint \$t) { \$t->id(); \$t->foreignId('parent_id')->constrained('parents'); });", 'would refuse deletes that the old version makes in `parents`'],
        'nothing' => ["if (! Schema::hasTable('a')) { Schema::create('a', fn (Blueprint \$t) => \$t->id()); }", 'it changed nothing on this copy'],
    ];

    /** Bodies that one run on an empty copy cannot prove, each after a safe addition: [rest of up(), expected reason]. */
    private const NOT_PLAIN = [
        'table_rows' => ["if (DB::table('information_schema.tables')->where('TABLE_NAME', 'a')->value('TABLE_ROWS') > 0) { DB::table('a')->update(['note' => 'x']); }", 'uses the class `DB`'],
        'auto_increment' => ["if (DB::table('information_schema.tables')->where('TABLE_NAME', 'a')->value('AUTO_INCREMENT') > 1) { DB::table('a')->update(['note' => 'x']); }", 'uses the class `DB`'],
        'table_sizes' => ["foreach (Schema::getTables() as \$table) { if (\$table['size'] > 100000) { Schema::drop('a'); } }", 'uses `Schema::getTables`'],
        'config' => ["if (config('sentry.dsn')) { Schema::drop('a'); }", 'calls `config()`'],
        'called_service' => ['app(\App\Services\UncheckedWriter::class)->write();', 'calls `app()`'],
        'new_object' => ['(new \App\Services\UncheckedWriter)->write();', 'makes a new `\App\Services\UncheckedWriter`'],
        'raw_statement' => ["DB::statement('alter table a add column x int null');", 'uses the class `DB`'],
        'raw_expression' => ["Schema::table('a', fn (Blueprint \$t) => \$t->integer('x')->storedAs('length(code)'));", 'uses `->storedAs`'],
        'environment' => ["if (\$_SERVER['SENTRY_LARAVEL_DSN'] ?? false) { Schema::drop('a'); }", 'reads `$_SERVER`'],
        'constant' => ["if (PHP_OS_FAMILY === 'Linux') { Schema::drop('a'); }", 'uses the name `PHP_OS_FAMILY`'],
        'computed_function' => ["\$read = 'config'; if (\$read('sentry.dsn')) { Schema::drop('a'); }", 'calls a function by a computed name'],
        'computed_method' => ["\$drop = 'drop'; Schema::\$drop('a');", 'uses `::` with `$drop`'],
        'inherited_method' => ["if (\$this->getConnection()) { Schema::drop('a'); }", 'which is not a method of this file'],
        'include' => ["include '/tmp/other.php';", 'uses `include`'],
        'eval' => ["eval('unknown();');", 'uses `eval`'],
        'shell' => ['if (`hostname`) { Schema::drop(\'a\'); }', 'uses ```'],
        'outside_up' => ["}\n private function later(): void { config('app.env');", 'calls `config()`'],
    ];

    private string $work;

    private ?Process $server = null;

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
        $this->server?->stop();
        if (isset($this->work)) {
            exec('rm -rf '.escapeshellarg($this->work));
        }
        parent::tearDown();
    }

    public function test_additions_that_the_old_version_does_not_notice_are_safe(): void
    {
        [$exit, $output] = $this->check([
            '2026_02_01_000001_additions' => <<<'PHP'
                $this->addNote('c');
                if (! Schema::hasTable('children')) {
                    Schema::create('children', function (Blueprint $table) {
                        $table->id();
                        $table->foreignId('parent_id')->constrained('parents')->cascadeOnDelete();
                        $table->string('code')->unique();
                    });
                }
                Schema::table('children', fn (Blueprint $table) => $table->string('code', 50)->change());
                Schema::table('a', fn (Blueprint $table) => $table->string('label', 20)->nullable()->after('code'));
                if (! Schema::hasColumn('a', 'amount')) {
                    Schema::table('a', fn (Blueprint $table) => $table->integer('amount')->default(0));
                }
                if (! Schema::hasIndex('a', 'a_code_note')) {
                    Schema::table('a', fn (Blueprint $table) => $table->index(['code', 'note'], 'a_code_note'));
                }
                }

                private function addNote(string $name, bool $nullable = true): void
                {
                    foreach (['first', 'second'] as $column) {
                        Schema::table($name, fn (Blueprint $table) => $table->string("{$column}_note")->nullable(value: $nullable));
                    }
                PHP,
            // Its drop is only in down(), which a release never runs.
            '2026_02_01_000002_empty_parentheses' => "Schema::create('second', fn (Blueprint \$table) => \$table->id());",
        ]);

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('**Result: safe.**', $output);
        $this->assertStringContainsString('new nullable column label on the existing table `a`. On the empty copy MySQL accepts it with ALGORITHM=INSTANT', $output);
        $this->assertStringContainsString('column amount with a constant default on the existing table `a`', $output);
        $this->assertStringContainsString('new non-unique index a_code_note on the existing table `a`. On the empty copy MySQL accepts it with ALGORITHM=INPLACE, LOCK=NONE', $output);
        $this->assertStringContainsString('new nullable column second_note on the existing table `c`', $output);
        $this->assertStringNotContainsString('not safe', $output);
        $this->assertStringNotContainsString('drop table', $output);
        $this->assertSame(3, substr_count($output, 'safe, read: the migrator reads its ledger.'), $output);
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

    public function test_a_migration_that_is_not_plain_schema_needs_manual_approval_and_does_not_run(): void
    {
        $migrations = [];
        foreach (array_keys(self::NOT_PLAIN) as $index => $name) {
            $migrations[sprintf('2026_02_01_%06d_%s', $index, $name)] = "Schema::table('a', fn (Blueprint \$t) => \$t->string('label_$index')->nullable());\n".self::NOT_PLAIN[$name][0];
        }

        [$exit, $output] = $this->check($migrations + ['2026_03_01_000001_plain' => "Schema::create('later', fn (Blueprint \$t) => \$t->id());"]);

        $this->assertSame(1, $exit, $output);
        $this->assertStringContainsString('**Result: NOT SAFE.**', $output);
        $this->assertStringContainsString('None of them ran on the copy', $output);
        $sections = preg_split('/^### `\d{4}_\d\d_\d\d_\d{6}_/m', $output);
        $this->assertCount(count(self::NOT_PLAIN) + 1, $sections, $output);
        foreach (array_values(self::NOT_PLAIN) as $index => [, $reason]) {
            $this->assertStringContainsString('not a plain schema migration: needs manual approval', $sections[$index + 1]);
            $this->assertStringContainsString($reason, $sections[$index + 1]);
        }
    }

    public function test_a_read_by_other_code_of_the_release_is_refused(): void
    {
        [$exit, $output] = $this->check(['2026_02_01_000001_plain' => "Schema::create('later', fn (Blueprint \$t) => \$t->id());"], listener: <<<'PHP'
            $size = DB::table('information_schema.tables')->where('table_name', 'parents')->value('table_rows');
            if ($size > 0 || DB::table('parents')->exists()) {
                DB::table('parents')->update(['note' => 'x']);
            }
            PHP);

        $this->assertSame(1, $exit, $output);
        $this->assertStringContainsString('### `2026_02_01_000001_plain`: NOT SAFE', $output);
        $this->assertStringContainsString('new table `later`', $output);
        foreach (['table_rows', 'from `parents`'] as $read) {
            $this->assertMatchesRegularExpression('/^- \*\*not safe\*\*, read: not a read of Laravel.*\n  ```sql\n.*'.preg_quote($read, '/').'/m', $output);
        }
    }

    /** The copy has one batch and production has many, and the SQL is the migrator's own. */
    public function test_a_ledger_read_by_other_code_of_the_release_is_refused(): void
    {
        foreach ([
            ['MigrationEnded', "if (DB::table('migrations')->max('batch') > 1) { DB::table('parents')->delete(); }", 'select max(`batch`)'],
            ['MigrationsStarted', "app('migration.repository')->getLastBatchNumber();", 'select max(`batch`)'],
            ['MigrationsEnded', "app('migration.repository')->getRan();", 'select `migration` from `migrations`'],
            ['CommandStarting', "app('migration.repository')->getRan();", 'select `migration` from `migrations`'],
            ['CommandStarting', "app('migration.repository')->getLastBatchNumber();", 'select max(`batch`)'],
        ] as [$event, $listener, $read]) {
            [$exit, $output] = $this->check(['2026_02_01_000001_plain' => "Schema::create('later', fn (Blueprint \$t) => \$t->id());"], listener: $listener, event: $event);

            $this->assertSame(1, $exit, "$event: $output");
            $this->assertStringContainsString('**Result: NOT SAFE.**', $output);
            $this->assertStringContainsString('new table `later`', $output);
            $this->assertSame(1, preg_match_all('/^- \*\*not safe\*\*.*\n  ```sql\n  (.*)$/m', $output, $refused), "$event: $output");
            $this->assertStringStartsWith($read, $refused[1][0]);
            exec('rm -rf '.escapeshellarg("$this->work/live").' '.escapeshellarg("$this->work/release"));
        }
    }

    public function test_a_failure_after_the_first_change_is_refused_and_names_what_is_left(): void
    {
        [$exit, $output] = $this->check([
            '2026_02_01_000001_half' => "Schema::create('left_over', fn (Blueprint \$t) => \$t->id()); Schema::table('a', fn (Blueprint \$t) => \$t->index('missing'));",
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

    public function test_an_http_answer_counts_only_when_it_is_complete_and_in_time(): void
    {
        $url = $this->webServer();

        $this->assertSame(
            ["200\n", "no complete answer (exit 28)\n", "200\n", "no complete answer (exit 18)\n"],
            array_map(fn (string $arguments): string => $this->bash("http_status web $arguments")[1], ["$url/ok 1", "$url/slow 1", "$url/slow 5", "$url/cut 5"]),
        );
    }

    public function test_a_watch_that_ended_early_is_no_proof(): void
    {
        $url = $this->webServer();
        $watch = 'watch_http web %s "$PWD/log"; sleep 2; if watched_http web "$PWD/log"; then echo "all $WATCHED"; else echo failed; fi';

        $this->assertMatchesRegularExpression('/^all [1-9]\n$/', $this->bash(sprintf($watch, "$url/ok"))[1]);
        $this->assertSame("failed\n", $this->bash(sprintf($watch, "$url/cut"))[1]);
        // [what the loop wrote, its exit code, the verdict]. Without `end`, the connection to the container broke.
        foreach ([
            ['200 exit 0\nend\n', 0, 'all 1'],
            ['200 exit 0\nend\n', 1, 'failed'],
            ['200 exit 0\n', 0, 'failed'],
            ['200 exit 0\n', 1, 'failed'],
            ['end\n', 0, 'failed'],
            ['200 exit 0\n500 exit 0\nend\n', 0, 'failed'],
            ['200 exit 0\nend\n200 exit 0\n', 0, 'failed'],
            ['200 exit 0\nend\n200 exit 0\nend\n', 0, 'failed'],
        ] as [$record, $exit, $verdict]) {
            $this->fakeDocker("[ \"\$3\" = sh ] && { printf '$record'; exit $exit; }; [ \"\$3\" = touch ] || exit 9");
            $this->assertSame("$verdict\n", $this->bash(str_replace('sleep 2; ', '', sprintf($watch, "$url/ok")))[1], "$record exit $exit");
        }
    }

    public function test_a_success_after_the_time_limit_is_a_failure(): void
    {
        // Assigning SECONDS moves bash's own clock, so nothing here waits.
        $try = 'tries=0; sleep() { SECONDS=$((SECONDS + $1)); }
            attempt() { tries=$((tries + 1)); SECONDS=$((SECONDS + $1)); [[ "$tries" -lt "$2" ]] || return "$3"; return 1; }
            if succeeds_in_time %s; then echo "in time, $tries"; else echo "failed, $tries"; fi';
        $limit = trim($this->bash('deploy_config get deploy_timeout')[1]);
        $this->assertGreaterThan(100, (int) $limit);

        // Arguments of attempt: its duration, the attempt that ends the wait, and the result of that one.
        foreach ([
            "$limit 5 attempt ".($limit - 5).' 1 0' => 'in time, 1',
            "$limit 5 attempt ".($limit + 5).' 1 0' => 'failed, 1',
            '100 5 attempt 1 10 0' => 'in time, 10',
            '100 5 attempt 1 99 0' => 'failed, 17',
            '100 5 attempt 1 3 2' => 'failed, 3',
        ] as $arguments => $result) {
            $this->assertSame("$result\n", $this->bash(sprintf($try, $arguments))[1], $arguments);
        }
    }

    public function test_a_leftover_container_is_named_and_fails_the_run_without_hiding_an_earlier_failure(): void
    {
        $cleanUp = 'mkdir "$PWD/run"; code=0; clean_up %d voltikka-run "$PWD/run" 2>&1 || code=$?; echo "exit $code"; ls -d "$PWD/run" 2>/dev/null || true';

        $this->fakeDocker('exit 0');
        $this->assertSame("exit 0\n", $this->bash(sprintf($cleanUp, 0))[1]);
        $this->assertSame("exit 3\n", $this->bash(sprintf($cleanUp, 3))[1]);

        $this->fakeDocker('case "$*" in "ps "*--format*) echo "container voltikka-run-db";; "ps "*) echo 1234;; "rm "*) exit 1;; esac');
        $this->assertSame("**CLEANUP FAILED**, still there: container voltikka-run-db\nexit 1\n", $this->bash(sprintf($cleanUp, 0))[1]);
        $this->assertStringEndsWith("container voltikka-run-db\nexit 3\n", $this->bash(sprintf($cleanUp, 3))[1]);

        $this->fakeDocker('exit 1');
        $this->assertStringContainsString("Docker did not list everything named voltikka-run*\nexit 1\n", $this->bash(sprintf($cleanUp, 0))[1]);
    }

    public function test_the_rehearsal_takes_the_source_of_an_image_from_its_label_only(): void
    {
        [, $commit] = $this->bash('git -C "$SCRIPTS_DIR" rev-parse HEAD');
        $commit = trim($commit);
        $short = substr($commit, 0, 12);
        $rehearse = function (string $tag, string $label): string {
            $this->fakeDocker("echo '$label'");

            return $this->bash("\"\$SCRIPTS_DIR/rehearse-release.sh\" --source no-such-ref $tag $tag $tag 2>&1 || true")[1];
        };

        $this->assertStringContainsString('unknown commit no-such-ref', $rehearse("voltikka:deploy-000001-$short", $commit));
        $this->assertStringContainsString('has no label org.opencontainers.image.revision', $rehearse("voltikka:deploy-000001-$short", ''));
        // HEAD is a commit of this clone, but the image has another source or a tag that does not say it.
        foreach (["deploy-000001-$short" => str_repeat('a', 40), 'local-HEAD' => $commit, 'local-'.substr($commit, 0, 8) => $commit] as $tag => $label) {
            $this->assertStringContainsString("does not end in the first 12 characters of the image's own source commit $label", $rehearse("voltikka:$tag", $label));
        }
        $this->assertStringContainsString('is not in this clone', $rehearse('voltikka:deploy-000001-aaaaaaaaaaaa', str_repeat('a', 40)));
    }

    public function test_a_container_that_docker_restarted_is_never_healthy(): void
    {
        $try = 'P=run; HEALTH_URL=http://localhost/up; HEALTH_TIMEOUT=1; code=0; healthy_now %s || code=$?; echo "$code"';
        // [the probe of a web, the health status of a worker, the restart count, the result]
        foreach ([
            ['printf 200', 'healthy', 'echo 0', 0],
            ['printf 200', 'healthy', 'echo 1', 2],
            ['printf 200', 'healthy', 'exit 1', 2],
            ['printf 200', 'healthy', 'echo', 2],
            ['printf 503', 'starting', 'echo 0', 1],
            ['exit 28', 'unhealthy', 'echo 0', 1],
            ['printf 503', 'starting', 'echo 1', 2],
        ] as [$probe, $status, $count, $result]) {
            $this->fakeDocker("case \"\$*\" in *' curl '*) $probe;; *.RestartCount*) $count;; *.Health.Status*) echo $status;; *) exit 9;; esac");
            foreach (['web-new', 'worker-new'] as $name) {
                $this->assertSame("$result\n", $this->bash(sprintf($try, $name))[1], "$name $probe $status, $count");
            }
        }

        // One that becomes healthy only after a restart ends the wait as a failure, one without a restart as a success.
        $wait = 'P=run; sleep() { :; }; if succeeds_in_time 60 1 healthy_now worker-new; then echo healthy; else echo failed; fi';
        foreach ([1 => 'failed', 0 => 'healthy'] as $restarts => $result) {
            @unlink("$this->work/probes");
            $this->fakeDocker("case \"\$*\" in *.RestartCount*) echo $restarts;; *) echo >>$this->work/probes; [ \$(wc -l <$this->work/probes) -lt 3 ] && echo starting || echo healthy;; esac");
            $this->assertSame("$result\n", $this->bash($wait)[1]);
        }
    }

    /** @return array{int, string} exit code and standard output of a script that has the container helpers */
    private function bash(string $script): array
    {
        $process = new Process(
            ['bash', '-c', 'set -euo pipefail; source "$0/throwaway-mysql.sh"; '.$script, dirname(__DIR__, 3).'/scripts'],
            $this->work, ['PATH' => "$this->work/bin:".getenv('PATH')], timeout: 60,
        );

        return [$process->run(), $process->getOutput()];
    }

    private function fakeDocker(string $body): void
    {
        is_dir("$this->work/bin") || mkdir("$this->work/bin");
        file_put_contents("$this->work/bin/docker", "#!/bin/bash\n$body\n");
        chmod("$this->work/bin/docker", 0755);
    }

    /** A local server in place of a web container: `docker exec NAME command` runs the command here. */
    private function webServer(): string
    {
        // The marker file of watch_http is in the container's /tmp, not in the one of this machine.
        $this->fakeDocker('shift 2; exec "${@//\/tmp\/watch-end/'.$this->work.'/watch-end}"');
        file_put_contents("$this->work/router.php", <<<'PHP'
            <?php
            $_SERVER['REQUEST_URI'] !== '/slow' || sleep(2);
            $_SERVER['REQUEST_URI'] !== '/cut' || header('Content-Length: 1000');
            echo 'x';
            PHP);
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);
        $this->server = new Process([PHP_BINARY, '-S', $address, "$this->work/router.php"]);
        $this->server->start();
        $this->server->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'started'));

        return "http://$address";
    }

    /**
     * @param  array<string, string>  $release  migration name => body of up(), on top of the live ones
     * @param  array<string, string>  $onlyLive
     * @param  string  $listener  code of the release that runs at $event, by default after each migration
     * @return array{int, string}
     */
    private function check(array $release, array $onlyLive = [], string $listener = '', string $event = 'MigrationEnded'): array
    {
        $this->app('live', self::LIVE + $onlyLive);
        $this->app('release', $release + self::LIVE);
        if ($listener !== '') {
            file_put_contents("$this->work/release/app/Services/ListensToMigrations.php", <<<PHP
                <?php
                namespace App\Services;
                use Illuminate\Console\Events\CommandStarting;
                use Illuminate\Database\Events\{MigrationEnded, MigrationsEnded, MigrationsStarted};
                use Illuminate\Support\Facades\DB;
                use Illuminate\Support\Facades\Event;
                class ListensToMigrations extends \Illuminate\Support\ServiceProvider
                {
                    public function boot(): void
                    {
                        Event::listen($event::class, function (): void {
                            $listener
                        });
                    }
                }
                PHP);
            $providers = "$this->work/release/bootstrap/providers.php";
            file_put_contents($providers, preg_replace('/\];\s*$/', "    App\\\\Services\\\\ListensToMigrations::class,\n];\n", file_get_contents($providers), count: $added));
            $this->assertSame(1, $added);
        }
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
            $import = str_contains($up, 'DB::') ? 'use Illuminate\Support\Facades\DB;' : '';
            $parentheses = str_contains($name, 'empty_parentheses') ? '()' : '';
            file_put_contents("$app/database/migrations/$name.php", <<<PHP
                <?php
                use Illuminate\Database\Migrations\Migration;
                use Illuminate\Database\Schema\Blueprint;
                $import
                use Illuminate\Support\Facades\Schema;
                return new class$parentheses extends Migration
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
