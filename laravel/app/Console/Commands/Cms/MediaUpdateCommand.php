<?php

namespace App\Console\Commands\Cms;

use App\Services\Cms\Actions\UpdateAsset;
use App\Services\Cms\Documents\Field;
use App\Services\Cms\Media\AssetMetadata;
use App\Services\Cms\Media\AssetView;

class MediaUpdateCommand extends CmsCommand
{
    public const ACCESS = self::WRITE;

    protected $signature = 'cms:media-update';

    protected $description = 'Replace the title, default alt text and caption of a library image; never changes a page';

    protected function fields(): array
    {
        return [
            'id' => Field::id(),
            'expected_version' => Field::integer(1, 4_294_967_295)->note('The version that you read.'),
            ...AssetMetadata::fields(),
        ];
    }

    protected function perform(array $request): array
    {
        return AssetView::asset(app(UpdateAsset::class)->handle(
            $request['id'],
            array_intersect_key($request, AssetMetadata::fields()),
            $request['expected_version'],
            $this->actor($request),
        ));
    }
}
