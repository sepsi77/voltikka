<?php

namespace App\Console\Commands\Cms;

use App\Services\Cms\ContentRepository;
use App\Services\Cms\Documents\Field;
use App\Services\Cms\Documents\Widgets;
use App\Services\Cms\Rendering\PreviewRenderer;

class PreviewCommand extends CmsCommand
{
    protected $signature = 'cms:preview';

    protected $description = 'Render any revision of one CMS content as one private HTML file';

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
        $revision = $contents->revision($content, $request['revision'] ?? 'working');

        return [
            'id' => $content->id,
            'revision' => $revision->number,
            // Not stored in the revision: these show the database of now, as the public page does.
            'live' => (object) Widgets::live($revision->document),
            'not_shown' => 'Site header and footer, action strip, feedback question, structured data, web fonts and the video player.',
            'html' => app(PreviewRenderer::class)->render($content, $revision),
        ];
    }
}
