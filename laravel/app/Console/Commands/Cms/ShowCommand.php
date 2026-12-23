<?php

namespace App\Console\Commands\Cms;

use App\Services\Cms\ContentRepository;
use App\Services\Cms\ContentView;
use App\Services\Cms\Documents\Field;

class ShowCommand extends CmsCommand
{
    protected $signature = 'cms:show';

    protected $description = 'Read one CMS content with the document of any revision';

    protected function fields(): array
    {
        return [
            'id' => Field::id(),
            'revision' => Field::revision()->optional()->note('Default "working".'),
        ];
    }

    protected function perform(array $request): array
    {
        $contents = app(ContentRepository::class);
        $content = $contents->findOrFail($request['id']);

        return ContentView::detail($content, $contents->revision($content, $request['revision'] ?? 'working'));
    }
}
