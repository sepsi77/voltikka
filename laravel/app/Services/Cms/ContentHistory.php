<?php

namespace App\Services\Cms;

use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsEvent;
use App\Models\Cms\CmsRevision;

/** Saves and publication events of one content in the order they happened. */
final class ContentHistory
{
    /** @return list<array<string, mixed>> the oldest first */
    public function entries(CmsContent $content): array
    {
        // The rows without the documents: a long history of large documents would not fit in memory.
        $revisions = $content->exists
            ? $content->revisions()->with('restoredFrom:id,number')
                ->get(['id', 'content_id', 'number', 'version', 'kind', 'restored_from_id', 'actor', 'created_at'])
            : $content->revisions;
        $content->events->loadMissing('revision:id,number');

        $saves = $revisions->map(fn (CmsRevision $revision) => [
            'version' => $revision->version,
            'type' => $revision->kind,
            'revision' => $revision->number,
            'restored_from' => $revision->restoredFrom?->number,
            'actor' => $revision->actor,
            'at' => $revision->created_at->toIso8601ZuluString(),
        ]);
        $events = $content->events->map(fn (CmsEvent $event) => [
            'version' => $event->version,
            'type' => $event->event,
            'revision' => $event->revision->number,
            'details' => $event->details,
            'actor' => $event->actor,
            'at' => $event->created_at->toIso8601ZuluString(),
        ]);

        // The version orders them, not the time: a publish can follow its save in the same second.
        // The sort is stable, so with one version a save stays before the event about it.
        return $saves->toBase()->concat($events)->sortBy('version')->values()->all();
    }
}
