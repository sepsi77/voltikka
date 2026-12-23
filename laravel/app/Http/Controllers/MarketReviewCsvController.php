<?php

namespace App\Http\Controllers;

use App\Models\Cms\CmsReviewBundle;
use App\Support\MarketReviews;
use Symfony\Component\HttpFoundation\Response;

/**
 * Key figures of one market review as CSV (/markkinakatsaus/YYYY-MM.csv). The file is frozen
 * with the review. It holds no EEX futures values: EEX terms allow only a few quoted values.
 */
class MarketReviewCsvController extends Controller
{
    public function __invoke(string $month): Response
    {
        $review = MarketReviews::visible()[$month] ?? abort(404);
        $name = "voltikka-markkinakatsaus-{$month}.csv";
        $type = ['Content-Type' => 'text/csv; charset=UTF-8'];

        if (isset($review['document'])) {
            $csv = CmsReviewBundle::query()->findOrFail($review['document']['bundle_id'])->csv();

            return response($csv, 200, $type + ['Content-Disposition' => "attachment; filename={$name}"]);
        }
        abort_if(! is_file($path = MarketReviews::csvPath($month)), 404);

        return response()->download($path, $name, $type);
    }
}
