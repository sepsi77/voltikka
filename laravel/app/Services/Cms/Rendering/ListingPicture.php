<?php

namespace App\Services\Cms\Rendering;

/** The picture of an article in a listing: the first video poster, else the first image that shows something. */
final class ListingPicture
{
    /** @param  array<string, mixed>  $document */
    public static function of(array $document): ?string
    {
        $blocks = $document['blocks'];

        return array_find($blocks, fn (array $block) => $block['type'] === 'video')['poster_asset_id']
            ?? array_find($blocks, fn (array $block) => $block['type'] === 'image' && ! ($block['decorative'] ?? false))['asset_id']
            ?? null;
    }
}
