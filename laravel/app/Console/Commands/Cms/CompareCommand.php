<?php

namespace App\Console\Commands\Cms;

use App\Services\Cms\ContentRepository;
use App\Services\Cms\ContentView;
use App\Services\Cms\Documents\Field;
use App\Services\Cms\RevisionComparison;

class CompareCommand extends CmsCommand
{
    protected $signature = 'cms:compare';

    protected $description = 'Compare any two revisions of one CMS content by field and block';

    protected function fields(): array
    {
        return ['id' => Field::id(), 'from' => Field::revision(), 'to' => Field::revision()];
    }

    protected function perform(array $request): array
    {
        $contents = app(ContentRepository::class);
        $content = $contents->findOrFail($request['id']);
        $from = $contents->revision($content, $request['from']);
        $to = $contents->revision($content, $request['to']);

        return [
            'id' => $content->id,
            'from' => ContentView::revision($from),
            'to' => ContentView::revision($to),
            ...app(RevisionComparison::class)->compare($from, $to),
        ];
    }
}
