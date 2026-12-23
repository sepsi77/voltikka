<?php

namespace App\Services\Cms\Actions;

use App\Models\Cms\CmsEvent;
use App\Services\Cms\Actor;
use App\Services\Cms\ContentWriter;
use App\Services\Cms\Publication\ImpactCalculator;

/** Takes a content offline. Its paths stay its own and answer 404 until it is public again. */
final class UnpublishContent
{
    public function __construct(
        private readonly ContentWriter $writer,
        private readonly ImpactCalculator $impacts,
    ) {}

    /** @param  string  $impactDigest  the digest of the cms:impact result that the caller acknowledges */
    public function handle(string $id, int $expectedVersion, string $impactDigest, Actor $actor): PublicationResult
    {
        return $this->writer->locked(function () use ($id, $expectedVersion, $impactDigest, $actor) {
            $content = $this->writer->forUpdate($id, $expectedVersion);
            $impact = $this->impacts->unpublish($id);
            $impact->assertCanProceed($impactDigest);

            $revision = $content->publishedRevision;
            $content->publishedRevision()->dissociate();
            $content->fill(['published_at' => null]);
            $this->writer->recordEvent($content, $revision, CmsEvent::UNPUBLISHED, $actor, ['path' => $impact->changes[0]['old_path']]);
            $this->writer->raiseTreeVersion();

            return new PublicationResult($content, null, $impact);
        });
    }
}
