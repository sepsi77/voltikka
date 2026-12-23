<?php

namespace App\Services\Cms\Media;

use App\Models\Cms\CmsAsset;
use App\Models\Cms\CmsAssetVariant;

/** The array forms of an asset that the CLI returns. */
final class AssetView
{
    /** @return array<string, mixed> */
    public static function asset(CmsAsset $asset): array
    {
        return [
            'id' => $asset->id,
            // A bundled asset ships with the code and cannot be edited.
            'bundled' => ! $asset->exists,
            'version' => $asset->version,
            'title' => $asset->title,
            'alt' => $asset->alt,
            'caption' => $asset->caption,
            'width' => $asset->width,
            'height' => $asset->height,
            'variants' => $asset->variants->map(fn (CmsAssetVariant $variant) => self::variant($variant))->values()->all(),
            'created_at' => $asset->created_at->toIso8601ZuluString(),
            'updated_at' => $asset->updated_at->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function variant(CmsAssetVariant $variant): array
    {
        return [
            'name' => $variant->name,
            'url' => $variant->url(),
            'mime' => $variant->mime(),
            'width' => $variant->width,
            'height' => $variant->height,
            'bytes' => $variant->bytes,
            'sha256' => $variant->sha256,
        ];
    }
}
