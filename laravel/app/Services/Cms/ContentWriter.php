<?php

namespace App\Services\Cms;

use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsRevision;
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
            'actor' => $actor->toArray(),
        ]);
        $content->workingRevision()->associate($revision)->save();

        return $revision;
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
        $row->fill(['working_revision_id' => $revision->id, 'published_revision_id' => $revision->id])->save();
        foreach ($content->events as $event) {
            $event->withoutRelations()->fill(['revision_id' => $revision->id])->save();
        }
        $content->paths->each->save();

        return CmsContent::query()->findOrFail($content->id);
    }
}
