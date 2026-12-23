<?php

namespace App\Models\Cms;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Identity of one article, category or review. Read it through ContentRepository: bundled content
 * without rows is an unsaved instance (`exists` is false) with every relation set.
 *
 * @property string $id
 * @property string $type
 * @property int $version
 */
class CmsContent extends Model
{
    public const TYPE_ARTICLE = 'article';

    public const TYPE_CATEGORY = 'category';

    public const TYPE_REVIEW = 'review';

    public const TYPES = [self::TYPE_ARTICLE, self::TYPE_CATEGORY, self::TYPE_REVIEW];

    public const STATE_DRAFT = 'draft';

    public const STATE_PUBLISHED = 'published';

    public const STATE_UNPUBLISHED = 'unpublished';

    public const STATES = [self::STATE_DRAFT, self::STATE_PUBLISHED, self::STATE_UNPUBLISHED];

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'first_published_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(CmsRevision::class, 'content_id')->orderBy('number');
    }

    public function events(): HasMany
    {
        return $this->hasMany(CmsEvent::class, 'content_id')->orderBy('id');
    }

    public function paths(): HasMany
    {
        return $this->hasMany(CmsPath::class, 'content_id')->orderBy('id');
    }

    public function workingRevision(): BelongsTo
    {
        return $this->belongsTo(CmsRevision::class, 'working_revision_id');
    }

    public function publishedRevision(): BelongsTo
    {
        return $this->belongsTo(CmsRevision::class, 'published_revision_id');
    }

    /** Draft means never published; an unpublished content was public before. */
    public function state(): string
    {
        return match (true) {
            $this->publishedRevision !== null => self::STATE_PUBLISHED,
            $this->first_published_at !== null => self::STATE_UNPUBLISHED,
            default => self::STATE_DRAFT,
        };
    }

    public function hasUnpublishedChanges(): bool
    {
        return $this->publishedRevision !== null
            && $this->publishedRevision->number !== $this->workingRevision->number;
    }

    public function currentPath(): ?string
    {
        return $this->paths->firstWhere('is_current', true)?->path;
    }

    protected function performDeleteOnModel()
    {
        throw new LogicException('CMS content is never deleted; unpublish it.');
    }
}
