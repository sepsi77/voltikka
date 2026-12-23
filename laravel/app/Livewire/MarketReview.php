<?php

namespace App\Livewire;

use App\Services\Cms\Rendering\RenderContext;
use App\Services\Cms\Rendering\ReviewPage;
use App\Support\MarketReviews;
use Livewire\Component;

/**
 * Monthly market review (/markkinakatsaus and /markkinakatsaus/YYYY-MM).
 *
 * The page shell (hero, archive, notice) is shared. The body is the document of a CMS review
 * (ReviewPage), or for the editions in config/market_reviews.php their own frozen Blade view,
 * resources/views/market-reviews/<month>.blade.php.
 */
class MarketReview extends Component
{
    public ?string $month = null;

    public function mount(?string $month = null): void
    {
        $review = $month === null ? MarketReviews::latest() : MarketReviews::find($month);
        abort_if($review === null, 404);

        $this->month = $review['month'];
    }

    public function render()
    {
        $review = MarketReviews::find($this->month);
        $latest = MarketReviews::latest();
        $isLatestUrl = request()->is('markkinakatsaus');
        $url = config('app.url').($isLatestUrl ? '/markkinakatsaus' : '/markkinakatsaus/'.$review['month']);

        return view('livewire.market-review', [
            'review' => $review,
            'latest' => $latest,
            'isLatest' => $latest['month'] === $review['month'],
            'archive' => array_values(array_filter(
                MarketReviews::visible(),
                fn (array $other) => $other['month'] !== $review['month'],
            )),
            'jsonLdSchemas' => array_values(array_filter([
                $this->jsonLdSchema($review, $url),
                $this->videoSchema($review),
            ])),
            'bodyView' => isset($review['document']) ? ReviewPage::BODY : 'market-reviews.'.$review['month'],
            'bodyData' => isset($review['document'])
                ? app(ReviewPage::class)->body($review['document'], RenderContext::forPublic())
                : [],
        ])->layout('layouts.app', [
            'title' => ReviewPage::title($review).' | Voltikka',
            'metaDescription' => $review['description'],
            // Both URLs are self-canonical (user decision 2026-11-06).
            'canonical' => $url,
            'ogArt' => 'article-fox-fireside',
        ]);
    }

    /**
     * VideoObject for the review video, only when the video is on YouTube (id and upload date).
     *
     * @param  array<string, mixed>  $review
     * @return array<string, mixed>|null
     */
    private function videoSchema(array $review): ?array
    {
        $video = $review['video'] ?? null;
        if (empty($video['youtube_id']) || empty($video['uploaded_on'])) {
            return null;
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'VideoObject',
            'name' => $video['title'] ?? ReviewPage::title($review),
            'description' => $review['description'],
            'thumbnailUrl' => config('app.url').$video['poster'],
            'uploadDate' => $video['uploaded_on'],
            'duration' => $video['duration'],
            'embedUrl' => 'https://www.youtube-nocookie.com/embed/'.$video['youtube_id'],
            'publisher' => ['@type' => 'Organization', 'name' => 'Voltikka', 'url' => config('app.url')],
        ];
    }

    /**
     * @param  array<string, mixed>  $review
     * @return array<string, mixed>
     */
    private function jsonLdSchema(array $review, string $url): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => ReviewPage::title($review),
            'description' => $review['description'],
            'author' => AboutPage::maintainerSchema(),
            'publisher' => [
                '@type' => 'Organization',
                'name' => 'Voltikka',
                'url' => config('app.url'),
            ],
            'datePublished' => $review['published_on'],
            ...isset($review['corrected_on']) ? ['dateModified' => $review['corrected_on']] : [],
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $url],
        ];
    }
}
