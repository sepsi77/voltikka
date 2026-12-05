<?php

namespace App\Models\Press;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Read-only base model for the press-db SQLite database (VOL-51).
 *
 * The Python press-db worker owns and writes that database. Laravel only reads it, so every
 * save and delete through these models throws. The connection itself is also opened read-only.
 */
abstract class PressModel extends Model
{
    protected $connection = 'press';

    public $timestamps = false;

    protected $guarded = [];

    protected static function booted(): void
    {
        $refuse = fn (): never => throw new LogicException('The press-db database is read-only in Laravel; press-db owns it.');

        static::saving($refuse);
        static::deleting($refuse);
    }

    /** The configured file exists (an in-memory test database always counts as present). */
    public static function databaseExists(): bool
    {
        $database = (string) config('database.connections.press.database');

        return $database === ':memory:' || is_file($database);
    }
}
