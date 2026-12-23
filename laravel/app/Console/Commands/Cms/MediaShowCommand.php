<?php

namespace App\Console\Commands\Cms;

use App\Services\Cms\Documents\Field;
use App\Services\Cms\Media\AssetRepository;
use App\Services\Cms\Media\AssetView;

class MediaShowCommand extends CmsCommand
{
    protected $signature = 'cms:media-show';

    protected $description = 'Read one image of the CMS media library, its authors and the contents that use it';

    protected function fields(): array
    {
        return ['id' => Field::id()];
    }

    protected function perform(array $request): array
    {
        $assets = app(AssetRepository::class);
        $asset = $assets->findOrFail($request['id']);

        return AssetView::asset($asset) + [
            'created_by' => $asset->created_by,
            'updated_by' => $asset->updated_by,
            // A bundled asset is a static file of the site.
            'public' => ! $asset->exists || $assets->isPublished($asset->id),
            'used_by' => $assets->usage($asset->id),
        ];
    }
}
