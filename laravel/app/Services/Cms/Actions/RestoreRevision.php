<?php

namespace App\Services\Cms\Actions;

use App\Models\Cms\CmsRevision;
use App\Services\Cms\Actor;
use App\Services\Cms\ContentRepository;
use App\Services\Cms\ContentWriter;
use App\Services\Cms\Documents\DocumentValidator;

/**
 * Copies an earlier revision to a new working revision. Published state and paths do not change:
 * the restored draft becomes public only through a normal publication. The document must pass the
 * current validation, because the schema or a referenced content can have changed since the save.
 */
final class RestoreRevision
{
    public function __construct(
        private readonly ContentWriter $writer,
        private readonly ContentRepository $contents,
        private readonly DocumentValidator $documents,
    ) {}

    public function handle(string $id, int|string $revision, int $expectedVersion, Actor $actor): WriteResult
    {
        return $this->writer->locked(function () use ($id, $revision, $expectedVersion, $actor) {
            $content = $this->writer->forUpdate($id, $expectedVersion);
            $source = $this->contents->revision($content, $revision);
            $document = $this->documents->validate($content->type, $source->document);

            return new WriteResult($content, $this->writer->addRevision(
                $content, CmsRevision::KIND_RESTORE, $document, $actor, restoredFrom: $source,
            ));
        });
    }
}
