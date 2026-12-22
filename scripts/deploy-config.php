<?php

/**
 * Reads config/deploy.yml for the local release checks, so that they use production's own images,
 * flags and settings. It never reads .kamal/secrets or a secret value.
 *
 *   php scripts/deploy-config.php FILE get accessories.db.image
 *   php scripts/deploy-config.php FILE env web          NAME=VALUE lines (`clear` only)
 *   php scripts/deploy-config.php FILE secrets worker   names of the secrets, one per line
 *   php scripts/deploy-config.php FILE options worker   docker run options, one per line
 *
 * Needs laravel/vendor with the development packages (symfony/yaml).
 */

use Symfony\Component\Yaml\Yaml;

require __DIR__.'/../laravel/vendor/autoload.php';

[, $file, $command, $argument] = $argv + [1 => '', '', ''];
$config = Yaml::parseFile($file);

$get = function (string $path) use ($config): mixed {
    $value = $config;
    foreach (explode('.', $path) as $key) {
        $value = $value[$key] ?? null;
    }

    return $value;
};

$lines = match ($command) {
    'get' => is_scalar($get($argument)) ? [$get($argument)] : [],
    'env' => array_map(
        fn (string $name, mixed $value): string => "$name=$value",
        array_keys($env = [...$get('env.clear'), ...$get("servers.$argument.env.clear") ?? []]),
        $env,
    ),
    'secrets' => [...$get('env.secret'), ...$get("servers.$argument.env.secret") ?? []],
    // The volume and the memory limit belong to the server, not to a local run.
    'options' => array_map(
        fn (string $name, mixed $value): string => "--$name=$value",
        array_keys($options = array_diff_key($get("servers.$argument.options"), ['volume' => 1, 'memory' => 1])),
        $options,
    ),
    default => [],
};

if ($lines === []) {
    fwrite(STDERR, "Cannot read $command $argument from $file.".PHP_EOL);
    exit(1);
}
echo implode(PHP_EOL, $lines), PHP_EOL;
