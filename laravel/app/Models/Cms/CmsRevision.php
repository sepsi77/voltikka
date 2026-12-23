<?php

namespace App\Models\Cms;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One complete document snapshot. Its `number` is the public address inside its content. */
class CmsRevision extends Model
{
    use Immutable;

    public const UPDATED_AT = null;

    public const KIND_SAVE = 'save';

    public const KIND_RESTORE = 'restore';

    public const KIND_BUNDLED = 'bundled';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'version' => 'integer',
            'document' => 'json:unicode',
            'actor' => 'json:unicode',
            'created_at' => 'datetime',
        ];
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(CmsContent::class, 'content_id');
    }

    public function restoredFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'restored_from_id');
    }
}
