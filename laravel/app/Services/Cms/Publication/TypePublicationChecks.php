<?php

namespace App\Services\Cms\Publication;

use App\Models\Cms\CmsContent;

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
            CmsContent::TYPE_REVIEW => $this->review($document),
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $document
     * @return list<Finding>
     */
    private function review(array $document): array
    {
        // Reviews that ship with the code have no cms_paths row, so the path check cannot see them.
        return array_key_exists($document['month'], (array) config('market_reviews.editions'))
            ? [new Finding(Finding::PATH_TAKEN, "The review of {$document['month']} is already part of the site.", 'month')]
            : [];
    }
}
