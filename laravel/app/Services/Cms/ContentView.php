<?php

namespace App\Services\Cms;

use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsRevision;

/** The array forms of a content that the CLI returns. */
final class ContentView
{
    /** @return array<string, mixed> */
    public static function summary(CmsContent $content): array
    {
        $document = $content->workingRevision->document;

        return [
            'id' => $content->id,
            'type' => $content->type,
            'state' => $content->state(),
            'has_unpublished_changes' => $content->hasUnpublishedChanges(),
            'version' => $content->version,
            'title' => $document['title'],
            // A review has no slug; its month is its address.
            ...array_intersect_key($document, ['slug' => true, 'month' => true]),
            'path' => $content->currentPath(),
            'working_revision' => $content->workingRevision->number,
            'published_revision' => $content->publishedRevision?->number,
            'first_published_at' => $content->first_published_at?->toIso8601ZuluString(),
            'published_at' => $content->published_at?->toIso8601ZuluString(),
            'updated_at' => $content->updated_at->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(CmsContent $content, CmsRevision $revision): array
    {
        return self::summary($content) + [
            'fixed_path' => $content->fixed_path,
            'aliases' => $content->paths->where('is_current', false)->pluck('path')->values()->all(),
            'revision' => self::revision($revision),
            'document' => $revision->document,
        ];
    }

    /** @return array<string, mixed> */
    public static function revision(CmsRevision $revision): array
    {
        return [
            'number' => $revision->number,
            'kind' => $revision->kind,
            'restored_from' => $revision->restoredFrom?->number,
            'actor' => $revision->actor,
            'created_at' => $revision->created_at->toIso8601ZuluString(),
        ];
    }
}
