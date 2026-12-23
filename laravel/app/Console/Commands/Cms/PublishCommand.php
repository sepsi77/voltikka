<?php

namespace App\Console\Commands\Cms;

use App\Services\Cms\Actions\PublishContent;
use App\Services\Cms\Documents\Field;

class PublishCommand extends CmsCommand
{
    public const ACCESS = self::PUBLISH;

    protected $signature = 'cms:publish';

    protected $description = 'Make a revision public, with the path changes that cms:impact showed';

    protected function fields(): array
    {
        return [
            'id' => Field::id(),
            'expected_version' => Field::integer(1, 4_294_967_295)->note('The version that you read.'),
            'impact_digest' => Field::pattern('[0-9a-f]{64}', 64, 'the digest of the cms:impact result that you read'),
            'revision' => Field::revision()->optional()->note('Default "working". Use the value that you gave to cms:impact.'),
        ];
    }

    protected function perform(array $request): array
    {
        return app(PublishContent::class)
            ->handle($request['id'], $request['expected_version'], $request['impact_digest'], $this->actor($request), $request['revision'] ?? 'working')
            ->toArray();
    }
}
