<?php

namespace App\Services\Cms\Reviews;

use App\Models\Cms\CmsContent;
use App\Services\Cms\ContentRepository;

/** The published CMS reviews, read once for a request. App\Support\MarketReviews merges them with the older editions. */
final class PublishedReviews
{
    /** @var array<string, array<string, mixed>>|null */
    private ?array $reviews = null;

    public function __construct(private readonly ContentRepository $contents) {}

    /** @return array<string, array<string, mixed>> month => ReviewFacts::of() */
    public function all(): array
    {
        return $this->reviews ??= $this->contents->published(CmsContent::TYPE_REVIEW)
            ->map(fn (CmsContent $content) => $content->publishedRevision->document)
            ->mapWithKeys(fn (array $document) => [$document['month'] => ReviewFacts::of($document)])
            ->all();
    }
}
