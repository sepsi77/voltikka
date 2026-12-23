<?php

namespace App\Services\Cms\Actions;

use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsRevision;
use App\Services\Cms\Actor;
use App\Services\Cms\CmsException;
use App\Services\Cms\ContentWriter;
use App\Services\Cms\Documents\DocumentValidator;
use Illuminate\Support\Str;

/** Creates a private draft with its first revision. */
final class CreateContent
{
    public function __construct(
        private readonly ContentWriter $writer,
        private readonly DocumentValidator $documents,
    ) {}

    /** @param  string|null  $requestId  makes a retry return the first result instead of a second draft */
    public function handle(string $type, mixed $document, Actor $actor, ?string $requestId = null): WriteResult
    {
        return $this->writer->locked(function () use ($type, $document, $actor, $requestId) {
            $document = $this->documents->validate($type, $document);
            $first = $requestId === null ? null : CmsRevision::query()->where('request_id', $requestId)->first();
            if ($first !== null) {
                if ($first->content->type !== $type || $first->document !== $document) {
                    throw CmsException::invalid(
                        ['request_id' => 'Was already used to create another document.'],
                        'The request is not valid.',
                    );
                }

                return new WriteResult($first->content, $first, repeated: true);
            }

            // Lowercase, because references and managed links take lowercase ids only.
            $content = CmsContent::query()->create(['id' => strtolower((string) Str::ulid()), 'type' => $type, 'version' => 0]);

            return new WriteResult($content, $this->writer->addRevision(
                $content, CmsRevision::KIND_SAVE, $document, $actor, requestId: $requestId,
            ));
        });
    }
}
