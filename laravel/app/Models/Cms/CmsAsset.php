<?php

namespace App\Models\Cms;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * One picture of the media library. Read it through AssetRepository: a bundled asset is an unsaved
 * instance (`exists` is false) with its variants set.
 *
 * @property string $id
 * @property int $version lock counter of the metadata
 */
class CmsAsset extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'version' => 'integer',
            'created_by' => 'json:unicode',
            'updated_by' => 'json:unicode',
        ];
    }

    /** Without the file bytes; AssetRepository::bytes() reads those of one variant. */
    public function variants(): HasMany
    {
        return $this->hasMany(CmsAssetVariant::class, 'asset_id')
            ->select(['id', 'asset_id', 'name', 'width', 'height', 'bytes', 'sha256'])
            ->orderBy('id');
    }

    public function variant(string $name): ?CmsAssetVariant
    {
        return $this->variants->firstWhere('name', $name);
    }

    /** @return Collection<int, CmsAssetVariant> the page pictures (src and srcset), the widest first */
    public function pictures(): Collection
    {
        return $this->variants->where('name', '!=', CmsAssetVariant::SOCIAL)->sortByDesc('width')->values();
    }

    /** The 1200 × 630 share image, or null when the source was too small for it. */
    public function social(): ?CmsAssetVariant
    {
        return $this->variant(CmsAssetVariant::SOCIAL);
    }

    protected function performDeleteOnModel()
    {
        throw new LogicException('CMS assets are never deleted; an old revision can refer to them.');
    }
}
