<?php

namespace App\Console\Commands\Cms;

use App\Services\Cms\Actions\RestoreRevision;
use App\Services\Cms\Documents\Field;

class RestoreCommand extends CmsCommand
{
    public const ACCESS = self::WRITE;

    protected $signature = 'cms:restore';

    protected $description = 'Copy an earlier revision to a new private working revision; never changes the public site';

    protected function fields(): array
    {
        return [
            'id' => Field::id(),
            'revision' => Field::revision(),
            'expected_version' => Field::integer(1, 4_294_967_295)->note('The version that you read.'),
        ];
    }

    protected function perform(array $request): array
    {
        return app(RestoreRevision::class)
            ->handle($request['id'], $request['revision'], $request['expected_version'], $this->actor($request))
            ->toArray();
    }
}
