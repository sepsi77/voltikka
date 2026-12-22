<?php

namespace Tests\Unit;

use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MysqlReleasePathsScriptTest extends TestCase
{
    public function test_a_cached_config_cannot_redirect_the_migration_to_another_database(): void
    {
        $directory = sys_get_temp_dir().'/voltikka-release-tests-script-'.bin2hex(random_bytes(6));
        mkdir($directory, 0700);
        $this->beforeApplicationDestroyed(fn () => (new Filesystem)->deleteDirectory($directory));

        // A server that starts at once; nothing listens on its port, so the migration must fail.
        file_put_contents($directory.'/docker', "#!/bin/sh\n[ \"\$1\" = port ] && echo 127.0.0.1:1\nexit 0\n");
        chmod($directory.'/docker', 0755);

        $sentinel = $directory.'/sentinel.sqlite';
        touch($sentinel);
        $config = config()->all();
        $config['database']['default'] = 'sqlite';
        $config['database']['connections']['sqlite'] = ['url' => null, 'database' => $sentinel] + $config['database']['connections']['sqlite'];
        // A developer's .env can hold real secrets, and this file goes to the temporary directory.
        array_walk_recursive($config, function (mixed &$value, int|string $key): void {
            if (is_string($value) && preg_match('/key|secret|password|token|dsn|username|credential/i', (string) $key)) {
                $value = '';
            }
        });
        $config['app']['key'] = 'base64:'.base64_encode(str_repeat('x', 32));
        file_put_contents($directory.'/cached-config.php', '<?php return '.var_export($config, true).';');

        $process = new Process([base_path('../scripts/test-mysql-release-paths.sh')], env: [
            'PATH' => $directory.':'.getenv('PATH'),
            'APP_CONFIG_CACHE' => $directory.'/cached-config.php',
        ], timeout: 60);
        $exit = $process->run();

        $this->assertStringContainsString('Migrating', $process->getOutput(), $process->getErrorOutput());
        $this->assertNotSame(0, $exit);
        clearstatcache();
        $this->assertSame(0, filesize($sentinel), 'The migration reached the database of the cached config.');
    }
}
