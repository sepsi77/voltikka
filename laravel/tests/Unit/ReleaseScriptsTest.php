<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs the real scripts/deploy-image.sh and scripts/release-check.sh in a small real git repository.
 * ssh, docker, kamal, curl and date on PATH are fakes that log their calls and answer from files;
 * git and grep are the real ones, which a test can make fail.
 * /bin/bash is bash 3.2 on macOS and the system bash on Linux.
 */
class ReleaseScriptsTest extends TestCase
{
    private const FIRST = '2026_01_01_000001_create_first_table';

    private const SECOND = '2026_02_02_000002_create_second_table';

    private const APPROVED = 'sha256:aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private const OTHER = 'sha256:bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    /** Wednesday, 13:00 in Helsinki. */
    private const NOON = '2026-12-23 13:00';

    private static string $root;

    private static string $repo;

    /** The image of the older commit (only FIRST) and of the main commit (FIRST and SECOND). */
    private static string $oldTag;

    private static string $newTag;

    /** A commit on main with a migration file whose name has an ä, and a commit that is not on main. */
    private static string $umlautTag;

    private static string $unmergedTag;

    private string $fake;

    public static function setUpBeforeClass(): void
    {
        self::$root = sys_get_temp_dir().'/voltikka-release-scripts-'.bin2hex(random_bytes(6));
        self::$repo = self::$root.'/repo';
        $migrations = self::$repo.'/laravel/database/migrations';
        mkdir($migrations, 0755, true);
        mkdir(self::$root.'/bin');

        self::git('init -q -b main');
        file_put_contents($migrations.'/'.self::FIRST.'.php', '');
        self::git('add . && git commit -qm first');
        self::$oldTag = 'deploy-000001-'.substr(self::git('rev-parse HEAD'), 0, 12);
        file_put_contents($migrations.'/2026_01_15_000001_lisää_taulu.php', '');
        self::git('add . && git commit -qm umlaut');
        self::$umlautTag = 'deploy-000003-'.substr(self::git('rev-parse HEAD'), 0, 12);
        self::git('rm -q laravel/database/migrations/2026_01_15*');
        file_put_contents($migrations.'/'.self::SECOND.'.php', '');
        file_put_contents($migrations.'/AGENTS.md', '');
        self::git('add . && git commit -qm second');
        self::$newTag = 'deploy-000002-'.substr(self::git('rev-parse HEAD'), 0, 12);
        self::git('clone -q --bare . ../origin.git && git remote add origin ../origin.git');
        self::$unmergedTag = 'deploy-000004-'.substr(self::git('commit-tree -m unmerged -p HEAD HEAD^{tree}'), 0, 12);

        foreach (self::fakes() as $name => $body) {
            file_put_contents(self::$root.'/bin/'.$name, "#!/bin/bash\n".$body);
            chmod(self::$root.'/bin/'.$name, 0755);
        }
    }

    public static function tearDownAfterClass(): void
    {
        exec('rm -rf '.escapeshellarg(self::$root));
    }

    protected function setUp(): void
    {
        $this->fake = self::$root.'/'.bin2hex(random_bytes(6));
        mkdir($this->fake);
        $this->answer('digest', self::APPROVED);
        $this->answer('digest-old', self::OTHER);
        $this->answer('migrations', self::FIRST."\n".self::SECOND);
        $this->answer('web', $this->container(self::$oldTag, self::OTHER));
        $this->answer('worker', $this->container(self::$oldTag, self::OTHER));
        // What runs after `kamal deploy`.
        $this->answer('web.deployed', $this->container(self::$newTag, self::APPROVED));
        $this->answer('worker.deployed', $this->container(self::$newTag, self::APPROVED));
        $this->answer('curl', '200');
        $this->answer('backups', $this->backup('2026-12-23 03:01'));
        $this->answer('checkpoints', $this->checkpoints());
        $this->answer('pollers', 'workflow=12s activity=3s');
        $this->answer('container-log', '2026-12-23 11:00:00 INFO Worker started');
        $this->answer('laravel-log', 'end');
    }

    public function test_an_approved_deploy_runs_kamal_once_and_checks_every_role(): void
    {
        $this->answer('migrations', self::FIRST);

        [$exit, $output] = $this->deploy('--yes --digest '.self::APPROVED.' --migrations '.self::SECOND.' '.self::$newTag);

        $this->assertSame(0, $exit, $output);
        $this->assertSame(['deploy --skip-push --version '.self::$newTag], $this->calls('kamal'));
        $this->assertStringContainsString('The web role runs '.self::$newTag, $output);
        $this->assertStringContainsString('The worker role runs '.self::$newTag, $output);
    }

    public function test_a_person_can_still_deploy_with_the_prompt_and_without_the_new_options(): void
    {
        [$exit, $output] = $this->deploy('--role web '.self::$newTag, input: "deploy\n");
        $this->assertSame(0, $exit, $output);
        $this->assertSame(['deploy --skip-push --version '.self::$newTag.' --roles web'], $this->calls('kamal'));
    }

    public function test_a_worker_only_deploy_replaces_only_the_worker(): void
    {
        [$exit, $output] = $this->deploy('--yes --role worker NEW');
        $this->assertSame(0, $exit, $output);
        $this->assertSame(['deploy --skip-push --version '.self::$newTag.' --roles worker'], $this->calls('kamal'));
        $this->assertStringContainsString('The worker role runs '.self::$newTag, $output);
        $this->assertStringNotContainsString('The web role runs', $output);
    }

    #[DataProvider('windowOpensDuringTheDeploy')]
    public function test_the_worker_window_is_checked_again_just_before_kamal(string $arguments, string $crossing, bool $refused): void
    {
        $this->answer($crossing, (string) self::epoch('2026-12-23 04:00'));

        [$exit, $output] = $this->deploy($arguments.' NEW', '2026-12-23 03:59', "deploy\n");

        $this->assertStringContainsString('Effect: ', $output, 'The first window check passed.');
        $this->assertSame($refused ? 1 : 0, $exit, $output);
        $this->assertCount($refused ? 0 : 1, $this->calls('kamal'));
        $this->assertSame($refused, str_contains($output, 'Refusing to deploy the worker role at 04:00'), $output);
    }

    /** @return array<string, array{string, string, bool}> */
    public static function windowOpensDuringTheDeploy(): array
    {
        // The ledger is the last read before the prompt, and again the last read before Kamal.
        return [
            'at the prompt, both roles' => ['', 'now.after-migrations-1', true],
            'at the prompt, worker only' => ['--role worker', 'now.after-migrations-1', true],
            'during the last read' => ['--yes --role worker', 'now.after-migrations-2', true],
            'with the override' => ['--role worker --morning-checks-passed', 'now.after-migrations-1', false],
            'web only' => ['--role web', 'now.after-migrations-1', false],
        ];
    }

    public function test_a_wrong_word_at_the_prompt_cancels(): void
    {
        [$exit] = $this->deploy(self::$newTag, input: "no\n");
        $this->assertSame(1, $exit);
        $this->assertSame([], $this->calls('kamal'));
    }

    public function test_a_rollback_to_an_image_with_fewer_migrations_is_not_refused(): void
    {
        $this->answer('web.deployed', $this->container(self::$oldTag, self::OTHER));
        $this->answer('worker.deployed', $this->container(self::$oldTag, self::OTHER));

        [$exit, $output] = $this->deploy('--yes '.self::$oldTag);
        $this->assertSame(0, $exit, $output);
        $this->assertCount(1, $this->calls('kamal'));
    }

    /** @param array<string, string|int> $answers */
    #[DataProvider('refusedDeploys')]
    public function test_a_refused_deploy_never_calls_kamal(string $arguments, array $answers, string $reason, string $now = self::NOON, string $tag = 'NEW'): void
    {
        foreach ($answers as $name => $answer) {
            $this->answer($name, $answer);
        }

        [$exit, $output] = $this->deploy("--yes {$arguments} {$tag}", $now);

        $this->assertNotSame(0, $exit);
        $this->assertStringContainsString($reason, $output);
        $this->assertSame([], $this->calls('kamal'));
    }

    /** @return array<string, array<int, mixed>> */
    public static function refusedDeploys(): array
    {
        $approved = '--digest '.self::APPROVED;
        $all = self::FIRST."\n".self::SECOND;

        return [
            'the tag resolves to another digest' => [$approved, ['digest' => self::OTHER], 'resolves to '.self::OTHER],
            'the tag is not in the registry' => [$approved, ['digest' => 1], 'not readable in GHCR'],
            'the digest changes between the checks' => [$approved, ['digest.next' => self::OTHER], 'resolves to '.self::OTHER],
            'the digest changes, no approved digest given' => ['', ['digest.next' => self::OTHER], 'resolves to '.self::OTHER],
            'an unapproved pending migration' => [$approved, ['migrations' => self::FIRST], 'pending migrations are '.self::SECOND],
            'an unapproved pending migration, web only' => ['--role web', ['migrations' => self::FIRST], 'pending migrations are '.self::SECOND],
            'an approved migration that is not pending' => ['--migrations '.self::SECOND, [], 'pending migrations are none'],
            'one more pending than approved' => ['--migrations '.self::SECOND, ['migrations' => '2025_01_01_000000_older'], 'pending migrations are '.self::FIRST.', '.self::SECOND],
            'the pending set changes between the checks' => ['', ['migrations' => $all, 'migrations.next' => self::FIRST], 'pending migrations are '.self::SECOND],
            'an unreadable ledger' => ['', ['migrations' => 255], 'migrations table could not be read'],
            'an empty ledger' => ['', ['migrations' => ''], 'migrations table could not be read'],
            'a ledger that is not a list of migrations' => ['', ['migrations' => 'ERROR 1045 (28000)'], 'migrations table could not be read'],
            'one malformed line in the ledger' => ['', ['migrations' => $all."\n2026_03_03_000003_a,2026_03_03_000004_b"], 'migrations table could not be read'],
            'an empty line in the ledger' => ['', ['migrations' => self::FIRST."\n\n".self::SECOND], 'migrations table could not be read'],
            'a listing of the migration files that breaks off' => ['', ['git-ls-tree-fails' => ''], 'the migration files of commit'],
            'a migration file name with an umlaut' => ['', [], 'a migration file with an unsupported name', self::NOON, 'UMLAUT'],
            'a source commit that is not on main' => ['', [], 'is not on origin/main', self::NOON, 'UNMERGED'],
            'an unknown source commit' => ['', [], 'does not have the source commit', self::NOON, 'deploy-000009-0123456789ab'],
            'a mutable tag' => ['', [], "Refusing tag 'latest'", self::NOON, 'latest'],
            'main cannot be fetched' => ['', ['git-fetch-fails' => ''], 'origin/main could not be fetched'],
            'a worker image ahead of the ledger' => ['--role worker', ['migrations' => self::FIRST], 'web role owns migrations'],
            'migrations approved for a worker release' => ['--role worker --migrations '.self::SECOND, [], 'web role owns migrations'],
            'the worker at 04:00' => ['--role worker', [], 'Refusing to deploy the worker role', '2026-12-23 04:00'],
            'both roles at 08:59' => ['', [], 'Refusing to deploy the worker role', '2026-12-23 08:59'],
        ];
    }

    public function test_a_deploy_fails_when_the_health_answer_breaks_off(): void
    {
        $this->answer('curl-exit', '28');
        [$exit, $output] = $this->deploy('--yes NEW');
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('200, curl exit 28', $output);
        $this->assertStringContainsString('The health check failed', $output);
    }

    #[DataProvider('wrongContainersAfterDeploy')]
    public function test_a_deploy_fails_when_a_role_does_not_run_the_approved_image(string $running, string $reason): void
    {
        $this->answer('worker.deployed', $running === '' ? '' : self::tags($running));

        [$exit, $output] = $this->deploy('--yes '.self::$newTag);

        $this->assertSame(1, $exit);
        $this->assertStringContainsString($reason, $output);
    }

    /** @return array<string, array{string, string}> */
    public static function wrongContainersAfterDeploy(): array
    {
        $new = 'ghcr.io/sepsi77/voltikka:NEW ["ghcr.io/sepsi77/voltikka@'.self::APPROVED.'"]';

        return [
            'the old tag still runs' => [str_replace('NEW', 'OLD', $new), 'the worker container runs deploy-000001-'],
            'another digest of the tag' => [str_replace(self::APPROVED, self::OTHER, $new), 'the worker container runs digest '.self::OTHER],
            'two containers' => [$new."\n".$new, 'more than one running worker container'],
            'no container' => ['', 'no running worker container'],
        ];
    }

    public function test_the_check_before_a_release_reports_every_fact(): void
    {
        [$exit, $output] = $this->check('before '.self::$newTag);

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('| Target image | OK | `'.self::$newTag.'` '.self::APPROVED.' |', $output);
        $this->assertStringContainsString('| Current web | OK | `'.self::$oldTag.'` '.self::OTHER.' |', $output);
        $this->assertStringContainsString('| Current worker | OK | `'.self::$oldTag.'` '.self::OTHER.' |', $output);
        $this->assertStringContainsString('| Source commit | OK | '.self::git('rev-parse HEAD').' |', $output);
        $this->assertStringContainsString('| Pending migrations | OK | none |', $output);
        $this->assertStringContainsString('| /up | OK | 200 |', $output);
        $this->assertStringContainsString('| Newest database backup | OK | 9 h 59 min old |', $output);
        $this->assertStringContainsString('| Worker window | OK | 900 min until 04:00 Helsinki', $output);
        $this->assertStringContainsString('eex_futures ready, morning_retail ready, morning_forecast failed', $output);
        $this->assertStringContainsString('Result: OK', $output);
        $this->assertSame([], $this->calls('kamal'));
    }

    /** @param array<string, string|int> $answers */
    #[DataProvider('failedChecks')]
    public function test_a_failed_or_unknown_check_is_never_a_pass(string $arguments, array $answers, string $row): void
    {
        foreach ($answers as $name => $answer) {
            $this->answer($name, is_string($answer) ? self::tags($answer) : $answer);
        }

        [$exit, $output] = $this->check($arguments.' '.(str_starts_with($arguments, 'after') ? 'OLD' : 'NEW'));

        $this->assertSame(1, $exit, $output);
        $this->assertStringContainsString($row, $output);
        $this->assertSame(1, substr_count($output, '| FAILED |'), $output);
        $this->assertStringContainsString('Result: FAILED (1)', $output);
        $this->assertSame([], $this->calls('kamal'));
    }

    /** @return array<string, array{string, array<string, string|int>, string}> */
    public static function failedChecks(): array
    {
        $retail = fn (string $status, string $complete): array => ['checkpoints' => str_replace("morning_retail\tready\ttrue", "morning_retail\t{$status}\t{$complete}", self::checkpoints())];
        $runs = fn (string $tag): string => 'ghcr.io/sepsi77/voltikka:'.$tag.' ["ghcr.io/sepsi77/voltikka@'.self::OTHER.'"]';

        return [
            'no current worker' => ['before', ['worker' => ''], '| Current worker | FAILED | no running worker container |'],
            'the server does not answer for web' => ['before', ['web' => 255], '| Current web | FAILED |'],
            'a current tag of another form' => ['before', ['web' => $runs('latest')], "| Current web | FAILED | 'latest' is not a deploy-NNNNNN-<sha12> tag |"],
            'a current image from an unmerged commit' => ['before', ['worker' => $runs('UNMERGED')], '| Current worker | FAILED | the source commit'],
            'main cannot be fetched' => ['before', ['git-fetch-fails' => ''], '| origin/main | FAILED |'],
            'the target is not in the registry' => ['before', ['digest' => 1], '| Target image | FAILED |'],
            'an unapproved migration' => ['before', ['migrations' => self::FIRST], '| Pending migrations | FAILED | pending migrations are '.self::SECOND],
            'an approved migration that is not pending' => ['before --migrations '.self::SECOND, [], '| Pending migrations | FAILED |'],
            'an unreadable ledger' => ['before', ['migrations' => 255], '| Pending migrations | FAILED |'],
            'an unhealthy site' => ['before', ['curl' => '503'], '| /up | FAILED | HTTP 503 |'],
            'an unhealthy site, status 200 in a broken transfer' => ['before', ['curl-exit' => '28'], '| /up | FAILED | HTTP 200, curl exit 28 |'],
            'a broken health transfer after a release' => ['after', ['curl-exit' => '28'], '| /up | FAILED | HTTP 200, curl exit 28 |'],
            'a backup one second older than 24 hours' => ['before', ['backups' => self::backup('2026-12-22 12:59:59')], '| Newest database backup | FAILED | 24 h 0 min 1 s old'],
            'a backup from the future' => ['before', ['backups' => self::backup('2026-12-23 13:00:01')], '| Newest database backup | FAILED |'],
            'an empty backup' => ['before', ['backups' => str_replace(' 52428800 ', ' 0 ', self::backup('2026-12-23 03:01'))], '| Newest database backup | FAILED |'],
            'a fresh files-only backup, no fresh database backup' => ['before', ['backups' => self::backup('2026-12-23 03:01', '-files')."\n".self::backup('2026-12-22 03:01')], '| Newest database backup | FAILED | 33 h 59 min'],
            'no backup' => ['before', ['backups' => 'Error'], '| Newest database backup | FAILED |'],
            'an unreadable backup list' => ['before', ['backups' => 1], '| Newest database backup | FAILED |'],
            'a running morning consumer' => ['before', $retail('running', 'false'), '| Morning checkpoints | FAILED | NOT FINAL'],
            'a waiting morning consumer' => ['before', $retail('waiting', 'NULL'), 'morning_retail waiting'],
            'a manual run of a consumer' => ['before', $retail('ready', 'false'), 'morning_retail ready without scheduled_complete'],
            'a ready consumer without metadata' => ['before', $retail('ready', 'NULL'), 'morning_retail ready without scheduled_complete'],
            'a status that no morning writer has' => ['before', $retail('incomplete', 'true'), 'morning_retail incomplete'],
            'only checkpoints of yesterday' => ['before', ['checkpoints' => str_replace('12-23', '12-22', self::checkpoints())], 'eex_futures missing'],
            'unreadable checkpoints' => ['before', ['checkpoints' => 255], '| Morning checkpoints | FAILED | could not be read |'],
            'a stale or foreign poller' => ['after', ['pollers' => 1], '| Worker pollers | FAILED |'],
            'poller output that proves nothing' => ['after', ['pollers' => ''], '| Worker pollers | FAILED |'],
            'an unreadable container log' => ['after --role web', ['container-log' => 255], '| Error lines, web container | FAILED |'],
            'a container log that is not searched to its end' => ['after --role web', ['grep-fails' => '1'], '| Error lines, web container | FAILED | the log could not be searched |'],
            'a container log that cannot be searched' => ['after --role web', ['grep-fails' => '2'], '| Error lines, web container | FAILED | the log could not be searched |'],
            'a cut-off application log' => ['after', ['laravel-log' => '[2026-12-23 10:55:00] production.ERROR:'], '| Error lines, laravel.log | FAILED |'],
            'an empty answer for the application log' => ['after', ['laravel-log' => ''], '| Error lines, laravel.log | FAILED |'],
            'an unknown line in the application log' => ['after', ['laravel-log' => "[2026-12-23 10:55] production.ERROR:\nend"], '| Error lines, laravel.log | FAILED |'],
        ];
    }

    /** @param array<string, string|int> $files */
    #[DataProvider('applicationLogs')]
    public function test_the_command_for_the_application_log_ends_only_after_a_complete_read(array $files, string $row): void
    {
        // The real command string runs in a local shell; docker only starts what follows the container ID.
        mkdir($this->fake.'/server');
        $files += ['server/docker' => "#!/bin/bash\nif [ \"$1\" = ps ]; then echo id; exit; fi\nshift 2\nexec \"$@\"\n"];
        foreach ($files as $name => $content) {
            file_put_contents($this->fake.'/'.$name, $content);
            chmod($this->fake.'/'.$name, 0755);
        }

        [$exit, $output] = $this->check('after OLD');

        $this->assertStringContainsString('| Error lines, laravel.log | '.$row, $output);
        $this->assertStringNotContainsString('secret', $output);
        $this->assertSame(str_starts_with($row, 'OK') ? 0 : 1, $exit, $output);
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function applicationLogs(): array
    {
        $log = "[2026-12-23 10:55:00] production.ERROR: secret\n#0 trace\n[2026-12-23 10:56:00] production.INFO: fine\n";
        $real = fn (string $tool): string => 'PATH="${PATH#*/server:}" '.$tool.' "$@"';

        return [
            'one error' => [['laravel.log' => $log], 'OK | 1 in'],
            'no match' => [['laravel.log' => "nothing here\n"], 'OK | 0 in'],
            'another time format' => [['laravel.log' => $log."[2026-12-23T10:57:00.123456+00:00] production.ERROR: secret\n"], 'FAILED'],
            'no channel name' => [['laravel.log' => "[2026-12-23 10:57:00] ERROR: secret\n"], 'FAILED'],
            'no file' => [[], 'FAILED'],
            'tail breaks off' => [['laravel.log' => $log, 'server/tail' => "#!/bin/bash\n{$real('tail')}\nexit 1\n"], 'FAILED'],
            'grep breaks off' => [['laravel.log' => $log, 'server/grep' => "#!/bin/bash\n{$real('grep')}\nexit 2\n"], 'FAILED'],
        ];
    }

    public function test_a_changed_image_of_one_role_shows_only_in_the_row_of_that_role(): void
    {
        [, $first] = $this->check('before NEW');
        $this->answer('worker', $this->container(self::$newTag, self::APPROVED));
        [$exit, $second] = $this->check('before NEW');

        $this->assertSame(0, $exit, $second);
        $old = '`'.self::$oldTag.'` '.self::OTHER;
        $this->assertStringContainsString("| Current web | OK | {$old} |", $first);
        $this->assertStringContainsString("| Current worker | OK | {$old} |", $first);
        $this->assertStringContainsString("| Current web | OK | {$old} |", $second);
        $this->assertStringContainsString('| Current worker | OK | `'.self::$newTag.'` '.self::APPROVED.' |', $second);

        // The same tag, another digest: the registry no longer has the running image under its tag.
        $this->answer('worker', $this->container(self::$newTag, self::OTHER));
        [$exit, $third] = $this->check('before NEW');
        $this->assertSame(1, $exit);
        $this->assertStringContainsString("| Current web | OK | {$old} |", $third);
        $this->assertStringContainsString('| Current worker | FAILED | no rollback target: `'.self::$newTag.'` runs '.self::OTHER, $third);
    }

    public function test_a_release_with_a_migration_goes_web_first_and_then_worker(): void
    {
        $this->answer('migrations', self::FIRST);
        [$exit, $output] = $this->check('before --migrations '.self::SECOND.' NEW');
        $this->assertSame(0, $exit, $output);

        [$exit, $output] = $this->check('before --role worker NEW');
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('the web role owns migrations, so deploy web first', $output);

        // The new web applied the migration.
        $this->answer('migrations', self::FIRST."\n".self::SECOND);
        $this->answer('web', $this->container(self::$newTag, self::APPROVED));
        [$exit, $output] = $this->check('before --role worker NEW');
        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('| Pending migrations | OK | none |', $output);
    }

    public function test_an_unmerged_source_commit_is_a_failed_row(): void
    {
        [$exit, $output] = $this->check('before UNMERGED');
        $this->assertSame(1, $exit);
        $this->assertMatchesRegularExpression('/\| Source commit \| FAILED \| .* is not on origin\/main \|/', $output);
        $this->assertStringContainsString('| Pending migrations | FAILED |', $output);
    }

    public function test_the_window_is_judged_with_the_time_after_the_server_reads(): void
    {
        $this->answer('now.after-checkpoints-1', (string) self::epoch('2026-12-23 04:00'));
        [$exit, $output] = $this->check('before --role worker NEW', '2026-12-23 00:10');
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('| Worker window | FAILED | 04:00 Helsinki is inside 04:00-09:00 |', $output);
    }

    #[DataProvider('windowTimes')]
    public function test_the_worker_window_covers_two_drains_two_starts_and_the_watch(string $now, bool $fits): void
    {
        $date = substr($now, 0, 10);
        $this->answer('backups', $this->backup($date.' 00:00'));
        $this->answer('checkpoints', str_replace('2026-12-23', $date, $this->checkpoints()));

        [$exit, $output] = $this->check('before --role worker '.self::$newTag, $now);

        $this->assertStringContainsString('| Worker window | '.($fits ? 'OK' : 'FAILED').' |', $output);
        $this->assertSame($fits ? 0 : 1, $exit, $output);
    }

    /** @return array<string, array{string, bool}> */
    public static function windowTimes(): array
    {
        return [
            'just before the window' => ['2026-12-23 03:59', false],
            'the window starts' => ['2026-12-23 04:00', false],
            'the window ends' => ['2026-12-23 08:59', false],
            'after the window' => ['2026-12-23 09:00', true],
            // 2027-03-28 03:00 becomes 04:00, so the night is one hour shorter.
            'the short night, one hour earlier' => ['2027-03-27 23:22', true],
            'the short night, too late' => ['2027-03-27 23:23', false],
            // 2027-10-31 04:00 becomes 03:00, so the night is one hour longer.
            'the long night, one hour later' => ['2027-10-31 01:22', true],
            'the long night, too late' => ['2027-10-31 01:23', false],
        ];
    }

    public function test_the_worker_budget_follows_the_limits_of_the_kamal_configuration(): void
    {
        $deploy = file_get_contents(dirname(__DIR__, 3).'/config/deploy.yml');
        preg_match('/^  worker:.*?stop_timeout: (\d+)/ms', $deploy, $drain);
        preg_match('/^deploy_timeout: (\d+)/m', $deploy, $start);
        // Deploy and rollback, the watch and the margin.
        $budget = 2 * $drain[1] / 60 + 2 * $start[1] / 60 + 30 + 15;
        $window = new \DateTimeImmutable('2026-12-23 04:00');

        foreach ([[$budget + 1, 'OK'], [$budget, 'FAILED']] as [$minutes, $result]) {
            [, $output] = $this->check('before --role worker NEW', $window->modify("-{$minutes} minutes")->format('Y-m-d H:i'));
            $this->assertStringContainsString("| Worker window | {$result} | {$minutes} min until 04:00", $output);
            $this->assertStringContainsString("the release needs {$budget} min", $output);
        }
    }

    public function test_the_check_after_a_release_counts_error_lines_and_never_prints_them(): void
    {
        $this->answer('container-log', "x ERROR secret-detail\nx INFO fine\n{\"level\":\"error\"}");
        // Now is 11:00 UTC: one error is inside the last 10 minutes.
        $this->answer('laravel-log', "[2026-12-23 10:40:00] production.ERROR:\n[2026-12-23 10:55:00] production.ERROR:\nend");

        [$exit, $output] = $this->check('after '.self::$oldTag);

        $this->assertSame(0, $exit, $output);
        $this->assertStringContainsString('| Worker pollers | OK | this container last polled: workflow=12s activity=3s |', $output);
        $this->assertStringContainsString('| Error lines, web container | OK | 2 in the last 10 min', $output);
        $this->assertStringContainsString('| Error lines, laravel.log | OK | 1 in the last 10 min', $output);
        $this->assertStringNotContainsString('secret-detail', $output);
        $this->assertFileEquals(dirname(__DIR__, 3).'/scripts/temporal-pollers.py', $this->fake.'/pollers.stdin');
    }

    public function test_the_check_after_a_release_fails_on_the_wrong_image(): void
    {
        [$exit, $output] = $this->check('after '.self::$newTag);
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('| Running web | FAILED | the web container runs '.self::$oldTag, $output);
        $this->assertStringContainsString('| Running worker | FAILED | the worker container runs '.self::$oldTag, $output);
    }

    public function test_every_server_command_is_a_documented_fixed_string_on_the_one_transport(): void
    {
        $environment = ['VOLTIKKA_PRODUCTION_SSH' => 'release-ssh -i key voltikka-release'];
        $this->check('before '.self::$newTag, environment: $environment);
        $this->check('after '.self::$newTag, environment: $environment);
        $this->check('after --role worker '.self::$newTag, environment: $environment);
        $this->deploy('--yes '.self::$newTag, environment: $environment);

        $this->assertSame([], $this->calls('ssh'), 'The override replaces the whole transport.');
        $commands = array_values(array_unique($this->calls('release-ssh')));
        sort($commands);
        preg_match('/<!-- production-commands -->\n```\n(.*?)\n```/s', file_get_contents(dirname(__DIR__, 3).'/scripts/AGENTS.md'), $list);
        $documented = explode("\n", $list[1]);
        sort($documented);
        $this->assertSame($documented, array_map(fn (string $call) => str_replace('-i key voltikka-release ', '', $call), $commands));
    }

    /** @return array{int, string} */
    private function deploy(string $arguments, string $now = self::NOON, string $input = '', array $environment = []): array
    {
        return $this->run_script('deploy-image.sh '.$arguments, $now, $input, $environment);
    }

    /** @return array{int, string} */
    private function check(string $arguments, string $now = self::NOON, array $environment = []): array
    {
        return $this->run_script('release-check.sh '.$arguments, $now, '', $environment);
    }

    /** @return array{int, string} */
    private function run_script(string $command, string $now, string $input, array $environment): array
    {
        $this->answer('now', (string) self::epoch($now));
        $process = proc_open(
            '/bin/bash '.escapeshellarg(dirname(__DIR__, 3).'/scripts').'/'.self::tags($command).' 2>&1',
            [['pipe', 'r'], ['pipe', 'w']],
            $pipes,
            self::$repo,
            $environment + [
                'PATH' => self::$root.'/bin:'.getenv('PATH'),
                'HOME' => self::$root,
                'FAKE' => $this->fake,
            ],
        );
        fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);

        return [proc_close($process), $output];
    }

    private static function tags(string $text): string
    {
        return strtr($text, ['NEW' => self::$newTag, 'OLD' => self::$oldTag, 'UMLAUT' => self::$umlautTag, 'UNMERGED' => self::$unmergedTag]);
    }

    /** A string is the fake's output; an integer is its exit code. */
    private function answer(string $name, string|int $answer): void
    {
        file_put_contents($this->fake.'/'.$name, is_int($answer) ? "exit {$answer}" : $answer);
    }

    /** @return list<string> */
    private function calls(string $name): array
    {
        $file = $this->fake.'/calls.'.$name;

        return is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [];
    }

    private function container(string $tag, string $digest): string
    {
        return "ghcr.io/sepsi77/voltikka:{$tag} [\"ghcr.io/sepsi77/voltikka@{$digest}\"]";
    }

    private static function backup(string $helsinki, string $suffix = ''): string
    {
        return 'backup '.self::epoch($helsinki).' 52428800 voltikka-'.strtr($helsinki, ' :', '--')."{$suffix}.zip";
    }

    private static function checkpoints(): string
    {
        return "2026-12-22\tmorning_retail\twaiting\tNULL\n2026-12-23\teex_futures\tready\tNULL\n2026-12-23\tcontract_import\tready\tNULL\n"
            ."2026-12-23\tmorning_retail\tready\ttrue\n2026-12-23\tmorning_forecast\tfailed\tfalse";
    }

    private static function epoch(string $helsinki): int
    {
        return (new \DateTimeImmutable($helsinki, new \DateTimeZone('Europe/Helsinki')))->getTimestamp();
    }

    private static function git(string $command): string
    {
        exec('cd '.escapeshellarg(self::$repo).' && export HOME=.. GIT_AUTHOR_NAME=t GIT_AUTHOR_EMAIL=t@t GIT_COMMITTER_NAME=t GIT_COMMITTER_EMAIL=t@t && git '.$command.' 2>&1', $output, $exit);
        self::assertSame(0, $exit, implode("\n", $output));

        return implode("\n", $output);
    }

    /** @return array<string, string> */
    private static function fakes(): array
    {
        // `NAME.next` replaces NAME after its first answer. `now.after-NAME-2` becomes the time after the second.
        $answer = <<<'BASH'
        answer() {
          local text; text="$(cat "$FAKE/$1")"
          echo >> "$FAKE/count.$1"
          local later; later="$FAKE/now.after-$1-$(($(wc -l < "$FAKE/count.$1")))"
          if [[ -f "$later" ]]; then mv "$later" "$FAKE/now"; fi
          if [[ -f "$FAKE/$1.next" ]]; then mv "$FAKE/$1.next" "$FAKE/$1"; fi
          if [[ "$text" =~ ^exit\ ([0-9]+)$ ]]; then exit "${BASH_REMATCH[1]}"; fi
          printf '%s\n' "$text"
        }

        BASH;
        $ssh = $answer.<<<'BASH'
        while [[ $# -gt 1 && "$(basename "$0")" == ssh ]]; do shift; done
        echo "$*" >> "$FAKE/calls.$(basename "$0")"
        case "${!#}" in
          *'FROM migrations'*) answer migrations ;;
          *data_freshness_checkpoints*) answer checkpoints ;;
          *tinker*) answer backups ;;
          *'/bin/python -') cat > "$FAKE/pollers.stdin"; answer pollers ;;
          'docker logs'*) answer container-log ;;
          *laravel.log*)
            if [[ ! -d "$FAKE/server" ]]; then answer laravel-log; exit; fi
            command="${!#}"; logs=/app/storage/logs
            PATH="$FAKE/server:$PATH" exec /bin/bash -c "${command//$logs/$FAKE}" ;;
          'for id in '*role=web*) answer web ;;
          'for id in '*role=worker*) answer worker ;;
          *) echo "unexpected command" >&2; exit 99 ;;
        esac
        BASH;

        $real = fn (string $tool, string $failure): string => 'real='.escapeshellarg(trim((string) shell_exec("command -v {$tool}")))."\n{$failure}\nexec \"\$real\" \"\$@\"\n";

        return [
            'ssh' => $ssh,
            'release-ssh' => $ssh,
            'docker' => $answer.<<<'BASH'
            [[ "$1 $2 $3" == "buildx imagetools inspect" ]] || exit 99
            case "${!#}" in *:deploy-000001-*) answer digest-old ;; *) answer digest ;; esac
            BASH,
            'git' => $real('git', 'if [[ -f "$FAKE/git-$1-fails" ]]; then "$real" "$@"; exit 128; fi'),
            // Only the search in the container log fails.
            'grep' => $real('grep', 'if [[ "$1" == -cE && -f "$FAKE/grep-fails" ]]; then exit "$(cat "$FAKE/grep-fails")"; fi'),
            'kamal' => <<<'BASH'
            echo "$*" >> "$FAKE/calls.kamal"
            case "$*" in *'--roles worker') ;; *) cp "$FAKE/web.deployed" "$FAKE/web" ;; esac
            case "$*" in *'--roles web') ;; *) cp "$FAKE/worker.deployed" "$FAKE/worker" ;; esac
            BASH,
            'curl' => $answer.'answer curl; if [[ -f "$FAKE/curl-exit" ]]; then exit "$(cat "$FAKE/curl-exit")"; fi',
            // BSD and GNU date take a fixed time differently, so PHP formats it.
            'date' => <<<'BASH'
            exec php -r '$d = (new DateTime("@".trim(file_get_contents(getenv("FAKE")."/now"))))->setTimezone(new DateTimeZone(getenv("TZ") ?: "UTC")); echo strtr(substr($argv[1], 1), ["%s" => $d->format("U"), "%H" => $d->format("H"), "%M" => $d->format("i"), "%z" => $d->format("O")]), "\n";' -- "$1"
            BASH,
        ];
    }
}
