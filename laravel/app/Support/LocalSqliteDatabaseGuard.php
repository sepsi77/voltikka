<?php

namespace App\Support;

use RuntimeException;

/**
 * Refuses a local SQLite database file outside this checkout's laravel/ directory.
 *
 * A git worktree gets a copy of laravel/.env, whose DB_DATABASE is an absolute path into the
 * main checkout. Without this check, every Artisan command in the worktree (migrations
 * included) writes to the main checkout's database. Only the local environment is checked;
 * production uses MySQL and tests use :memory:.
 */
final class LocalSqliteDatabaseGuard
{
    /**
     * @param  array<string, mixed>  $connection  The default connection's config.
     *
     * @throws RuntimeException
     */
    public static function check(string $environment, string $basePath, array $connection): void
    {
        if ($environment !== 'local' || ($connection['driver'] ?? null) !== 'sqlite') {
            return;
        }

        $database = (string) ($connection['database'] ?? '');

        // The same in-memory and URI forms that Laravel's SQLiteConnector passes through.
        if ($database === ''
            || $database === ':memory:'
            || str_contains($database, '?mode=memory')
            || str_contains($database, '&mode=memory')
            || str_starts_with($database, 'file:')) {
            return;
        }

        $root = rtrim(realpath($basePath) ?: $basePath, DIRECTORY_SEPARATOR);
        $relativeToRoot = $root.DIRECTORY_SEPARATOR.$database;

        // Resolve like SQLiteConnector: the path as given (relative to the working directory),
        // then relative to the base path. A file that does not exist yet is checked where
        // `migrate` would create it (touch() on the raw path, so relative to the working
        // directory), through its resolved directory.
        $missing = str_starts_with($database, DIRECTORY_SEPARATOR)
            ? $database
            : (getcwd() ?: $root).DIRECTORY_SEPARATOR.$database;
        $path = realpath($database)
            ?: realpath($relativeToRoot)
            ?: (realpath(dirname($missing)) ?: dirname($missing)).DIRECTORY_SEPARATOR.basename($missing);

        if (str_starts_with($path, $root.DIRECTORY_SEPARATOR)) {
            return;
        }

        throw new RuntimeException(sprintf(
            'The local SQLite database [%s] is outside this checkout [%s]. A worktree copy of '
            .'laravel/.env still points at another checkout\'s database. Remove the DB_DATABASE '
            .'line from laravel/.env (the default is database/database.sqlite in this checkout).',
            $path,
            $root,
        ));
    }
}
