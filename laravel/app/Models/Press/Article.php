<?php

namespace App\Models\Press;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Article extends PressModel
{
    protected $table = 'articles';

    protected function casts(): array
    {
        return [
            'angles' => 'array',
            'is_relevant' => 'boolean',
        ];
    }

    public function outlet(): BelongsTo
    {
        return $this->belongsTo(Outlet::class);
    }
}
