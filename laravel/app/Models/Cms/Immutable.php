<?php

namespace App\Models\Cms;

use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * An append-only row. It overrides the write methods themselves, not model events, so quiet
 * updates and deletes fail too.
 */
trait Immutable
{
    protected function performUpdate(Builder $query)
    {
        throw new LogicException(static::class.' rows are append-only.');
    }

    protected function performDeleteOnModel()
    {
        throw new LogicException(static::class.' rows are append-only.');
    }
}
