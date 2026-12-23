<?php

namespace App\Console\Commands\Cms;

use App\Services\Cms\ContentHistory;
use App\Services\Cms\ContentRepository;
use App\Services\Cms\Documents\Field;

class HistoryCommand extends CmsCommand
{
    protected $signature = 'cms:history';

    protected $description = 'List the saves and publication events of one CMS content, the oldest first';

    protected function fields(): array
    {
        return ['id' => Field::id()];
    }

    protected function perform(array $request): array
    {
        $content = app(ContentRepository::class)->findOrFail($request['id']);

        return [
            'id' => $content->id,
            'version' => $content->version,
            'entries' => app(ContentHistory::class)->entries($content),
        ];
    }
}
