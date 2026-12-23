<?php

namespace App\Console\Commands\Cms;

use App\Models\Cms\CmsContent;
use App\Services\Cms\ContentSearch;
use App\Services\Cms\ContentView;
use App\Services\Cms\Documents\Field;

class ListCommand extends CmsCommand
{
    private const DEFAULT_LIMIT = 100;

    protected $signature = 'cms:list';

    protected $description = 'List or search CMS contents by type, state and text of the working revision';

    protected function fields(): array
    {
        return [
            'type' => Field::enum(CmsContent::TYPES)->optional(),
            'state' => Field::enum(CmsContent::STATES)->optional()
                ->note('draft: never published. unpublished: was public before.'),
            'query' => Field::text(200)->optional()->note('Found in the title, slug or any text, in any letter case.'),
            'limit' => Field::integer(1, 500)->optional()->note('Default '.self::DEFAULT_LIMIT.'. `total` counts every match.'),
        ];
    }

    protected function perform(array $request): array
    {
        $found = app(ContentSearch::class)->find($request['type'] ?? null, $request['state'] ?? null, $request['query'] ?? null);

        return [
            'total' => $found->count(),
            'items' => $found->take($request['limit'] ?? self::DEFAULT_LIMIT)
                ->map(fn (CmsContent $content) => ContentView::summary($content))->all(),
        ];
    }
}
