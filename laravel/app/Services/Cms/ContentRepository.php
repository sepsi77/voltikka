<?php

namespace App\Services\Cms;

use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsPath;
use App\Models\Cms\CmsRevision;
use Illuminate\Support\Collection;

/**
 * Every CMS reader goes through here. It merges database rows over bundled content: a content with
 * a row never falls back to its bundled file, so unpublishing cannot bring old content back.
 */
final class ContentRepository
{
    public function __construct(private readonly BundledContent $bundled) {}

    public function find(string $id): ?CmsContent
    {
        return CmsContent::query()->find($id) ?? $this->bundled->find($id);
    }

    public function findOrFail(string $id): CmsContent
    {
        return $this->find($id) ?? throw CmsException::notFound("Content \"{$id}\"");
    }

    /** @return Collection<int, CmsContent> */
    public function all(?string $type = null): Collection
    {
        $bundled = $this->bundledWithoutRow($type);
        $rows = CmsContent::query()
            ->with(['workingRevision', 'publishedRevision', 'paths'])
            ->when($type !== null, fn ($query) => $query->where('type', $type))
            ->get()
            ->toBase();

        return $rows->concat($bundled)->unique('id')->values();
    }

    /**
     * Only what is public, without the working revisions.
     *
     * @return Collection<int, CmsContent> by id
     */
    public function published(?string $type = null): Collection
    {
        $bundled = $this->bundledWithoutRow($type);
        $rows = CmsContent::query()
            ->with(['publishedRevision', 'paths'])
            ->whereNotNull('published_revision_id')
            ->when($type !== null, fn ($query) => $query->where('type', $type))
            ->get()
            ->toBase();

        return $rows->concat($bundled)->unique('id')->sortBy('id')->values();
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, string> id => current path, only the public ones
     */
    public function publicPaths(array $ids): array
    {
        $rows = CmsContent::query()->with('paths')->findMany($ids)->keyBy('id');
        $paths = [];
        foreach ($ids as $id) {
            $content = $rows[$id] ?? $this->bundled->find($id);
            // A bundled content has its revision as a relation, not as a column.
            if ($content !== null && (! $content->exists || $content->published_revision_id !== null)) {
                $paths[$id] = $content->currentPath();
            }
        }

        return $paths;
    }

    public function typeOf(string $id): ?string
    {
        return CmsContent::query()->whereKey($id)->value('type') ?? $this->bundled->types()[$id] ?? null;
    }

    /** @param  int|string  $reference  a revision number, "working" or "published" */
    public function revision(CmsContent $content, int|string $reference): CmsRevision
    {
        $revision = match (true) {
            $reference === 'working' => $content->workingRevision,
            $reference === 'published' => $content->publishedRevision,
            $content->exists => $content->revisions()->where('number', $reference)->first(),
            default => $content->revisions->firstWhere('number', $reference),
        };

        return $revision ?? throw CmsException::notFound("Revision \"{$reference}\" of \"{$content->id}\"");
    }

    /** The content that owns a current or former path, also when it is bundled or unpublished. */
    public function pathOwner(string $path): ?string
    {
        $owner = CmsPath::query()->where('path', $path)->value('content_id');
        if ($owner !== null) {
            return $owner;
        }
        $bundledOwner = $this->bundled->paths()[$path] ?? null;

        // A stored content owns only its stored paths.
        return $bundledOwner !== null && CmsContent::query()->whereKey($bundledOwner)->exists() ? null : $bundledOwner;
    }

    /**
     * Read it before the rows: a content that gets its row in between is then in both, and the row wins.
     *
     * @return Collection<int, CmsContent>
     */
    private function bundledWithoutRow(?string $type): Collection
    {
        $ids = collect($this->bundled->types())
            ->filter(fn (string $bundledType) => $type === null || $bundledType === $type)
            ->keys();
        $stored = $ids->isEmpty() ? collect() : CmsContent::query()->whereKey($ids->all())->pluck('id');

        return $ids->diff($stored)->map(fn (string $id) => $this->bundled->find($id))->values();
    }
}
