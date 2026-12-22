<?php

/**
 * The work of scripts/check-release-migrations.sh, on a MySQL server that is already running.
 *
 *   MYSQL_ROOT_PASSWORD=... php scripts/check-release-migrations.php LIVE_DIR RELEASE_DIR ENV_FILE PORT
 *
 * LIVE_DIR and RELEASE_DIR are exported laravel/ directories; their parent directories get the output
 * files. The databases `voltikka` and `voltikka_replay` on 127.0.0.1:PORT are dropped and made again.
 *
 * 1. The source of each pending migration must be a plain schema migration (notPlain()). One run on
 *    an empty copy cannot prove a branch that depends on rows, settings or a called service, so any
 *    other migration needs manual approval, and nothing runs.
 * 2. Both databases get the live migrations, with the live code.
 * 3. The release code runs `artisan migrate` on `voltikka` while the general log is on.
 * 4. Each logged statement runs again on `voltikka_replay`, where the schema before and after it
 *    shows its real effect. Only effects on the allow-list are safe, and only the reads of Laravel's own
 *    migrator and Schema: other code of the release, such as an event listener, also runs with
 *    `artisan migrate`, and a branch on what it reads can take another way in production. DDL on an
 *    existing table runs there with ALGORITHM=INSTANT, else with ALGORITHM=INPLACE, LOCK=NONE: MySQL
 *    must accept one of them on the empty copy. The original statement names no option, so this shows
 *    neither the lock that it takes in production nor how long it waits or runs.
 */
const DATABASE = 'voltikka';
const REPLAY = 'voltikka_replay';
const USER = 'release_check';

/** What a plain schema migration can use. A name that is missing here only means manual approval. */
const IMPORTS = [
    'Illuminate\Database\Migrations\Migration',
    'Illuminate\Database\Schema\Blueprint',
    'Illuminate\Support\Facades\Schema',
];
// Only calls that answer yes or no: getTables() returns sizes, for example.
const SCHEMA_CALLS = ['create', 'table', 'drop', 'dropIfExists', 'hasTable', 'hasColumn', 'hasColumns', 'hasIndex'];
// Nothing that takes an SQL expression (rawColumn, rawIndex, storedAs, virtualAs) or a model.
const BLUEPRINT_CALLS = [
    'id', 'increments', 'bigIncrements', 'foreignId', 'foreignUuid', 'foreignUlid', 'uuid', 'ulid',
    'char', 'string', 'tinyText', 'text', 'mediumText', 'longText', 'binary', 'enum', 'json', 'ipAddress', 'rememberToken',
    'tinyInteger', 'smallInteger', 'mediumInteger', 'integer', 'bigInteger', 'unsignedTinyInteger', 'unsignedSmallInteger',
    'unsignedMediumInteger', 'unsignedInteger', 'unsignedBigInteger', 'float', 'double', 'decimal', 'boolean',
    'date', 'dateTime', 'dateTimeTz', 'time', 'timestamp', 'timestampTz', 'timestamps', 'timestampsTz', 'softDeletes', 'year',
    'nullable', 'default', 'after', 'comment', 'unsigned', 'autoIncrement', 'useCurrent', 'useCurrentOnUpdate', 'change',
    'primary', 'unique', 'index', 'foreign', 'references', 'on', 'onDelete', 'onUpdate', 'constrained',
    'cascadeOnDelete', 'nullOnDelete', 'restrictOnDelete', 'noActionOnDelete', 'cascadeOnUpdate', 'restrictOnUpdate',
    'dropColumn', 'dropPrimary', 'dropUnique', 'dropIndex', 'dropForeign', 'dropConstrainedForeignId',
    'dropTimestamps', 'dropSoftDeletes', 'dropRememberToken', 'renameColumn', 'renameIndex',
];
const PLAIN_WORDS = ['Migration', 'Blueprint', 'true', 'false', 'null', 'void', 'bool', 'int', 'float', 'string'];
const PLAIN_TOKENS = [
    T_OPEN_TAG, T_USE, T_RETURN, T_NEW, T_CLASS, T_EXTENDS, T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_CONST, T_FUNCTION, T_FN,
    T_IF, T_ELSEIF, T_ELSE, T_FOREACH, T_AS, T_FOR, T_WHILE, T_SWITCH, T_CASE, T_DEFAULT, T_MATCH, T_BREAK, T_CONTINUE,
    T_VARIABLE, T_STRING, T_ARRAY, T_LNUMBER, T_DNUMBER, T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_CURLY_OPEN,
    T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_DOUBLE_ARROW, T_ELLIPSIS, T_COALESCE, T_BOOLEAN_AND, T_BOOLEAN_OR, T_INC, T_DEC,
    T_IS_EQUAL, T_IS_NOT_EQUAL, T_IS_IDENTICAL, T_IS_NOT_IDENTICAL, T_IS_SMALLER_OR_EQUAL, T_IS_GREATER_OR_EQUAL,
];
const PLAIN_CHARACTERS = ';,(){}[]=.?:!<>+-*/%"';

/**
 * The schema reads of the migrator and of the listed Schema calls, as MySqlGrammar writes them. Another form in a new Laravel version is refused until it is added here.
 */
const READS = [
    "select exists (select 1 from information_schema.tables where table_schema = SCHEMA and table_name = NAME and table_type in ('BASE TABLE', 'SYSTEM VERSIONED')) as `exists`",
    'select column_name as `name`, data_type as `type_name`, column_type as `type`, collation_name as `collation`, is_nullable as `nullable`, column_default as `default`, column_comment as `comment`, generation_expression as `expression`, extra as `extra` from information_schema.columns where table_schema = SCHEMA and table_name = NAME order by ordinal_position asc',
    'select index_name as `name`, group_concat(column_name order by seq_in_index) as `columns`, index_type as `type`, not non_unique as `unique` from information_schema.statistics where table_schema = SCHEMA and table_name = NAME group by index_name, index_type, non_unique',
];
/**
 * What the migrator reads from its ledger when migrations are pending, once each and in this order, before
 * the first one runs. The copy's ledger has one batch and production's has many, and the log does not show
 * who reads. So one more read, or one at another moment, is a read of other code of the release.
 */
const LEDGER_READS = [
    'select `migration` from `migrations` order by `batch` asc, `migration` asc',
    'select `migration` from `migrations` order by `batch` asc, `migration` asc',
    'select max(`batch`) as `aggregate` from `migrations`',
];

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
 * Why the source is not a plain schema migration: the anonymous migration class, Schema and Blueprint
 * calls from the lists above, calls of its own methods and plain control flow. It covers the whole
 * file, also down(). Every token that is not known here is a reason.
 *
 * @return list<string>
 */
function notPlain(string $source): array
{
    try {
        $tokens = PhpToken::tokenize($source, TOKEN_PARSE);
    } catch (ParseError $error) {
        return ["line {$error->getLine()}: it does not parse"];
    }
    $tokens = array_values(array_filter($tokens, fn (PhpToken $token): bool => ! $token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])));
    $end = new PhpToken(0, '');
    $at = fn (int $index): PhpToken => $tokens[$index] ?? $end;

    // The names of the file's own methods and constants, by the position of their declaration.
    $own = [];
    foreach ($tokens as $i => $token) {
        if ($token->is(T_STRING) && ($at($i - 1)->is([T_FUNCTION, T_CONST]) || ($at($i - 2)->is(T_CONST) && $at($i + 1)->is('=')))) {
            $own[$i] = $token->text;
        }
    }

    $reasons = [];
    for ($i = 0; $i < count($tokens); $i++) {
        [$token, $before, $after] = [$tokens[$i], $at($i - 1), $at($i + 1)];
        $text = $token->text;
        if ($token->is(T_USE) && ! $before->is(')')) {
            if (! in_array($after->text, IMPORTS, true) || ! $at($i + 2)->is(';')) {
                $reasons[] = "line {$token->line}: imports `{$after->text}`";
            }
            while (! $at($i)->is([';', '{']) && $i < count($tokens)) {
                $i++;
            }

            continue;
        }
        $isCall = $after->is('(');
        $reason = match (true) {
            $token->id < 256 ? ! str_contains(PLAIN_CHARACTERS, $text) : ! $token->is(PLAIN_TOKENS) => "uses `$text`",
            $token->is('(') => $before->is([T_VARIABLE, T_CONSTANT_ENCAPSED_STRING, ')', ']', '}', '"']) ? 'calls a function by a computed name' : null,
            $token->is(T_NEW) => $after->is(T_CLASS) ? null : "makes a new `{$after->text}`",
            // `class extends Migration` or `class() extends Migration`.
            $token->is(T_CLASS) => $before->is(T_NEW) && preg_match('/^(\(\))?extendsMigration$/', implode('', array_map(fn (int $next): string => $at($i + $next)->text, $after->is('(') ? [1, 2, 3, 4] : [1, 2]))) ? null : 'has another class than the anonymous migration',
            $token->is(T_VARIABLE) => match (true) {
                $text === '$this' => $after->is(T_OBJECT_OPERATOR) ? null : 'uses `$this` as a value',
                $text === '$GLOBALS' || str_starts_with($text, '$_') => "reads `$text`",
                default => null,
            },
            $token->is([T_OBJECT_OPERATOR, T_DOUBLE_COLON]) => $after->is(T_STRING) ? null : "uses `$text` with `{$after->text}`",
            ! $token->is(T_STRING) || isset($own[$i]) => null,
            $before->is(T_OBJECT_OPERATOR) && $at($i - 2)->is('$this') => $isCall && in_array($text, $own, true) ? null : "uses `\$this->$text`, which is not a method of this file",
            $before->is(T_OBJECT_OPERATOR) => $isCall && in_array($text, BLUEPRINT_CALLS, true) ? null : "uses `->$text`, which is not on the list of Blueprint calls",
            $before->is(T_DOUBLE_COLON) && $at($i - 2)->is('Schema') => $isCall && in_array($text, SCHEMA_CALLS, true) ? null : "uses `Schema::$text`, which is not on the list of Schema calls",
            $before->is(T_DOUBLE_COLON) => $at($i - 2)->is(['self', T_STATIC]) && in_array($text, $own, true) ? null : "uses `{$at($i - 2)->text}::$text`",
            $after->is(T_DOUBLE_COLON) => in_array($text, ['Schema', 'self'], true) ? null : "uses the class `$text`",
            $isCall => "calls `$text()`",
            // A named argument.
            $after->is(':') && $before->is(['(', ',']) => null,
            default => in_array($text, PLAIN_WORDS, true) ? null : "uses the name `$text`",
        };
        if ($reason !== null) {
            $reasons[] = "line {$token->line}: $reason";
        }
    }

    return array_values(array_unique($reasons));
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
    $output = tempnam(dirname($directory), 'migrate');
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

    return [$code, trim(file_get_contents($run[1]))];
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
    /** @var list<string> the ledger reads that the migrator still has to make */
    private array $ledgerReads = LEDGER_READS;

    public function __construct(private PDO $root, private PDO $replay, private array $live) {}

    /** @return array{bool, string, string} safe, class, reason */
    public function judge(string $sql): array
    {
        if (preg_match("/^(use `\w+`|set names '\w+' collate '\w+'(, session sql_mode='[\w,]*')?)$/i", $sql)) {
            return [true, 'session', 'connection setting'];
        }
        foreach (READS as $read) {
            if (preg_match('/^'.strtr(preg_quote($read, '/'), ['SCHEMA' => "(schema\(\)|'\w+')", 'NAME' => "'\w+'"]).'$/', $sql)) {
                return [true, 'read', 'reads the schema'];
            }
        }
        if ($sql === ($this->ledgerReads[0] ?? null)) {
            array_shift($this->ledgerReads);

            return [true, 'read', 'the migrator reads its ledger'];
        }
        if (preg_match('/^select\b/i', $sql)) {
            return [false, 'read', 'not a read of Laravel\'s migrator or Schema at this point: what the release does with the answer in production is unknown'];
        }
        if ($this->ledgerReads !== []) {
            return [false, 'unknown', 'runs before the migrator has read its ledger'];
        }
        if (preg_match("/^insert into `migrations` \(`migration`, `batch`\) values \('[^']+', \d+\)$/i", $sql)) {
            $this->run($sql);

            return [true, 'ledger', 'the migration ledger\'s own write'];
        }

        $existing = preg_match('/^alter table `([^`]+)`/i', $sql, $match) && isset($this->live[$match[1]]);
        $before = schema($this->root, REPLAY);
        $online = $existing ? $this->online($sql) : null;
        $error = $online === null ? $this->run($sql) : null;
        [$allowed, $refused] = effects($before, schema($this->root, REPLAY), $this->live);
        if (! preg_match('/^(create|alter) table /i', $sql)) {
            $refused[] = 'statement that is not on the allow-list';
        }
        if ($error !== null) {
            $refused[] = "MySQL refused it: $error";
        } elseif ($existing && $online === null) {
            $refused[] = 'MySQL accepts neither ALGORITHM=INSTANT nor ALGORITHM=INPLACE, LOCK=NONE: it can block the old version';
        }
        if ($allowed === [] && $refused === []) {
            $refused[] = 'no change that is on the allow-list';
        }

        return $refused === []
            ? [true, 'addition', implode('; ', $allowed).($online === null ? '' : ". On the empty copy MySQL accepts it with $online")]
            : [false, 'schema change', implode('; ', $refused)];
    }

    /** Runs the statement with the least blocking option that MySQL accepts, and says which. */
    private function online(string $sql): ?string
    {
        foreach (['ALGORITHM=INSTANT', 'ALGORITHM=INPLACE, LOCK=NONE'] as $option) {
            if ($this->run("$sql, $option") === null) {
                return $option;
            }
        }

        return null;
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

$manual = array_filter(array_map(fn (string $name): array => notPlain($release[$name]), array_combine($pending, $pending)));
if ($manual !== []) {
    echo '**Result: NOT SAFE.** Pending: `'.implode('`, `', $pending)."`. None of them ran on the copy.\n\n";
    echo $problems === [] ? '' : '- '.implode("\n- ", $problems)."\n\n";
    foreach ($manual as $name => $reasons) {
        if (count($reasons) > 10) {
            $reasons = [...array_slice($reasons, 0, 10), 'and '.(count($reasons) - 10).' more'];
        }
        echo "### `$name`: NOT SAFE\n\nnot a plain schema migration: needs manual approval\n\n- ".implode("\n- ", $reasons)."\n\n";
    }
    exit(1);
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
// and Sentry have no server here.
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
// Both must end before the first failure can stop this script.
foreach (array_map(finish(...), $runs) as [$code, $output]) {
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

- The copy has no rows. "MySQL accepts it with ..." says only that: with the named option, MySQL runs the statement on this empty copy. The migration itself names no option. The check shows neither the lock that MySQL takes in production, nor the wait for open transactions on the table (later queries on it then wait too), nor how long an index build or table rebuild lasts. That needs a copy with production-size data.
- The start schema comes from the live commit's migration files. A difference in production (manual change, leftover of a failed migration) is not visible here.
- The migrations ran with the plain settings of the web role in `config/deploy.yml`, without the secrets, and with this machine's PHP version.
- Other code of the release that runs with `artisan migrate` (service providers, event listeners) is seen only through its SQL on this copy. A branch on a setting or on an HTTP answer is not visible.
- It checks the Laravel migrations only, not the SQLite migrations of press-db. That the old version works on the new schema is for `scripts/rehearse-release.sh`.

LIMITS;
exit($safe ? 0 : 1);
