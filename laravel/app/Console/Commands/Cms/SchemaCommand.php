<?php

namespace App\Console\Commands\Cms;

use App\Models\Cms\CmsContent;
use App\Services\Cms\CmsError;
use App\Services\Cms\Documents\DocumentSchema;
use App\Services\Cms\Documents\Field;
use App\Services\Cms\Documents\Widgets;
use App\Services\Cms\Markdown\LinkPolicy;
use Illuminate\Support\Facades\Artisan;

class SchemaCommand extends CmsCommand
{
    protected $signature = 'cms:schema';

    protected $description = 'Print the CMS document types, blocks, widgets, limits and operations';

    protected function fields(): array
    {
        return [];
    }

    protected function perform(array $request): array
    {
        $types = array_combine(CmsContent::TYPES, array_map(
            fn (string $type) => Field::describeAll(DocumentSchema::fields($type)),
            CmsContent::TYPES,
        ));
        $blocks = array_keys(DocumentSchema::blocks());
        $commands = collect(Artisan::all())
            ->filter(fn ($command) => $command instanceof CmsCommand)
            ->map(fn (CmsCommand $command) => [
                'description' => $command->getDescription(),
                'access' => $command::ACCESS,
                'stores' => match ($command::ACCESS) {
                    CmsCommand::READ => 'Nothing.',
                    CmsCommand::WRITE => 'Only with the option --apply. Without it, a dry run: the same checks, "applied": false and "would_return".',
                    CmsCommand::PUBLISH => 'At once. There is no --apply: impact_digest and authority are the gate, and cms:impact is the dry run.',
                },
                'request' => (object) Field::describeAll($command->requestFields()),
            ])
            ->sortKeys();

        return [
            'environment' => app()->environment(),
            'commands' => $commands->all(),
            'types' => $types,
            'blocks' => array_combine($blocks, array_map(
                fn (string $type) => Field::describeAll(DocumentSchema::block($type)),
                $blocks,
            )),
            'widgets' => (object) Widgets::BLOCK,
            'lead_widgets' => (object) Widgets::LEAD,
            'live_steps' => (object) Widgets::STEP,
            'rules' => DocumentSchema::RULES,
            'text' => [
                'text' => 'Plain text on one line; shown literally.',
                'inline_markdown' => 'One line of Markdown: **bold**, *emphasis* and links.',
                'markdown' => 'Markdown: paragraphs, lists, quotes, **bold**, *emphasis* and links. No HTML, headings, images or code.',
            ],
            'links' => LinkPolicy::FORMS,
            'limits' => ['document_bytes' => DocumentSchema::MAX_BYTES, 'blocks' => DocumentSchema::MAX_BLOCKS],
            'error_codes' => array_column(CmsError::cases(), 'value'),
        ];
    }
}
