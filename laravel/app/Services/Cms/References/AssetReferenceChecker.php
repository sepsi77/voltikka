<?php

namespace App\Services\Cms\References;

use App\Services\Cms\Media\AssetRepository;
use App\Services\Cms\Media\ImageProcessor;

/** Pictures of the media library. A share image must have the variant that the layout declares. */
final class AssetReferenceChecker implements ReferenceChecker
{
    public const ASSET = 'asset';

    public const SOCIAL_ASSET = 'social_asset';

    public function __construct(private readonly AssetRepository $assets) {}

    public function kinds(): array
    {
        return [self::ASSET, self::SOCIAL_ASSET];
    }

    public function problem(string $kind, string $id): ?string
    {
        $asset = $this->assets->find($id);

        return match (true) {
            $asset === null => "No asset has the id \"{$id}\".",
            $kind === self::SOCIAL_ASSET && $asset->social() === null => "\"{$id}\" has no share image: it is {$asset->width} × {$asset->height}, and a share image needs at least "
                .ImageProcessor::SOCIAL_WIDTH.' × '.ImageProcessor::SOCIAL_HEIGHT.'.',
            default => null,
        };
    }
}
