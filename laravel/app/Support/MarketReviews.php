<?php

namespace App\Support;

use App\Services\Cms\Rendering\RenderContext;
use App\Services\Cms\Reviews\PublishedReviews;
use App\Services\Cms\Reviews\ReviewFacts;
use Illuminate\Support\Carbon;

/**
 * The monthly market reviews: the editions in config/market_reviews.php and the published reviews of
 * the CMS, which also have their `document`. Every reader (page, CSV, home page, menu, sitemap)
 * comes here. A month in config wins, and the CMS refuses to publish it (TypePublicationChecks).
 *
 * URL rules (user decision 2026-11-06): /markkinakatsaus always shows the latest visible review
 * and /markkinakatsaus/YYYY-MM shows one review. Both URLs are self-canonical. A draft is
 * visible only when market_reviews.show_drafts is on; published() never contains a draft, so
 * the sitemap cannot list one. A CMS draft has only its private preview.
 */
final class MarketReviews
{
    /**
     * Visible reviews, newest first. Those of the CMS come without `video`.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function visible(): array
    {
        $showDrafts = (bool) config('market_reviews.show_drafts');

        return array_filter(self::all(), fn (array $review) => $showDrafts || ! $review['draft']);
    }

    /**
     * Published (non-draft) reviews, newest first.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function published(): array
    {
        return array_filter(self::all(), fn (array $review) => ! $review['draft']);
    }

    /** @return array<string, mixed>|null */
    public static function find(string $month): ?array
    {
        return self::withVideo(self::visible()[$month] ?? null);
    }

    /** @return array<string, mixed>|null */
    public static function latest(): ?array
    {
        return self::withVideo(array_first(self::visible()));
    }

    /** For the menu of every page: a public edition in config answers it without the database. */
    public static function exist(): bool
    {
        return array_any((array) config('market_reviews.editions'), fn (array $review) => ! ($review['draft'] ?? true))
            || self::visible() !== [];
    }

    public static function csvPath(string $month): string
    {
        return resource_path("market-reviews/{$month}/luvut.csv");
    }

    /**
     * Frozen data of one chart (resources/market-reviews/<month>/<name>.json). The page draws it
     * with the site's interactive chart scripts and also renders it as a data table.
     *
     * @return array<string, mixed>
     */
    public static function chartData(string $month, string $name): array
    {
        return json_decode((string) file_get_contents(resource_path("market-reviews/{$month}/{$name}.json")), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $review  an edition of the config file or ReviewFacts::of()
     * @return array<string, mixed>
     */
    public static function edition(string $month, array $review): array
    {
        return [
            ...$review,
            'month' => $month,
            'draft' => (bool) ($review['draft'] ?? true),
            'published_label' => Carbon::parse($review['published_on'])->format('j.n.Y'),
            'next_label' => isset($review['next_on']) ? Carbon::parse($review['next_on'])->format('j.n.Y') : null,
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function all(): array
    {
        $reviews = [];
        foreach ((array) config('market_reviews.editions', []) + app(PublishedReviews::class)->all() as $month => $review) {
            $reviews[$month] = self::edition($month, $review);
        }
        krsort($reviews);

        return $reviews;
    }

    /**
     * The poster of a CMS video needs the media library, so a list of reviews does not have it.
     *
     * @param  array<string, mixed>|null  $review
     * @return array<string, mixed>|null
     */
    private static function withVideo(?array $review): ?array
    {
        return isset($review['document'])
            ? ['video' => ReviewFacts::video($review['document'], RenderContext::forPublic())] + $review
            : $review;
    }
}
