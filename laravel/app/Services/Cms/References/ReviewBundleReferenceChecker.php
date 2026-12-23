<?php

namespace App\Services\Cms\References;

use App\Models\Cms\CmsReviewBundle;

/** The imported data of a review. TypePublicationChecks compares its month with the review. */
final class ReviewBundleReferenceChecker implements ReferenceChecker
{
    public function kinds(): array
    {
        return ['review_bundle'];
    }

    public function problem(string $kind, string $id): ?string
    {
        return CmsReviewBundle::query()->whereKey($id)->exists() ? null : "No review bundle has the id \"{$id}\". Import it with cms:review-import.";
    }
}
