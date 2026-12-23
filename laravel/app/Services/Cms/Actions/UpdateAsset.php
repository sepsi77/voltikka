<?php

namespace App\Services\Cms\Actions;

use App\Models\Cms\CmsAsset;
use App\Services\Cms\Actor;
use App\Services\Cms\CmsException;
use App\Services\Cms\ContentWriter;
use App\Services\Cms\Media\AssetMetadata;
use App\Services\Cms\Media\AssetRepository;

/** Replaces the library metadata of an asset. No page changes: documents hold their own texts. */
final class UpdateAsset
{
    public function __construct(
        private readonly ContentWriter $writer,
        private readonly AssetMetadata $metadata,
        private readonly AssetRepository $assets,
    ) {}

    /** @param  array<string, mixed>  $metadata  all of AssetMetadata::fields(); a missing caption is removed */
    public function handle(string $id, array $metadata, int $expectedVersion, Actor $actor): CmsAsset
    {
        $metadata = $this->metadata->validate($metadata);

        return $this->writer->locked(function () use ($id, $metadata, $expectedVersion, $actor) {
            $asset = $this->assets->findOrFail($id);
            if (! $asset->exists) {
                throw CmsException::invalid(
                    ['id' => 'Is a bundled asset. Write the alt text and caption in the block that uses it.'],
                    'The request is not valid.',
                );
            }
            if ($asset->version !== $expectedVersion) {
                throw CmsException::versionConflict($expectedVersion, $asset->version);
            }
            $asset->update([...$metadata, 'version' => $asset->version + 1, 'updated_by' => $actor->toArray()]);

            return $asset;
        });
    }
}
