<?php

namespace App\Services\Cms\Actions;

use App\Models\Cms\CmsRevision;
use App\Services\Cms\Actor;
use App\Services\Cms\ContentWriter;
use App\Services\Cms\Documents\DocumentValidator;

/** Saves a complete document as the new working revision. Published state and paths do not change. */
final class SaveContent
{
    public function __construct(
        private readonly ContentWriter $writer,
        private readonly DocumentValidator $documents,
    ) {}

    public function handle(string $id, mixed $document, int $expectedVersion, Actor $actor): WriteResult
    {
        return $this->writer->locked(function () use ($id, $document, $expectedVersion, $actor) {
            $content = $this->writer->forUpdate($id, $expectedVersion);
            $document = $this->documents->validate($content->type, $document);

            return new WriteResult($content, $this->writer->addRevision(
                $content, CmsRevision::KIND_SAVE, $document, $actor,
            ));
        });
    }
}
