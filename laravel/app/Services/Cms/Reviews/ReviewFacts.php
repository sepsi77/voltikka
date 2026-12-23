<?php

namespace App\Services\Cms\Reviews;

use App\Services\Cms\Rendering\RenderContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** A review document in the form of an edition of config/market_reviews.php, which every reader knows. */
final class ReviewFacts
{
    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed> the keys of an edition, and `document` for its page
     */
    public static function of(array $document): array
    {
        $month = CarbonImmutable::createFromFormat('!Y-m', $document['month'])->locale('fi');

        return [
            'label' => Str::ucfirst($month->monthName).' '.$month->year,
            'title' => $document['title'],
            'lead' => $document['lead'],
            'description' => $document['seo_description'],
            'teaser' => $document['teaser'],
            'published_on' => $document['published_on'],
            'next_on' => $document['next_on'] ?? null,
            'corrected_on' => $document['corrections'] === [] ? null : max(array_column($document['corrections'], 'date')),
            'draft' => false,
            'document' => $document,
        ];
    }

    /**
     * The first video of a review stands above its text and on the home page.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>|null
     */
    public static function video(array $document, RenderContext $context): ?array
    {
        $video = array_find($document['blocks'], fn (array $block) => $block['type'] === 'video');

        return $video === null ? null : $context->video($video);
    }
}
