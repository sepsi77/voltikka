<?php

namespace App\Services\Cms;

use App\Models\Cms\CmsContent;
use App\Services\Cms\Publication\PublishedTree;

/**
 * The sitemap entries of public articles and categories, each once at its current path. Reviews are
 * not here: SitemapService lists them through App\Support\MarketReviews.
 */
final class CmsSitemap
{
    public function __construct(private readonly ContentRepository $contents) {}

    /** @return list<array{loc: string, lastmod: string, changefreq: string, priority: float}> */
    public function urls(): array
    {
        $baseUrl = config('app.url');
        $pages = $this->contents->published()->where('type', '!=', CmsContent::TYPE_REVIEW);
        if ($pages->isEmpty()) {
            return [];
        }
        // The publication or a later review, so that it changes only when the page does.
        $lastmod = fn (CmsContent $content) => max(
            $content->published_at->clone()->setTimezone('Europe/Helsinki')->toDateString(),
            $content->publishedRevision->document['reviewed_on'] ?? '',
        );

        return [
            [
                'loc' => $baseUrl.PublishedTree::ROOT,
                'lastmod' => $pages->map($lastmod)->max(),
                'changefreq' => 'weekly',
                'priority' => 0.6,
            ],
            ...$pages->map(fn (CmsContent $content) => [
                'loc' => $baseUrl.$content->currentPath(),
                'lastmod' => $lastmod($content),
                'changefreq' => $content->type === CmsContent::TYPE_CATEGORY ? 'weekly' : 'monthly',
                'priority' => $content->type === CmsContent::TYPE_CATEGORY ? 0.6 : 0.7,
            ])->values(),
        ];
    }
}
