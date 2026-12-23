<?php

namespace App\Services\Cms\Rendering;

use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsReviewBundle;
use App\Services\Cms\Reviews\ReviewFacts;
use App\Support\MarketReviews;
use Illuminate\Contracts\View\View;

/**
 * A market review from its document. App\Livewire\MarketReview renders the public page with the shell
 * that the older reviews share; preview() puts the same shell into a private page.
 */
final class ReviewPage
{
    public const BODY = 'cms.review-body';

    public function __construct(private readonly WidgetViews $widgets) {}

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed> the data of the BODY view, besides $review and $archive of the shell
     */
    public function body(array $document, RenderContext $context): array
    {
        $blocks = $document['blocks'];
        // The shell shows the first video above the text.
        if (($video = array_find_key($blocks, fn (array $block) => $block['type'] === 'video')) !== null) {
            array_splice($blocks, $video, 1);
        }
        // The CSV link stands beside the title of the first figure list. The scoreboard is not one.
        $list = array_find_key($blocks, fn (array $block, int $i) => $i > 0 && $block['type'] === 'key_figures' && isset($block['title']));
        if ($list !== null) {
            $blocks[$list]['csv'] = true;
        }
        $bundle = isset($document['bundle_id']) ? CmsReviewBundle::query()->find($document['bundle_id']) : null;

        return [
            'context' => $context,
            'widgets' => $this->widgets,
            'type' => CmsContent::TYPE_REVIEW,
            'document' => $document,
            'body' => ComposedBody::of(CmsContent::TYPE_REVIEW, $blocks, $context, $this->widgets),
            'bundle' => $bundle,
            'csvInList' => $list !== null,
            // A preview holds the file itself, because the public address does not have it yet.
            'csv' => $context->preview
                ? ($bundle === null ? null : 'data:text/csv;charset=utf-8;base64,'.base64_encode($bundle->csv()))
                : "/markkinakatsaus/{$document['month']}.csv",
        ];
    }

    /** @param  array<string, mixed>  $document */
    public function preview(CmsContent $content, array $document, RenderContext $context): View
    {
        $review = MarketReviews::edition($document['month'], [
            ...ReviewFacts::of($document),
            'video' => ReviewFacts::video($document, $context),
            'draft' => $content->publishedRevision === null,
        ]);
        $latest = MarketReviews::latest() ?? $review;

        return view('cms.review', [
            'preview' => true,
            'review' => $review,
            'latest' => $latest,
            'isLatest' => $review['month'] >= $latest['month'],
            'archive' => array_values(array_diff_key(MarketReviews::visible(), [$review['month'] => true])),
            'jsonLdSchemas' => [],
            'bodyView' => self::BODY,
            'bodyData' => $this->body($document, $context),
            'layout' => ['title' => self::title($review).' | Voltikka', 'metaDescription' => $review['description']],
        ]);
    }

    /** @param  array<string, mixed>  $review */
    public static function title(array $review): string
    {
        return 'Sähkömarkkinakatsaus '.mb_strtolower($review['label']).': '.$review['title'];
    }
}
