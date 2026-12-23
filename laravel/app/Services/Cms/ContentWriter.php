<?php

namespace App\Services\Cms;

use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsEvent;
use App\Models\Cms\CmsRevision;
use App\Services\Cms\Media\AssetReferences;
use Closure;
use Illuminate\Support\Facades\DB;

/** The shared parts of every CMS action: the one lock, the version check and the new revision. */
final class ContentWriter
{
    private const STATE_ID = 1;

    public function __construct(private readonly ContentRepository $contents) {}

    /**
     * Runs one mutation in a transaction whose first statement locks the cms_state row.
     *
     * The insert stays outside the transaction: on MySQL an ignored duplicate insert takes a shared
     * lock, and two writers that both upgrade it deadlock. The lock comes before any other read,
     * so that the snapshot of the transaction starts after the previous writer committed.
     *
     * @template T
     *
     * @param  Closure(): T  $mutation
     * @return T
     */
    public function locked(Closure $mutation): mixed
    {
        if (! DB::table('cms_state')->where('id', self::STATE_ID)->exists()) {
            DB::table('cms_state')->insertOrIgnore(['id' => self::STATE_ID, 'tree_version' => 0]);
        }

        return DB::transaction(function () use ($mutation) {
            DB::table('cms_state')->where('id', self::STATE_ID)->lockForUpdate()->first();

            return $mutation();
        });
    }

    /**
     * Runs an operation in full, with its mutations, and takes everything back.
     *
     * The lock comes first for the same reason as in locked(). The missing state row of an empty
     * database is then inserted inside the transaction, so also that row goes.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    public function dryRun(Closure $operation): mixed
    {
        DB::beginTransaction();
        try {
            DB::table('cms_state')->where('id', self::STATE_ID)->lockForUpdate()->first();

            return $operation();
        } finally {
            DB::rollBack();
        }
    }

    /**
     * The stored content for a mutation; call it inside locked(). Bundled content gets its rows here.
     *
     * @throws CmsException not_found, version_conflict
     */
    public function forUpdate(string $id, int $expectedVersion): CmsContent
    {
        $content = $this->contents->findOrFail($id);
        if ($content->version !== $expectedVersion) {
            throw CmsException::versionConflict($expectedVersion, $content->version);
        }

        return $content->exists ? $content : $this->materialize($content);
    }

    /**
     * Appends a revision, makes it the working revision and raises the content version.
     *
     * @param  array<string, mixed>  $document  a document that DocumentValidator returned
     */
    public function addRevision(
        CmsContent $content,
        string $kind,
        array $document,
        Actor $actor,
        ?CmsRevision $restoredFrom = null,
        ?string $requestId = null,
        ?string $requestDigest = null,
    ): CmsRevision {
        $content->version++;
        $revision = CmsRevision::query()->create([
            'content_id' => $content->id,
            'number' => 1 + (int) $content->revisions()->max('number'),
            'version' => $content->version,
            'kind' => $kind,
            'document' => $document,
            'restored_from_id' => $restoredFrom?->id,
            'request_id' => $requestId,
            'request_digest' => $requestDigest,
            'actor' => $actor->toArray(),
        ]);
        $this->storeAssetReferences($revision);
        $content->workingRevision()->associate($revision)->save();

        return $revision;
    }

    /** Makes a path the current one. The former current path stays as an alias; an own alias is used again. */
    public function setPath(CmsContent $content, string $path): void
    {
        $content->paths()->where('is_current', true)->where('path', '!=', $path)->update(['is_current' => false]);
        // Scoped to this content: a path of another content fails on the unique index and rolls back.
        $content->paths()->updateOrCreate(['path' => $path], ['is_current' => true]);
        $content->unsetRelation('paths');
    }

    /**
     * Saves the content with a raised version and appends the publication event of that version.
     *
     * @param  array<string, mixed>  $details
     */
    public function recordEvent(CmsContent $content, CmsRevision $revision, string $event, Actor $actor, array $details): void
    {
        $content->version++;
        $content->save();
        CmsEvent::query()->create([
            'content_id' => $content->id,
            'revision_id' => $revision->id,
            'version' => $content->version,
            'event' => $event,
            'actor' => $actor->toArray(),
            'details' => $details,
        ]);
        $content->unsetRelation('events');
    }

    /** Every publish and unpublish raises it once: the cached sitemap compares it (SitemapController). */
    public function raiseTreeVersion(): void
    {
        DB::table('cms_state')->where('id', self::STATE_ID)->increment('tree_version');
    }

    /** 0 before the first CMS mutation. */
    public function treeVersion(): int
    {
        return (int) DB::table('cms_state')->where('id', self::STATE_ID)->value('tree_version');
    }

    private function materialize(CmsContent $content): CmsContent
    {
        foreach ($content->paths as $path) {
            $owner = $this->contents->pathOwner($path->path);
            if ($owner !== $content->id) {
                throw new CmsException(CmsError::PathConflict, "Path {$path->path} belongs to \"{$owner}\".");
            }
        }

        // The content row comes first (foreign key), so it gets its revision ids in a second write.
        $revision = $content->workingRevision;
        $row = $content->withoutRelations();
        $row->timestamps = false;
        $row->save();
        $revision->save();
        $this->storeAssetReferences($revision);
        $row->fill(['working_revision_id' => $revision->id, 'published_revision_id' => $revision->id])->save();
        foreach ($content->events as $event) {
            $event->withoutRelations()->fill(['revision_id' => $revision->id])->save();
        }
        $content->paths->each->save();

        return CmsContent::query()->findOrFail($content->id);
    }

    /** The public media route reads these rows, so every stored revision needs them. */
    private function storeAssetReferences(CmsRevision $revision): void
    {
        DB::table('cms_revision_assets')->insert(array_map(
            fn (string $assetId) => ['revision_id' => $revision->id, 'asset_id' => $assetId],
            AssetReferences::in($revision->document),
        ));
    }
}
