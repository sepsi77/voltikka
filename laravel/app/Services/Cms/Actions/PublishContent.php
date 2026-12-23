<?php

namespace App\Services\Cms\Actions;

use App\Models\Cms\CmsEvent;
use App\Services\Cms\Actor;
use App\Services\Cms\ContentRepository;
use App\Services\Cms\ContentWriter;
use App\Services\Cms\Publication\ImpactCalculator;

/**
 * Makes one revision public. The same operation covers a first publication, a correction, a restored
 * revision and a move: the paths follow from the document. Contents below a moved category get their
 * new path and an event, but no revision.
 */
final class PublishContent
{
    public function __construct(
        private readonly ContentWriter $writer,
        private readonly ContentRepository $contents,
        private readonly ImpactCalculator $impacts,
    ) {}

    /**
     * @param  string  $impactDigest  the digest of the cms:impact result that the caller acknowledges
     * @param  int|string  $revision  a revision number, "working" or "published"
     */
    public function handle(string $id, int $expectedVersion, string $impactDigest, Actor $actor, int|string $revision = 'working'): PublicationResult
    {
        return $this->writer->locked(function () use ($id, $expectedVersion, $impactDigest, $actor, $revision) {
            $content = $this->writer->forUpdate($id, $expectedVersion);
            $impact = $this->impacts->publish($id, $revision);
            $impact->assertCanProceed($impactDigest);

            [$own, $moves] = [$impact->changes[0], array_slice($impact->changes, 1)];
            $candidate = $this->contents->revision($content, $impact->revision);
            $now = now();
            $content->publishedRevision()->associate($candidate);
            $content->fill(['published_at' => $now, 'first_published_at' => $content->first_published_at ?? $now]);
            $this->writer->setPath($content, $own['new_path']);
            $this->writer->recordEvent($content, $candidate, CmsEvent::PUBLISHED, $actor, [
                'path' => $own['new_path'], 'old_path' => $own['old_path'], 'moved_ids' => array_column($moves, 'id'),
            ]);
            foreach ($moves as $move) {
                $moved = $this->writer->forUpdate($move['id'], $move['version']);
                $this->writer->setPath($moved, $move['new_path']);
                $this->writer->recordEvent($moved, $moved->publishedRevision, CmsEvent::MOVED, $actor, [
                    'path' => $move['new_path'], 'old_path' => $move['old_path'], 'moved_with' => $id,
                ]);
            }
            $this->writer->raiseTreeVersion();

            return new PublicationResult($content, $own['new_path'], $impact);
        });
    }
}
