<?php

namespace App\Console\Commands\Cms;

use App\Models\Cms\CmsReviewBundle;
use App\Services\Cms\Documents\Field;
use App\Services\Cms\Reviews\ReviewBundles;

class ReviewListCommand extends CmsCommand
{
    protected $signature = 'cms:review-list';

    protected $description = 'List the imported data of the market reviews, the newest first, without the files';

    protected function fields(): array
    {
        return ['month' => Field::month()->optional()];
    }

    protected function perform(array $request): array
    {
        $bundles = ReviewBundles::all($request['month'] ?? null);

        return [
            'total' => $bundles->count(),
            'items' => $bundles->map(fn (CmsReviewBundle $bundle) => [
                'id' => $bundle->id,
                'month' => $bundle->month,
                'sha256' => $bundle->sha256,
                'actor' => $bundle->actor,
                'created_at' => $bundle->created_at->toIso8601ZuluString(),
            ])->all(),
        ];
    }
}
