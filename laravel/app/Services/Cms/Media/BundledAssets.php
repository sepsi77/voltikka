<?php

namespace App\Services\Cms\Media;

use App\Models\Cms\CmsAsset;
use App\Models\Cms\CmsAssetVariant;
use Illuminate\Support\Carbon;

/**
 * Pictures that ship with the code, for bundled content: `media/assets.json` under
 * config cms.bundled_path. The files stay at their static address under public/, so they are always
 * public and keep their URL. Read them through AssetRepository.
 */
final class BundledAssets
{
    private ?string $loadedPath = null;

    /** @var array<string, array<string, mixed>> */
    private array $entries = [];

    public function find(string $id): ?CmsAsset
    {
        $entry = $this->entries()[$id] ?? null;
        if ($entry === null) {
            return null;
        }

        $createdAt = Carbon::parse($entry['created_at'])->utc();
        $variants = array_map(
            fn (array $variant) => new CmsAssetVariant(['asset_id' => $id, ...$variant]),
            $entry['variants'],
        );

        return (new CmsAsset([
            'id' => $id,
            'width' => $variants[0]->width,
            'height' => $variants[0]->height,
            'title' => $entry['title'],
            'alt' => $entry['alt'],
            'version' => 1,
            'created_by' => ['type' => 'bundled', 'name' => 'bundled'],
            'updated_by' => ['type' => 'bundled', 'name' => 'bundled'],
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]))->setRelation('variants', (new CmsAssetVariant)->newCollection($variants));
    }

    /** @return list<CmsAsset> */
    public function all(): array
    {
        return array_map(fn (string $id) => $this->find($id), array_keys($this->entries()));
    }

    /** Tests check the shape and the facts of the shipped file, not every request. @return array<string, array<string, mixed>> */
    private function entries(): array
    {
        $path = config('cms.bundled_path').'/media/assets.json';
        if ($this->loadedPath !== $path) {
            $this->entries = is_file($path)
                ? json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR)
                : [];
            $this->loadedPath = $path;
        }

        return $this->entries;
    }
}
