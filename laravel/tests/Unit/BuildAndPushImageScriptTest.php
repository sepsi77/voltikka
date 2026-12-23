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
        $this->fake('gh', $log."printf '%s\\n' latest deploy-000007-aaaaaaaaaaaa deploy-000002-bbbbbbbbbbbb");
        $this->fake('ssh', $log.'cat > "$FAKE_ROOT/ssh.stdin"; exit "${FAKE_SSH_EXIT:-0}"');
        $this->fake('docker', $log.'cat > "$FAKE_ROOT/docker.stdin"');
        // The script's REST fallback must never find a real token.
        $this->fake('docker-credential-osxkeychain', 'exit 1');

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

    public function test_a_push_sends_only_the_commit_and_the_next_tag_to_the_publisher(): void
    {
        [$exit, $output] = $this->build();

        $this->assertSame(0, $exit, $output);
        $this->assertPublisherRequest('deploy-000008-'.substr($this->commit, 0, 12));
        $this->assertFileDoesNotExist($this->root.'/docker.args');
    }

    public function test_a_refusal_by_the_publisher_fails_without_a_local_push(): void
    {
        $tag = 'deploy-000009-'.substr($this->commit, 0, 12);

        [$exit, $output] = $this->build($tag, ['FAKE_SSH_EXIT' => '23']);

        $this->assertSame(23, $exit, $output);
        $this->assertPublisherRequest($tag);
        $this->assertFileDoesNotExist($this->root.'/docker.args');
    }

    public function test_a_tag_of_another_commit_never_reaches_the_publisher(): void
    {
        [$exit, $output] = $this->build('deploy-000009-aaaaaaaaaaaa');

        $this->assertSame(1, $exit, $output);
        $this->assertFileDoesNotExist($this->root.'/ssh.args');
        $this->assertFileDoesNotExist($this->root.'/docker.args');
    }

    public function test_no_push_only_loads_the_committed_tree_into_the_local_docker(): void
    {
        [$exit, $output] = $this->build('--no-push');

        $this->assertSame(0, $exit, $output);
        $this->assertFileDoesNotExist($this->root.'/ssh.args');
        $this->assertFileDoesNotExist($this->root.'/gh.args');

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
