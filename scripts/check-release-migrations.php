<?php

/**
 * The work of scripts/check-release-migrations.sh, on a MySQL server that is already running.
 *
 *   MYSQL_ROOT_PASSWORD=... php scripts/check-release-migrations.php LIVE_DIR RELEASE_DIR ENV_FILE PORT
 *
 * LIVE_DIR and RELEASE_DIR are exported laravel/ directories. The databases `voltikka` and
 * `voltikka_replay` on 127.0.0.1:PORT are dropped and made again.
 *
 * 1. Both databases get the live migrations, with the live code.
 * 2. The release code runs `artisan migrate` on `voltikka` while the general log is on. The log has
 *    what the migrations really ran, also from called classes.
 * 3. Each logged statement runs again on `voltikka_replay`, where the schema before and after it
 *    shows its real effect. DDL on an existing table runs there with ALGORITHM=INSTANT, else with
 *    ALGORITHM=INPLACE, LOCK=NONE, so MySQL itself says that it does not block the old version.
 * 4. Only effects on the allow-list are safe. Everything unknown fails.
 */
const DATABASE = 'voltikka';
const REPLAY = 'voltikka_replay';
const USER = 'release_check';
const DATA = 'data write: data changes go through a reversible data operation, not a migration';

/** The check itself cannot run: exit 2, without a verdict. */
function stop(string $message): never
{
    fwrite(STDERR, $message.PHP_EOL);
    exit(2);
}

/** @return array<string, string> migration name => contents */
function migrationFiles(string $directory): array
{
    $files = [];
    foreach (glob($directory.'/database/migrations/*.php') as $path) {
        $files[basename($path, '.php')] = file_get_contents($path);
    }

    return $files;
}

/**
 * The exported source has no vendor directory. Links to this checkout's packages are enough, but
 * composer/ and autoload.php must be copies: Composer finds App\ relative to their real path.
 */
function addVendor(string $directory): void
{
    $vendor = realpath(__DIR__.'/../laravel/vendor') ?: stop('Run composer install in laravel/ first.');
    mkdir($directory.'/vendor');
    foreach (array_diff(scandir($vendor), ['.', '..', 'composer', 'autoload.php']) as $name) {
        symlink($vendor.'/'.$name, $directory.'/vendor/'.$name);
    }
    copy($vendor.'/autoload.php', $directory.'/vendor/autoload.php');
    exec('cp -R '.escapeshellarg($vendor.'/composer').' '.escapeshellarg($directory.'/vendor/composer'), result_code: $code);
    $code === 0 || stop('The Composer files could not be copied.');
}

/** @return array{resource, string} a started `artisan migrate` and its output file */
function migrate(string $directory, array $env): array
{
    $output = tempnam(sys_get_temp_dir(), 'migrate');
    $process = proc_open(
        [PHP_BINARY, 'artisan', 'migrate', '--force', '--no-ansi'],
        [['file', '/dev/null', 'r'], ['file', $output, 'w'], ['file', $output, 'a']],
        $pipes, $directory, $env,
    );

    return [$process ?: stop('PHP could not start.'), $output];
}

/** @return array{int, string} exit code and output */
function finish(array $run): array
{
    $code = proc_close($run[0]);
    $output = trim(file_get_contents($run[1]));
    unlink($run[1]);

    return [$code, $output];
}

/** Text with every quoted string and identifier made opaque, so that keywords in it do not count. */
function masked(string $sql): string
{
    return preg_replace(
        ["/'(?:[^'\\\\]|''|\\\\.)*'/s", '/"(?:[^"\\\\]|""|\\\\.)*"/s', '/`(?:[^`]|``)*`/'],
        ["''", "''", '`x`'],
        $sql,
    );
}

/** @return list<string> the parts between top-level commas of masked text */
function clauses(string $masked): array
{
    $parts = [''];
    $depth = 0;
    foreach (str_split($masked) as $character) {
        $depth += ['(' => 1, ')' => -1][$character] ?? 0;
        if ($character === ',' && $depth === 0) {
            $parts[] = '';
        } else {
            $parts[array_key_last($parts)] .= $character;
        }
    }

    return array_map(trim(...), $parts);
}

/**
 * The schema as [table => [part => definition]]. Column positions, key marks and statistics are left
 * out: they change with a harmless addition.
 */
function schema(PDO $root, string $database): array
{
    $queries = [
        'table' => 'SELECT TABLE_NAME t, "" n, TABLE_TYPE, ENGINE, ROW_FORMAT, TABLE_COLLATION, CREATE_OPTIONS, TABLE_COMMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?',
        'column' => 'SELECT TABLE_NAME t, COLUMN_NAME n, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, GENERATION_EXPRESSION, COLLATION_NAME, COLUMN_COMMENT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ?',
        'index' => 'SELECT TABLE_NAME t, INDEX_NAME n, NON_UNIQUE, INDEX_TYPE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART, COLLATION, EXPRESSION, IS_VISIBLE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? ORDER BY SEQ_IN_INDEX',
        'constraint' => 'SELECT c.TABLE_NAME t, c.CONSTRAINT_NAME n, c.CONSTRAINT_TYPE, c.ENFORCED, k.CHECK_CLAUSE, r.REFERENCED_TABLE_NAME, r.DELETE_RULE, r.UPDATE_RULE
            FROM information_schema.TABLE_CONSTRAINTS c
            LEFT JOIN information_schema.CHECK_CONSTRAINTS k ON c.CONSTRAINT_TYPE = "CHECK" AND k.CONSTRAINT_SCHEMA = c.CONSTRAINT_SCHEMA AND k.CONSTRAINT_NAME = c.CONSTRAINT_NAME
            LEFT JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = c.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = c.CONSTRAINT_NAME AND r.TABLE_NAME = c.TABLE_NAME
            WHERE c.TABLE_SCHEMA = ? AND c.CONSTRAINT_TYPE IN ("CHECK", "FOREIGN KEY")',
        'trigger' => 'SELECT EVENT_OBJECT_TABLE t, TRIGGER_NAME n, ACTION_TIMING, EVENT_MANIPULATION, ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?',
    ];
    $schema = [];
    foreach ($queries as $kind => $query) {
        $statement = $root->prepare($query);
        $statement->execute([$database]);
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            [$table, $name] = [array_shift($row), array_shift($row)];
            // An index has one row per column.
            $schema[$table][trim("$kind $name")][] = $row;
        }
    }
    foreach ($schema as &$parts) {
        ksort($parts);
    }
    ksort($schema);

    return $schema;
}

/**
 * What a statement did to the schema.
 *
 * @return array{list<string>, list<string>} allowed additions, and reasons against it
 */
function effects(array $before, array $after, array $live): array
{
    $allowed = $refused = [];
    foreach (array_diff_key($before, $after) as $table => $_) {
        $refused[] = "removes the table `$table`";
    }
    foreach ($after as $table => $parts) {
        $new = ! isset($live[$table]);
        if (! isset($before[$table])) {
            $allowed[] = "new table `$table`";
        }
        foreach (array_diff_key($before[$table] ?? [], $parts) as $part => $_) {
            $new || $refused[] = "removes $part of the existing table `$table`";
        }
        foreach ($parts as $part => $rows) {
            $row = $rows[0];
            $had = $before[$table][$part] ?? null;
            if ($had === $rows) {
                continue;
            }
            // The old version deletes rows that it knows; a new child table must not stop it.
            if (($row['CONSTRAINT_TYPE'] ?? '') === 'FOREIGN KEY' && isset($live[$row['REFERENCED_TABLE_NAME']])
                && ! in_array($row['DELETE_RULE'], ['CASCADE', 'SET NULL'], true)) {
                $refused[] = "$part of `$table` would refuse deletes that the old version makes in `{$row['REFERENCED_TABLE_NAME']}`";

                continue;
            }
            if ($new) {
                isset($before[$table]) && $allowed[] = "$part of the new table `$table`";

                continue;
            }
            if ($had !== null) {
                $refused[] = "changes $part of the existing table `$table`";

                continue;
            }
            [$kind] = explode(' ', $part);
            $reason = match (true) {
                $kind === 'constraint' => strtolower($row['CONSTRAINT_TYPE']).' constraint: existing rows or writes of the old version can break it',
                $kind === 'index' && (int) $row['NON_UNIQUE'] === 0 => 'unique index: existing rows or writes of the old version can break it',
                $kind === 'index' && $row['INDEX_TYPE'] !== 'BTREE' => "{$row['INDEX_TYPE']} index is not on the allow-list",
                $kind === 'column' && $row['EXTRA'].$row['GENERATION_EXPRESSION'] !== '' => 'the column is generated or its default is not a constant',
                $kind === 'column' && $row['IS_NULLABLE'] === 'NO' && $row['COLUMN_DEFAULT'] === null => 'NOT NULL without a default: writes of the old version would fail',
                in_array($kind, ['column', 'index'], true) => null,
                default => 'not on the allow-list',
            };
            if ($reason === null) {
                $allowed[] = match (true) {
                    $kind === 'index' => "new non-unique $part on the existing table `$table`",
                    $row['IS_NULLABLE'] === 'YES' => "new nullable $part on the existing table `$table`",
                    default => "new $part with a constant default on the existing table `$table`",
                };
            } else {
                $refused[] = "$part on the existing table `$table`: $reason";
            }
        }
    }

    return [$allowed, $refused];
}

/** Runs one logged statement on the replay database and judges it. */
final class Replay
{
    public function __construct(private PDO $root, private PDO $replay, private array $live) {}

    /** @return array{bool, string, string} safe, class, reason */
    public function judge(string $sql): array
    {
        $masked = trim(masked($sql), " \t\r\n;");
        $is = fn (string $pattern): bool => preg_match($pattern, $masked) === 1;
        // Comments can hold executable code or hints; Laravel writes none.
        if (str_contains($masked, ';') || $is('~/\*|--\s|#~')) {
            $this->run($sql);

            return [false, 'unknown', 'more than one statement, or a comment, in one call'];
        }
        if ($is('/^(set|use)\b/i')) {
            $safe = $is('/^use `x`$/i')
                || $is("/^set names '' collate ''(, session sql_mode='')?$/i")
                || $is('/^set session (lock_wait_timeout|innodb_lock_wait_timeout) ?= ?\d+$/i');
            $is('/^use\b/i') || $this->run($sql);

            return $safe ? [true, 'session', 'connection setting or lock wait limit'] : [false, 'unknown', 'setting that is not on the allow-list'];
        }
        if ($is('/^(start transaction|commit|rollback)$/i')) {
            return [true, 'session', 'transaction'];
        }
        if ($is('/^select\b/i')) {
            return $this->read($sql, $masked);
        }
        if ($is('/^insert into `x` \(`x`, `x`\) values \(\'\', \d+\)$/i')
            && preg_match("/^insert into `migrations` \(`migration`, `batch`\)/i", $sql)) {
            $this->run($sql);

            return [true, 'ledger', 'the migration ledger\'s own write'];
        }
        if ($is('/^(insert|update|delete|replace|load|truncate)\b/i')) {
            $this->run($sql);

            return [false, 'data', DATA];
        }
        $name = '(?:`((?:[^`]|``)+)`|(\w+))';
        if ($is('/^create table\b(?!.*\b(select|table)\b)/is') && preg_match("/^create table (?:if not exists )?$name\s*[(\s]/i", $sql, $match)) {
            return $this->ddl($sql, null);
        }
        if (preg_match("/^alter table $name\s/i", $sql, $match) || preg_match("/^create (?:unique |fulltext |spatial )?index $name on $name\s*\(/i", $sql, $match)) {
            $match = array_values(array_filter($match, fn (string $part): bool => $part !== ''));
            $table = end($match);
            if (! isset($this->live[$table])) {
                return $is('/\brename\b/i') ? $this->refused($sql, 'rename') : $this->ddl($sql, null);
            }
            if ($is('/^alter/i')) {
                foreach (clauses(preg_replace('/^alter table (`x`|\w+)\s+/i', '', $masked)) as $clause) {
                    $reason = match (true) {
                        preg_match('/^(add|algorithm|lock)\b/i', $clause) === 1 => null,
                        preg_match('/^drop\b/i', $clause) === 1 => 'drop on an existing table',
                        preg_match('/^rename\b/i', $clause) === 1 => 'rename on an existing table',
                        preg_match('/^(modify|change|alter)\b/i', $clause) === 1 => 'changes the type, nullability or default of an existing column',
                        default => 'ALTER clause that is not on the allow-list',
                    };
                    if ($reason !== null) {
                        return $this->refused($sql, $reason);
                    }
                }
            }

            return $this->ddl($sql, $is('/^alter/i') ? ', ' : ' ');
        }

        return $this->refused($sql, match (true) {
            $is('/^drop\b/i') => 'drop',
            $is('/^rename\b/i') => 'rename',
            default => 'statement that is not on the allow-list',
        });
    }

    /** A read is safe only when the empty copy gives the same answer as production. */
    private function read(string $sql, string $masked): array
    {
        if (preg_match('/^select (@@session\.\w+|version\(\)|database\(\)|schema\(\))( as `?\w+`?)?$/i', $masked)) {
            return [true, 'read', 'server setting'];
        }
        preg_match_all('/\b(?:from|join)\s+(\(|[`\w.]+)\s*(?:as\s+[`\w]+\s*)?(,?)/i', preg_replace("/'(?:[^'\\\\]|''|\\\\.)*'/s", "''", $sql), $sources, PREG_SET_ORDER);
        $schemaOnly = $sources !== [] && ! preg_match('/\binto\b|\bfor (update|share)\b|table_rows|sleep|_lock/i', $masked);
        foreach ($sources as $source) {
            $schemaOnly = $schemaOnly && $source[2] === ''
                && preg_match('/^(\(|`?information_schema`?\.`?\w+`?|`?migrations`?)$/i', $source[1]) === 1;
        }

        return $schemaOnly
            ? [true, 'read', 'reads only the schema or the ledger']
            : [false, 'data read', 'the migration reads rows: this copy is empty, so what it does with production data is unknown'];
    }

    /** $separator null: the statement touches only a table that the live version does not have. */
    private function ddl(string $sql, ?string $separator): array
    {
        $before = schema($this->root, REPLAY);
        $online = $separator === null ? null : $this->online(rtrim($sql, " \t\r\n;"), $separator);
        $error = $separator === null || $online === null ? $this->run($sql) : null;
        [$allowed, $refused] = effects($before, schema($this->root, REPLAY), $this->live);
        if ($error !== null) {
            $refused[] = "MySQL refused it: $error";
        } elseif ($separator !== null && $online === null) {
            $refused[] = 'MySQL accepts neither ALGORITHM=INSTANT nor ALGORITHM=INPLACE, LOCK=NONE: the old version would wait for it';
        }
        if ($allowed === [] && $refused === []) {
            $refused[] = 'no change that is on the allow-list';
        }

        return $refused === []
            ? [true, 'addition', implode('; ', $allowed).($online === null ? '' : ". MySQL accepts it with $online")]
            : [false, 'schema change', implode('; ', $refused)];
    }

    /** Runs the statement in the least blocking way that MySQL accepts, and says which. */
    private function online(string $sql, string $separator): ?string
    {
        $masked = masked($sql);
        if (preg_match('/\b(algorithm|lock)\s*=?\s*(instant|inplace|copy|none|shared|exclusive|default)\b/i', $masked)) {
            // MySQL uses the last of two options, so an own option of the migration must prove it alone.
            $own = preg_match('/\balgorithm\s*=?\s*instant\b/i', $masked) ? 'ALGORITHM=INSTANT'
                : (preg_match('/\balgorithm\s*=?\s*inplace\b/i', $masked) && preg_match('/\block\s*=?\s*none\b/i', $masked) ? 'ALGORITHM=INPLACE, LOCK=NONE' : null);

            return $own !== null && $this->run($sql) === null ? "$own (its own option)" : null;
        }
        foreach (['ALGORITHM=INSTANT', 'ALGORITHM=INPLACE'.($separator === ' ' ? ' ' : ', ').'LOCK=NONE'] as $option) {
            if ($this->run($sql.$separator.$option) === null) {
                return $option;
            }
        }

        return null;
    }

    private function refused(string $sql, string $reason): array
    {
        $this->run($sql);

        return [false, 'schema change', $reason];
    }

    /** The error message, or null. */
    private function run(string $sql): ?string
    {
        try {
            $this->replay->exec($sql);

            return null;
        } catch (PDOException $error) {
            return $error->getMessage();
        }
    }
}

[, $liveDirectory, $releaseDirectory, $envFile, $port] = $argv + array_fill(0, 5, '');
$live = migrationFiles($liveDirectory);
$release = migrationFiles($releaseDirectory);
$live !== [] && $release !== [] || stop('The migration files could not be read.');
$pending = array_keys(array_diff_key($release, $live));
$problems = [];
foreach ($live as $name => $contents) {
    if (! isset($release[$name])) {
        $problems[] = "`$name` is in the live version but not in the release. Its schema stays in production, and nothing in the release says so.";
    } elseif ($release[$name] !== $contents) {
        $problems[] = "`$name` was edited after the live version. Production has already run the old text and never runs the new one.";
    }
}

$password = getenv('MYSQL_ROOT_PASSWORD') ?: stop('MYSQL_ROOT_PASSWORD is missing.');
$connect = fn (string $database = ''): PDO => new PDO("mysql:host=127.0.0.1;port=$port;dbname=$database;charset=utf8mb4", 'root', $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => true,
]);
$root = $connect();
foreach ([DATABASE, REPLAY] as $database) {
    $root->exec("DROP DATABASE IF EXISTS `$database`");
    $root->exec("CREATE DATABASE `$database`");
}
// The rights of production's user, on both copies. Its own name separates its log from this script's.
$root->exec("DROP USER IF EXISTS '".USER."'@'%'");
$root->exec("CREATE USER '".USER."'@'%' IDENTIFIED BY ".$root->quote($password));
foreach ([DATABASE, REPLAY] as $database) {
    $root->exec('GRANT ALL ON `'.str_replace('_', '\_', $database)."`.* TO '".USER."'@'%'");
}

// Production's settings (config/deploy.yml, web role), with the connections replaced. Redis, HTTP
// and Sentry have no server here: a migration that uses them fails, because the log cannot show it.
$env = [];
foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    [$name, $value] = explode('=', $line, 2);
    $env[$name] = $value;
}
$env = [
    ...$env,
    'PATH' => getenv('PATH'), 'HOME' => sys_get_temp_dir(),
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'LOG_CHANNEL' => 'stderr', 'SENTRY_LARAVEL_DSN' => '',
    'DB_HOST' => '127.0.0.1', 'DB_PORT' => $port, 'DB_USERNAME' => USER, 'DB_PASSWORD' => $password,
    'REDIS_HOST' => '127.0.0.1', 'REDIS_PORT' => '1',
    'http_proxy' => 'http://127.0.0.1:1', 'https_proxy' => 'http://127.0.0.1:1',
];

addVendor($liveDirectory);
addVendor($releaseDirectory);
$runs = array_map(fn (string $database): array => migrate($liveDirectory, ['DB_DATABASE' => $database] + $env), [DATABASE, REPLAY]);
foreach ($runs as $run) {
    [$code, $output] = finish($run);
    $code === 0 || stop("The live migrations failed on the copy:\n$output");
}
$ledger = fn (): array => $root->query('SELECT migration FROM `'.DATABASE.'`.migrations ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
$liveLedger = $ledger();
$liveSchema = schema($root, DATABASE);
$liveSchema === schema($root, REPLAY) || stop('The two copies of the live schema differ.');

$root->exec("SET GLOBAL log_output = 'TABLE'");
$root->exec('SET GLOBAL general_log = OFF');
$root->exec('TRUNCATE mysql.general_log');
$root->exec('SET GLOBAL general_log = ON');
[$migrateCode, $migrateOutput] = finish(migrate($releaseDirectory, ['DB_DATABASE' => DATABASE] + $env));
$root->exec('SET GLOBAL general_log = OFF');
$log = $root->query("SELECT command_type, CONVERT(argument USING utf8mb4) FROM mysql.general_log WHERE user_host LIKE '".USER."[%'")->fetchAll(PDO::FETCH_NUM);

// Laravel writes the ledger row after each migration, so that row ends the migration's statements.
$todo = $pending;
$sections = [];
$statements = [];
$replay = new Replay($root, $connect(REPLAY), $liveSchema);
foreach ($log as [$type, $sql]) {
    if (in_array($type, ['Connect', 'Quit', 'Prepare', 'Close stmt'], true)) {
        continue;
    }
    $statements[] = in_array($type, ['Query', 'Execute'], true)
        ? [$sql, ...$replay->judge($sql)]
        : [$sql, false, 'unknown', "server command $type"];
    if (end($statements)[2] === 'ledger') {
        preg_match("/values \('([^']+)'/i", $sql, $match);
        $name = array_shift($todo);
        if ($match[1] !== $name) {
            $problems[] = "The ledger got `{$match[1]}` where `".($name ?? 'nothing').'` was next.';
        }
        $sections[$match[1]] = $statements;
        $statements = [];
    }
}
if ($todo !== []) {
    // The first migration without a ledger row is the one that failed or did not run.
    $sections[$todo[0]] = $statements;
    $problems[] = 'Not recorded in the ledger after `artisan migrate`: `'.implode('`, `', $todo).'`.';
} elseif (array_filter($statements, fn (array $statement): bool => ! $statement[1]) !== []) {
    $sections['after the last migration'] = $statements;
}
if ($migrateCode !== 0) {
    $problems[] = "`artisan migrate` ended with exit code $migrateCode:\n\n  ```\n  ".str_replace("\n", "\n  ", mb_substr($migrateOutput, 0, 1500))."\n  ```";
}
if (array_diff($ledger(), $liveLedger, $pending) !== []) {
    $problems[] = 'The ledger has migrations that are not files of the release.';
}
if (schema($root, DATABASE) !== schema($root, REPLAY)) {
    $problems[] = 'The logged statements do not give the same schema as `artisan migrate`, so the log does not show everything.';
}

$report = [];
$safe = $problems === [];
foreach ($sections as $name => $statements) {
    $bad = array_filter($statements, fn (array $statement): bool => ! $statement[1]);
    $changes = array_filter($statements, fn (array $statement): bool => ! in_array($statement[2], ['read', 'session', 'ledger'], true));
    $verdict = $bad !== [] ? 'NOT SAFE' : ($changes === [] ? 'NOT SAFE: it changed nothing on this copy, so what it does in production is unknown' : 'safe');
    $verdict === 'safe' || $safe = false;
    $report[] = "### `$name`: $verdict\n";
    foreach ($statements as [$sql, $ok, $class, $reason]) {
        $sql = trim(preg_replace('/\s+/', ' ', $sql));
        $report[] = '- '.($ok ? 'safe' : '**not safe**').", $class: $reason".
            ($ok && in_array($class, ['read', 'session', 'ledger'], true) ? ". `` $sql ``" : "\n  ```sql\n  $sql\n  ```");
    }
    $report[] = '';
}

echo $safe ? '**Result: safe.** ' : '**Result: NOT SAFE.** ';
echo 'Pending: '.($pending === [] ? 'none' : '`'.implode('`, `', $pending).'`').".\n\n";
echo $problems === [] ? '' : '- '.implode("\n- ", $problems)."\n\n";
echo implode("\n", $report);
echo <<<'LIMITS'

Limits of this check:

- The copy has no rows. It proves which lock MySQL takes, not how long an index build or table rebuild lasts; that needs a copy with production-size data. Every ALTER also waits for open transactions on its table, and later queries on that table then wait for the ALTER.
- The start schema comes from the live commit's migration files. A difference in production (manual change, leftover of a failed migration) is not visible here.
- The migrations ran with the plain settings of the web role in `config/deploy.yml`, without the secrets, and with this machine's PHP version. The log shows only SQL: files that a migration writes are not visible.
- It checks the migrations only. That the old version works on the new schema is for `scripts/rehearse-release.sh`.

LIMITS;
exit($safe ? 0 : 1);
