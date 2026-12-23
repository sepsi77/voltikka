<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Runs the real scripts/build-and-push-image.sh in a small real git repository.
 * gh, ssh and docker on PATH are fakes that log their arguments and stdin, so nothing leaves the machine.
 */
class BuildAndPushImageScriptTest extends TestCase
{
    private string $root;

    private string $commit;

    protected function setUp(): void
    {
        // Git-ignored, inside the checkout.
        $this->root = dirname(__DIR__, 2).'/storage/framework/testing/build-and-push-'.bin2hex(random_bytes(6));
        mkdir($this->root.'/bin', 0755, true);
        mkdir($this->root.'/repo');

        $log = 'printf \'%s\n\' "$@" >> "$FAKE_ROOT/${0##*/}.args"'."\n";
        // The script must read no tags and no credentials: these fakes only prove that nothing calls them.
        $this->fake('gh', $log);
        $this->fake('docker-credential-osxkeychain', $log);
        $this->fake('ssh', $log.'cat > "$FAKE_ROOT/ssh.stdin"; exit "${FAKE_SSH_EXIT:-0}"');
        $this->fake('docker', $log.'cat > "$FAKE_ROOT/docker.stdin"');

        file_put_contents($this->root.'/repo/committed.txt', 'committed');
        [$exit, $output] = $this->runInRepo('git init -q -b main && git add . && git commit -qm first && git rev-parse HEAD');
        $this->assertSame(0, $exit, $output);
        $this->commit = trim($output);
        file_put_contents($this->root.'/repo/untracked.txt', 'untracked');
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->root));
    }

    public function test_a_push_without_a_tag_asks_the_publisher_for_the_next_one(): void
    {
        [$exit, $output] = $this->build();

        $this->assertSame(0, $exit, $output);
        $this->assertPublisherRequest('next');
    }

    public function test_an_explicit_tag_reaches_the_publisher_unchanged(): void
    {
        $tag = 'deploy-000009-'.substr($this->commit, 0, 12);

        [$exit, $output] = $this->build($tag);

        $this->assertSame(0, $exit, $output);
        $this->assertPublisherRequest($tag);
    }

    public function test_a_refusal_by_the_publisher_fails_without_a_fallback(): void
    {
        $tag = 'deploy-000009-'.substr($this->commit, 0, 12);

        foreach (['' => 'next', $tag => $tag] as $argument => $requested) {
            [$exit, $output] = $this->build($argument, ['FAKE_SSH_EXIT' => '23']);

            $this->assertSame(23, $exit, $output);
            $this->assertPublisherRequest($requested);
            unlink($this->root.'/ssh.args');
        }
    }

    public function test_an_unsupported_tag_never_reaches_the_publisher(): void
    {
        $sha12 = substr($this->commit, 0, 12);

        foreach (['deploy-000009-aaaaaaaaaaaa', "deploy-9-{$sha12}", 'next', 'latest'] as $tag) {
            [$exit, $output] = $this->build($tag);

            $this->assertSame(1, $exit, $output);
            $this->assertNothingRan();
        }
    }

    public function test_another_repository_or_package_never_reaches_the_publisher(): void
    {
        foreach ([['IMAGE_REPO' => 'ghcr.io/other/voltikka'], ['PACKAGE_NAME' => 'other']] as $environment) {
            [$exit, $output] = $this->build('', $environment);

            $this->assertSame(2, $exit, $output);
            $this->assertNothingRan();
        }
    }

    public function test_tracked_changes_refuse_before_any_build(): void
    {
        file_put_contents($this->root.'/repo/committed.txt', 'changed');

        foreach (['', '--no-push'] as $argument) {
            [$exit, $output] = $this->build($argument);

            $this->assertSame(1, $exit, $output);
            $this->assertStringContainsString(' M committed.txt', $output);
            $this->assertStringNotContainsString('untracked.txt', $output);
            $this->assertNothingRan();
        }
    }

    public function test_a_failed_git_status_refuses_before_any_build(): void
    {
        // git rev-parse HEAD still works with a corrupt index; git status does not.
        file_put_contents($this->root.'/repo/.git/index', 'corrupt');

        foreach (['', '--no-push'] as $argument) {
            [$exit, $output] = $this->build($argument);

            $this->assertSame(1, $exit, $output);
            $this->assertStringContainsString('git status failed', $output);
            $this->assertNothingRan();
        }
    }

    public function test_no_push_only_loads_the_committed_tree_into_the_local_docker(): void
    {
        [$exit, $output] = $this->build('--no-push');

        $this->assertSame(0, $exit, $output);
        $this->assertFileDoesNotExist($this->root.'/ssh.args');
        $this->assertNoCredentialsRead();

        $arguments = file($this->root.'/docker.args', FILE_IGNORE_NEW_LINES);
        $this->assertSame(['buildx', 'build'], array_slice($arguments, 0, 2));
        $this->assertSame(['--tag', 'voltikka:local-'.substr($this->commit, 0, 12), '--load', '-'], array_slice($arguments, -4));
        $this->assertStringNotContainsString('push', implode("\n", $arguments));
        $this->assertStringNotContainsString('ghcr.io', implode("\n", $arguments));

        [$exit, $files] = $this->runInRepo('tar -tf ../docker.stdin');
        $this->assertSame([0, 'committed.txt'], [$exit, trim($files)]);
    }

    private function assertPublisherRequest(string $tag): void
    {
        $this->assertSame([
            '-T', '-o', 'BatchMode=yes', '-o', 'StrictHostKeyChecking=yes',
            'deploy@taskbuddy-de', 'sudo -n /usr/local/sbin/voltikka-publish',
        ], file($this->root.'/ssh.args', FILE_IGNORE_NEW_LINES));
        $this->assertStringEqualsFile($this->root.'/ssh.stdin', "publish {$this->commit} {$tag}\n");
        $this->assertFileDoesNotExist($this->root.'/docker.args');
        $this->assertNoCredentialsRead();
    }

    private function assertNothingRan(): void
    {
        $this->assertFileDoesNotExist($this->root.'/ssh.args');
        $this->assertFileDoesNotExist($this->root.'/docker.args');
        $this->assertNoCredentialsRead();
    }

    private function assertNoCredentialsRead(): void
    {
        $this->assertFileDoesNotExist($this->root.'/gh.args');
        $this->assertFileDoesNotExist($this->root.'/docker-credential-osxkeychain.args');
    }

    private function fake(string $name, string $body): void
    {
        file_put_contents($this->root.'/bin/'.$name, "#!/bin/bash\n".$body."\n");
        chmod($this->root.'/bin/'.$name, 0755);
    }

    /** @return array{int, string} */
    private function build(string $argument = '', array $environment = []): array
    {
        $script = dirname(__DIR__, 3).'/scripts/build-and-push-image.sh';

        return $this->runInRepo('/bin/bash '.escapeshellarg($script).' '.$argument, $environment);
    }

    /** @return array{int, string} The exit code, and stdout with stderr. */
    private function runInRepo(string $command, array $environment = []): array
    {
        // The whole environment: no token, git setting or image name of the developer gets in.
        $process = proc_open(['/bin/bash', '-c', $command], [['file', '/dev/null', 'r'], ['pipe', 'w'], ['redirect', 1]], $pipes, $this->root.'/repo', $environment + [
            'PATH' => $this->root.'/bin:'.getenv('PATH'),
            'HOME' => $this->root,
            'TMPDIR' => $this->root,
            'FAKE_ROOT' => $this->root,
            'GIT_CONFIG_GLOBAL' => '/dev/null',
            'GIT_CONFIG_SYSTEM' => '/dev/null',
            'GIT_AUTHOR_NAME' => 'Test',
            'GIT_AUTHOR_EMAIL' => 'test@example.com',
            'GIT_COMMITTER_NAME' => 'Test',
            'GIT_COMMITTER_EMAIL' => 'test@example.com',
        ]);
        $output = stream_get_contents($pipes[1]);

        return [proc_close($process), $output];
    }
}
