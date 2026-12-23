<?php

namespace App\Services\Cms\Actions;

use App\Models\Cms\CmsAsset;
use App\Services\Cms\Actor;
use App\Services\Cms\CmsException;
use App\Services\Cms\ContentWriter;
use App\Services\Cms\Media\AssetMetadata;
use App\Services\Cms\Media\AssetRepository;
use App\Services\Cms\Media\ImageProcessor;
use Illuminate\Support\Str;

/** Adds one picture to the media library. It stays private until a published revision refers to it. */
final class UploadAsset
{
    public function __construct(
        private readonly ContentWriter $writer,
        private readonly AssetMetadata $metadata,
        private readonly ImageProcessor $images,
        private readonly AssetRepository $assets,
    ) {}

    /**
     * The same file again returns the asset that exists, with its own metadata.
     *
     * @param  array<string, mixed>  $metadata  see AssetMetadata::fields()
     * @return array{asset: CmsAsset, repeated: bool}
     *
     * @throws CmsException validation_failed, with "file" for a problem of the image
     */
    public function handle(string $file, array $metadata, Actor $actor): array
    {
        $metadata = $this->metadata->validate($metadata);
        $sha256 = hash('sha256', $file);
        // The slow encoding stays outside the lock. A file that exists needs none.
        $image = $this->existing($sha256) === null ? $this->images->process($file) : null;

        return $this->writer->locked(function () use ($metadata, $sha256, $image, $actor) {
            if (($existing = $this->existing($sha256)) !== null) {
                return ['asset' => $existing, 'repeated' => true];
            }

            $asset = CmsAsset::query()->create([
                // Lowercase, as every id in a document.
                'id' => strtolower((string) Str::ulid()),
                'sha256' => $sha256,
                'width' => $image['width'],
                'height' => $image['height'],
                ...$metadata,
                'version' => 1,
                'created_by' => $actor->toArray(),
                'updated_by' => $actor->toArray(),
            ]);
            foreach ($image['variants'] as $variant) {
                $this->assets->storeVariant($asset->id, $variant);
            }

            return ['asset' => $asset, 'repeated' => false];
        });
    }

    private function existing(string $sha256): ?CmsAsset
    {
        return CmsAsset::query()->where('sha256', $sha256)->first();
    }
}
