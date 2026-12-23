<?php

namespace App\Services\Cms\Actions;

use App\Models\Cms\CmsContent;
use App\Services\Cms\Publication\Impact;

final readonly class PublicationResult
{
    public function __construct(
        public CmsContent $content,
        /** The public path, or null after an unpublish. */
        public ?string $path,
        public Impact $impact,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $impact = $this->impact->toArray();

        return [
            'id' => $this->content->id,
            'type' => $this->content->type,
            'state' => $this->content->state(),
            'version' => $this->content->version,
            'revision' => $this->impact->revision,
            'path' => $this->path,
            'url' => $this->path === null ? null : config('app.url').$this->path,
            // As acknowledged: each `version` is the one before this operation.
            'changes' => $impact['changes'],
            'notices' => $impact['notices'],
        ];
    }
}
