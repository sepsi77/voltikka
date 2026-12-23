<?php

namespace App\Console\Commands\Cms;

use App\Services\Cms\Actions\UnpublishContent;
use App\Services\Cms\Documents\Field;

class UnpublishCommand extends CmsCommand
{
    public const ACCESS = self::PUBLISH;

    protected $signature = 'cms:unpublish';

    protected $description = 'Take a content offline; its current and former paths then answer 404';

    protected function fields(): array
    {
        return [
            'id' => Field::id(),
            'expected_version' => Field::integer(1, 4_294_967_295)->note('The version that you read.'),
            'impact_digest' => Field::pattern('[0-9a-f]{64}', 64, 'the digest of cms:impact with operation "unpublish"'),
        ];
    }

    protected function perform(array $request): array
    {
        return app(UnpublishContent::class)
            ->handle($request['id'], $request['expected_version'], $request['impact_digest'], $this->actor($request))
            ->toArray();
    }
}
