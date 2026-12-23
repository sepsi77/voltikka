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
        $rows = CmsContent::query()
            ->with(['workingRevision', 'publishedRevision', 'paths'])
            ->when($type !== null, fn ($query) => $query->where('type', $type))
            ->get()
            ->toBase();

        return $rows->concat($this->bundledWithout($rows, $this->bundledIds($type)));
    }

    /**
     * Only what is public, without the working revisions.
     *
     * @return Collection<int, CmsContent> by id
     */
    public function published(?string $type = null): Collection
    {
        $ids = $this->bundledIds($type);
        // Also the unpublished rows of bundled content: they say that its file is out of use.
        $rows = CmsContent::query()
            ->with(['publishedRevision', 'paths'])
            ->where(fn ($query) => $query->whereNotNull('published_revision_id')->orWhereIn('id', $ids))
            ->when($type !== null, fn ($query) => $query->where('type', $type))
            ->get()
            ->toBase();

        return $rows->whereNotNull('published_revision_id')
            ->concat($this->bundledWithout($rows, $ids))
            ->sortBy('id')->values();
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
        $bundledOwner = $this->bundled->paths()[$path] ?? null;
        // A stored content owns only its stored paths. It is read before the paths: a content that gets
        // its rows in between then still owns the path.
        $stored = $bundledOwner !== null && CmsContent::query()->whereKey($bundledOwner)->exists();

        return CmsPath::query()->where('path', $path)->value('content_id') ?? ($stored ? null : $bundledOwner);
    }

    /** @return list<string> */
    private function bundledIds(?string $type): array
    {
        return array_keys($type === null ? $this->bundled->types() : array_intersect($this->bundled->types(), [$type]));
    }

    /**
     * One read of the rows must decide both what is stored and what comes from a file. With two reads,
     * a first write between them shows a content in neither state or brings its file back.
     *
     * @param  Collection<int, CmsContent>  $rows  every stored content of $ids
     * @param  list<string>  $ids
     * @return Collection<int, CmsContent>
     */
    private function bundledWithout(Collection $rows, array $ids): Collection
    {
        return collect($ids)->diff($rows->pluck('id'))->map(fn (string $id) => $this->bundled->find($id))->values();
    }
}
