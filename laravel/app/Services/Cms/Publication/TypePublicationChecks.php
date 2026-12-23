<?php

namespace App\Services\Cms\Publication;

use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsEvent;
use App\Models\Cms\CmsReviewBundle;

/**
 * The one place for publication checks that belong to one content type. The checks that every type
 * shares (valid document, public categories, free paths) are in ImpactCalculator.
 */
final class TypePublicationChecks
{
    /**
     * @param  CmsContent  $content  its publishedRevision is the edition that is public now, if any
     * @param  array<string, mixed>  $document  the validated candidate
     * @return list<Finding> blockers
     */
    public function blockers(CmsContent $content, array $document): array
    {
        return match ($content->type) {
            CmsContent::TYPE_REVIEW => $this->review($content, $document),
            default => [],
        };
    }

    /**
     * A published review is a frozen record: it keeps its month and its correction notes, and other
     * data than readers saw last, also before an unpublish, needs one more note.
     *
     * @param  array<string, mixed>  $document
     * @return list<Finding>
     */
    private function review(CmsContent $content, array $document): array
    {
        $month = $document['month'];
        $bundle = isset($document['bundle_id']) ? CmsReviewBundle::query()->find($document['bundle_id'], ['id', 'month']) : null;
        $last = $content->events->last(fn (CmsEvent $event) => $event->event === CmsEvent::PUBLISHED)?->revision->document;
        $published = $last['corrections'] ?? [];
        $notes = $document['corrections'] ?? [];
        $new = array_filter($notes, fn (array $note) => ! in_array($note, $published, true));

        return array_values(array_filter([
            // Reviews that ship with the code have no cms_paths row, so the path check cannot see them.
            array_key_exists($month, (array) config('market_reviews.editions'))
                ? new Finding(Finding::PATH_TAKEN, "The review of {$month} is already part of the site.", 'month') : null,
            $last !== null && $last['month'] !== $month
                ? new Finding('month_fixed', "This review was published for {$last['month']}. Another month needs its own review.", 'month') : null,
            match (true) {
                $bundle === null => new Finding('bundle_missing', 'A review needs its data. Import it with cms:review-import and set bundle_id.', 'bundle_id'),
                $bundle->month !== $month => new Finding('bundle_month', "The bundle holds the data of {$bundle->month}, not of {$month}.", 'bundle_id'),
                default => null,
            },
            // By value, not by number: readers saw these words.
            array_slice($notes, 0, count($published)) !== $published
                ? new Finding('correction_removed', 'The published correction notes stay as they are and come first, in the same order. Add a new note after them.', 'corrections') : null,
            // The same files always have the same bundle id.
            $last !== null && ($last['bundle_id'] ?? null) !== $bundle?->id && $new === []
                ? new Finding('correction_missing', 'The data differs from the last published data. Add a dated entry to corrections that tells the reader what changed.', 'corrections') : null,
        ]));
    }
}
