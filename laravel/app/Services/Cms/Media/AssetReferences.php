<?php

namespace App\Services\Cms\Media;

/** Finds the assets of a document. Every asset field of DocumentSchema ends in "asset_id" (tested). */
final class AssetReferences
{
    public const KEY_SUFFIX = 'asset_id';

    /**
     * @param  array<int|string, mixed>  $document
     * @return list<string> unique asset ids
     */
    public static function in(array $document): array
    {
        $ids = [];
        array_walk_recursive($document, function (mixed $value, int|string $key) use (&$ids): void {
            if (is_string($value) && str_ends_with((string) $key, self::KEY_SUFFIX)) {
                $ids[$value] = $value;
            }
        });

        return array_values($ids);
    }
}
