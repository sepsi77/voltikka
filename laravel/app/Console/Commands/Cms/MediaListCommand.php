<?php

namespace App\Console\Commands\Cms;

use App\Models\Cms\CmsAsset;
use App\Services\Cms\Documents\Field;
use App\Services\Cms\Media\AssetRepository;
use App\Services\Cms\Media\AssetView;

class MediaListCommand extends CmsCommand
{
    private const DEFAULT_LIMIT = 100;

    protected $signature = 'cms:media-list';

    protected $description = 'List or search the images of the CMS media library, the newest first';

    protected function fields(): array
    {
        return [
            'query' => Field::text(200)->optional()->note('Found in the id, title, alt text or caption, in any letter case.'),
            'limit' => Field::integer(1, 500)->optional()->note('Default '.self::DEFAULT_LIMIT.'. `total` counts every match.'),
        ];
    }

    protected function perform(array $request): array
    {
        $found = app(AssetRepository::class)->search($request['query'] ?? null);

        return [
            'total' => $found->count(),
            'items' => $found->take($request['limit'] ?? self::DEFAULT_LIMIT)
                ->map(fn (CmsAsset $asset) => AssetView::asset($asset))->all(),
        ];
    }
}
