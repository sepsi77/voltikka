<?php

namespace App\Console\Commands\Cms;

use App\Services\Cms\CmsException;
use App\Services\Cms\Documents\Field;
use App\Services\Cms\Media\AssetRepository;
use App\Services\Cms\Media\AssetView;

class MediaDownloadCommand extends CmsCommand
{
    protected $signature = 'cms:media-download';

    protected $description = 'Read the file of one image variant in base64, also of a private image';

    protected function fields(): array
    {
        return [
            'id' => Field::id(),
            'variant' => Field::text(20)->optional()->note('A variant name from cms:media-show. Default: the widest picture.'),
        ];
    }

    protected function perform(array $request): array
    {
        $assets = app(AssetRepository::class);
        $asset = $assets->findOrFail($request['id']);
        $variant = isset($request['variant']) ? $asset->variant($request['variant']) : $asset->pictures()->first();
        if ($variant === null) {
            throw CmsException::notFound("Variant \"{$request['variant']}\" of \"{$asset->id}\"");
        }

        return ['id' => $asset->id, ...AssetView::variant($variant), 'file' => base64_encode($assets->bytes($variant))];
    }
}
