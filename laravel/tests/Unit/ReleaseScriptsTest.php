<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs the real scripts/deploy-image.sh and scripts/release-check.sh in a small real git repository.
 * ssh, docker, kamal, curl and date on PATH are fakes that log their calls and answer from files.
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
        file_put_contents($migrations.'/'.self::SECOND.'.php', '');
        file_put_contents($migrations.'/AGENTS.md', '');
        self::git('add . && git commit -qm second');
        self::$newTag = 'deploy-000002-'.substr(self::git('rev-parse HEAD'), 0, 12);
        self::git('clone -q --bare . ../origin.git && git remote add origin ../origin.git');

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

    public function test_a_wrong_word_at_the_prompt_cancels(): void
    {
        [$exit] = $this->deploy(self::$newTag, input: "no\n");
        $this->assertSame(1, $exit);
        $this->assertSame([], $this->calls('kamal'));
    }

    public function test_a_rollback_to_an_image_with_fewer_migrations_is_not_refused(): void
    {
        $this->answer('web.deployed', $this->container(self::$oldTag, self::APPROVED));
        $this->answer('worker.deployed', $this->container(self::$oldTag, self::APPROVED));

        [$exit, $output] = $this->deploy('--yes '.self::$oldTag);
        $this->assertSame(0, $exit, $output);
        $this->assertCount(1, $this->calls('kamal'));
    }

    /** @param array<string, string|int> $answers */
    #[DataProvider('refusedDeploys')]
    public function test_a_refused_deploy_never_calls_kamal(string $arguments, array $answers, string $reason, string $now = self::NOON): void
    {
        foreach ($answers as $name => $answer) {
            $this->answer($name, $answer);
        }

        [$exit, $output] = $this->deploy('--yes '.$arguments.' NEW', $now);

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
            'a worker image ahead of the ledger' => ['--role worker', ['migrations' => self::FIRST], 'web role owns migrations'],
            'migrations approved for a worker release' => ['--role worker --migrations '.self::SECOND, [], 'web role owns migrations'],
            'the worker at 04:00' => ['--role worker', [], 'Refusing to deploy the worker role', '2026-12-23 04:00'],
            'both roles at 08:59' => ['', [], 'Refusing to deploy the worker role', '2026-12-23 08:59'],
        ];
    }

    public function test_a_tag_whose_source_commit_is_unknown_is_refused(): void
    {
        [$exit, $output] = $this->deploy('--yes deploy-000009-0123456789ab');
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('does not have the source commit', $output);
        $this->assertSame([], $this->calls('kamal'));
    }

    #[DataProvider('wrongContainersAfterDeploy')]
    public function test_a_deploy_fails_when_a_role_does_not_run_the_approved_image(string $running, string $reason): void
    {
        $this->answer('worker.deployed', $running === '' ? '' : strtr($running, ['NEW' => self::$newTag, 'OLD' => self::$oldTag]));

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
            $this->answer($name, $answer);
        }

        [$exit, $output] = $this->check($arguments.' '.(str_starts_with($arguments, 'after') ? self::$oldTag : self::$newTag));

        $this->assertSame(1, $exit, $output);
        $this->assertStringContainsString($row, $output);
        $this->assertSame(1, substr_count($output, '| FAILED |'), $output);
        $this->assertStringContainsString('Result: FAILED (1)', $output);
        $this->assertSame([], $this->calls('kamal'));
    }

    /** @return array<string, array{string, array<string, string|int>, string}> */
    public static function failedChecks(): array
    {
        $running = "2026-12-23\teex_futures\tready\n2026-12-23\tmorning_retail\trunning\n2026-12-23\tmorning_forecast\tready";
        // The two image rows of `after` pass only when the registry digest is the running one.
        $after = ['digest' => self::OTHER];

        return [
            'no current worker' => ['before', ['worker' => ''], '| Current worker | FAILED | no running worker container |'],
            'the server does not answer for web' => ['before', ['web' => 255], '| Current web | FAILED |'],
            'the target is not in the registry' => ['before', ['digest' => 1], '| Target image | FAILED |'],
            'an unapproved migration' => ['before', ['migrations' => self::FIRST], '| Pending migrations | FAILED | pending migrations are '.self::SECOND],
            'an approved migration that is not pending' => ['before --migrations '.self::SECOND, [], '| Pending migrations | FAILED |'],
            'an unreadable ledger' => ['before', ['migrations' => 255], '| Pending migrations | FAILED |'],
            'an unhealthy site' => ['before', ['curl' => '503'], '| /up | FAILED | HTTP 503 |'],
            'a backup older than 24 hours' => ['before', ['backups' => self::backup('2026-12-22 12:59')], '| Newest database backup | FAILED | 24 h 1 min old'],
            'no backup' => ['before', ['backups' => 'Error'], '| Newest database backup | FAILED |'],
            'an unreadable backup list' => ['before', ['backups' => 1], '| Newest database backup | FAILED |'],
            'a running morning consumer' => ['before', ['checkpoints' => $running], '| Morning checkpoints | FAILED | NOT FINAL'],
            'only checkpoints of yesterday' => ['before', ['checkpoints' => str_replace('12-23', '12-22', self::checkpoints())], 'eex_futures missing'],
            'unreadable checkpoints' => ['before', ['checkpoints' => 255], '| Morning checkpoints | FAILED | could not be read |'],
            'a stale or foreign poller' => ['after', $after + ['pollers' => 1], '| Worker pollers | FAILED |'],
            'poller output that proves nothing' => ['after', $after + ['pollers' => ''], '| Worker pollers | FAILED |'],
            'an unreadable container log' => ['after --role web', $after + ['container-log' => 255], '| Error lines, web container | FAILED |'],
            'a cut-off application log' => ['after', $after + ['laravel-log' => ''], '| Error lines, laravel.log | FAILED |'],
        ];
    }

    public function test_the_weekly_files_only_backup_does_not_count_as_a_database_backup(): void
    {
        // Sunday 02:30 is the files-only backup. The last database backup is of Saturday 03:01.
        $this->answer('backups', $this->backup('2026-12-20 02:31')."\n".$this->backup('2026-12-19 03:01'));
        [$exit, $output] = $this->check('before --role web '.self::$newTag, '2026-12-20 10:00');
        $this->assertSame(1, $exit);
        $this->assertStringContainsString('| Newest database backup | FAILED | 30 h 59 min old', $output);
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
            'the last minute of the evening' => ['2026-12-23 00:22', true],
            'one minute too late' => ['2026-12-23 00:23', false],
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

    public function test_the_budget_matches_the_kamal_configuration(): void
    {
        $deploy = file_get_contents(dirname(__DIR__, 3).'/config/deploy.yml');
        $script = file_get_contents(dirname(__DIR__, 3).'/scripts/release-check.sh');

        preg_match('/^  worker:.*?stop_timeout: (\d+)/ms', $deploy, $drain);
        preg_match('/^deploy_timeout: (\d+)/m', $deploy, $start);
        $this->assertStringContainsString(
            sprintf('WORKER_BUDGET_MINUTES=$((2 * %d + 2 * %d + 30 + 15))', $drain[1] / 60, $start[1] / 60),
            $script,
        );
    }

    public function test_the_check_after_a_release_counts_error_lines_and_never_prints_them(): void
    {
        $this->answer('digest', self::OTHER);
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
        return $this->run_script('deploy-image.sh '.str_replace('NEW', self::$newTag, $arguments), $now, $input, $environment);
    }

    /** @return array{int, string} */
    private function check(string $arguments, string $now = self::NOON, array $environment = []): array
    {
        return $this->run_script('release-check.sh '.$arguments, $now, '', $environment);
    }

    /** @return array{int, string} */
    private function run_script(string $command, string $now, string $input, array $environment): array
    {
        $process = proc_open(
            '/bin/bash '.escapeshellarg(dirname(__DIR__, 3).'/scripts').'/'.$command.' 2>&1',
            [['pipe', 'r'], ['pipe', 'w']],
            $pipes,
            self::$repo,
            $environment + [
                'PATH' => self::$root.'/bin:'.getenv('PATH'),
                'HOME' => self::$root,
                'FAKE' => $this->fake,
                'FAKE_NOW' => (string) self::epoch($now),
            ],
        );
        fwrite($pipes[0], $input);
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);

        return [proc_close($process), $output];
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

    private static function backup(string $helsinki): string
    {
        return 'backup '.self::epoch($helsinki).' 52428800';
    }

    private static function checkpoints(): string
    {
        return "2026-12-22\tmorning_retail\twaiting\n2026-12-23\teex_futures\tready\n2026-12-23\tcontract_import\tready\n"
            ."2026-12-23\tmorning_retail\tready\n2026-12-23\tmorning_forecast\tfailed";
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
        // `NAME.next` replaces NAME after its first answer.
        $answer = <<<'BASH'
        answer() {
          local text; text="$(cat "$FAKE/$1")"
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
          *laravel.log*) answer laravel-log ;;
          'for id in '*role=web*) answer web ;;
          'for id in '*role=worker*) answer worker ;;
          *) echo "unexpected command" >&2; exit 99 ;;
        esac
        BASH;

        return [
            'ssh' => $ssh,
            'release-ssh' => $ssh,
            'docker' => $answer.<<<'BASH'
            [[ "$1 $2 $3" == "buildx imagetools inspect" ]] || exit 99
            answer digest
            BASH,
            'kamal' => <<<'BASH'
            echo "$*" >> "$FAKE/calls.kamal"
            case "$*" in *'--roles worker') ;; *) cp "$FAKE/web.deployed" "$FAKE/web" ;; esac
            case "$*" in *'--roles web') ;; *) cp "$FAKE/worker.deployed" "$FAKE/worker" ;; esac
            BASH,
            'curl' => $answer.'answer curl',
            // BSD and GNU date take a fixed time differently, so PHP formats it.
            'date' => <<<'BASH'
            exec php -r '$d = (new DateTime("@".getenv("FAKE_NOW")))->setTimezone(new DateTimeZone(getenv("TZ") ?: "UTC")); echo strtr(substr($argv[1], 1), ["%s" => $d->format("U"), "%H" => $d->format("H"), "%M" => $d->format("i"), "%z" => $d->format("O")]), "\n";' -- "$1"
            BASH,
        ];
    }
}
