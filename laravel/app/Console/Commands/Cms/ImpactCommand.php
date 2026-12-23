<?php

namespace App\Console\Commands\Cms;

use App\Services\Cms\CmsException;
use App\Services\Cms\Documents\Field;
use App\Services\Cms\Publication\Impact;
use App\Services\Cms\Publication\ImpactCalculator;

class ImpactCommand extends CmsCommand
{
    protected $signature = 'cms:impact';

    protected $description = 'Show every public path that a publish or unpublish would change, its blockers and the digest to acknowledge';

    protected function fields(): array
    {
        return [
            'id' => Field::id(),
            'operation' => Field::enum(Impact::OPERATIONS)->optional()->note('Default "publish".'),
            'revision' => Field::revision()->optional()->note('Only for publish. Default "working".'),
        ];
    }

    protected function perform(array $request): array
    {
        $impacts = app(ImpactCalculator::class);
        if (($request['operation'] ?? Impact::PUBLISH) === Impact::PUBLISH) {
            return $impacts->publish($request['id'], $request['revision'] ?? 'working')->toArray();
        }
        if (isset($request['revision'])) {
            throw CmsException::invalid(['revision' => 'Is allowed only for publish.'], 'The request is not valid.');
        }

        return $impacts->unpublish($request['id'])->toArray();
    }
}
