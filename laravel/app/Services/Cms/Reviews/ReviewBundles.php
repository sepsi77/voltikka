<?php

namespace App\Services\Cms\Reviews;

use App\Models\Cms\CmsReviewBundle;
use Illuminate\Support\Collection;

/** The imported data of the reviews, for a choice: cms:review-list and the panel read it here. */
final class ReviewBundles
{
    /** @return Collection<int, CmsReviewBundle> the newest month first, then the newest import; without the files */
    public static function all(?string $month = null): Collection
    {
        return CmsReviewBundle::query()
            ->when($month !== null, fn ($query) => $query->where('month', $month))
            ->latest('month')->latest('id')
            ->get(['id', 'month', 'sha256', 'actor', 'created_at'])->toBase();
    }
}
