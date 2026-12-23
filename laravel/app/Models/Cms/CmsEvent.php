<?php

namespace App\Models\Cms;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CmsEvent extends Model
{
    use Immutable;

    public const UPDATED_AT = null;

    public const PUBLISHED = 'published';

    public const UNPUBLISHED = 'unpublished';

    public const MOVED = 'moved';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'actor' => 'json:unicode',
            'details' => 'json:unicode',
            'created_at' => 'datetime',
        ];
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(CmsContent::class, 'content_id');
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(CmsRevision::class, 'revision_id');
    }
}
