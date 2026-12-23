<?php

namespace App\Services\Cms\Actions;

use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsRevision;

final readonly class WriteResult
{
    public function __construct(
        public CmsContent $content,
        public CmsRevision $revision,
        /** True when an earlier create with the same request id already made this revision. */
        public bool $repeated = false,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->content->id,
            'type' => $this->content->type,
            // The version that this write produced, also for a repeated create: a later change by
            // somebody else must still stop the caller's next save.
            'version' => $this->revision->version,
            'revision' => $this->revision->number,
            'repeated' => $this->repeated,
        ];
    }
}
