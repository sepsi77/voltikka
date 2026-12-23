<?php

namespace App\Models\Cms;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** A current or former public path. Rows are never deleted, so no other content can take an old URL. */
class CmsPath extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_current' => 'boolean'];
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(CmsContent::class, 'content_id');
    }

    protected function performDeleteOnModel()
    {
        throw new LogicException('CMS paths are never deleted.');
    }
}
