<?php

namespace App\Services\Cms\References;

use App\Models\Cms\CmsContent;
use App\Services\Cms\ContentRepository;

/** Categories, featured articles and cms: links. A draft target is valid; publication decides what is public. */
final class ContentReferenceChecker implements ReferenceChecker
{
    public function __construct(private readonly ContentRepository $contents) {}

    public function kinds(): array
    {
        return ['content', CmsContent::TYPE_ARTICLE, CmsContent::TYPE_CATEGORY];
    }

    public function problem(string $kind, string $id): ?string
    {
        $type = $this->contents->typeOf($id);

        return match (true) {
            $type === null => "No content has the id \"{$id}\".",
            $kind !== 'content' && $type !== $kind => "\"{$id}\" is not a {$kind} but a {$type}.",
            default => null,
        };
    }
}
