<?php

namespace App\Services\Cms;

use App\Models\Cms\CmsContent;
use Illuminate\Support\Collection;

/**
 * Finds contents by their working revision. It reads every document in PHP, because bundled content
 * has no rows; the CMS holds tens of contents, not thousands.
 */
final class ContentSearch
{
    /** Keys whose values are identifiers or fixed words, not text that a person searches for. */
    private const NOT_TEXT = ['id', 'type', 'style', 'tone', 'art', 'widget', 'live', 'bucket', 'anchor'];

    public function __construct(private readonly ContentRepository $contents) {}

    /** @return Collection<int, CmsContent> the last changed first */
    public function find(?string $type = null, ?string $state = null, ?string $query = null): Collection
    {
        return $this->contents->all($type)
            ->filter(fn (CmsContent $content) => ($state === null || $content->state() === $state)
                && ($query === null || $this->contains($content->workingRevision->document, $query)))
            ->sortBy([['updated_at', 'desc'], ['id', 'asc']])
            ->values();
    }

    /** @param  array<int|string, mixed>  $values */
    private function contains(array $values, string $query): bool
    {
        foreach ($values as $key => $value) {
            if (in_array($key, self::NOT_TEXT, true)) {
                continue;
            }
            if (is_array($value) ? $this->contains($value, $query) : is_string($value) && mb_stripos($value, $query) !== false) {
                return true;
            }
        }

        return false;
    }
}
