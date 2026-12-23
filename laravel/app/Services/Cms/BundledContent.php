<?php

namespace App\Services\Cms;

use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsEvent;
use App\Models\Cms\CmsPath;
use App\Models\Cms\CmsRevision;
use App\Services\Cms\Documents\Field;
use Illuminate\Support\Carbon;
use RuntimeException;
use Throwable;

/**
 * Initial content that ships with the code (config cms.bundled_path). Each file is
 * `{id, type, fixed_path?, paths: {current, aliases[]?}, published_at, document}` and counts as
 * published: version 1, revision 1. Read it through ContentRepository, where a database row wins.
 */
final class BundledContent
{
    private ?string $loadedPath = null;

    /** @var array<string, array<string, mixed>> */
    private array $entries = [];

    /** @return array<string, string> content id => type */
    public function types(): array
    {
        return array_map(fn (array $entry) => $entry['type'], $this->entries());
    }

    /** @return array<string, string> path => content id, current paths and aliases */
    public function paths(): array
    {
        $paths = [];
        foreach ($this->entries() as $id => $entry) {
            foreach ([$entry['paths']['current'], ...($entry['paths']['aliases'] ?? [])] as $path) {
                $paths[$path] = $id;
            }
        }

        return $paths;
    }

    /**
     * New unsaved models with every relation set. ContentWriter saves exactly these when it
     * materializes the content.
     */
    public function find(string $id): ?CmsContent
    {
        $entry = $this->entries()[$id] ?? null;
        if ($entry === null) {
            return null;
        }

        $publishedAt = Carbon::parse($entry['published_at'])->utc();
        $actor = Actor::bundled()->toArray();
        $content = new CmsContent([
            'id' => $id,
            'type' => $entry['type'],
            'version' => 1,
            'fixed_path' => $entry['fixed_path'] ?? null,
            'first_published_at' => $publishedAt,
            'published_at' => $publishedAt,
            'created_at' => $publishedAt,
            'updated_at' => $publishedAt,
        ]);
        $revision = new CmsRevision([
            'content_id' => $id,
            'number' => 1,
            'version' => 1,
            'kind' => CmsRevision::KIND_BUNDLED,
            'document' => $entry['document'],
            'actor' => $actor,
            'created_at' => $publishedAt,
        ]);
        $event = new CmsEvent([
            'content_id' => $id,
            'version' => 1,
            'event' => CmsEvent::PUBLISHED,
            'actor' => $actor,
            'details' => ['path' => $entry['paths']['current']],
            'created_at' => $publishedAt,
        ]);
        $event->setRelation('revision', $revision);
        $paths = [new CmsPath(['path' => $entry['paths']['current'], 'content_id' => $id, 'is_current' => true])];
        foreach ($entry['paths']['aliases'] ?? [] as $alias) {
            $paths[] = new CmsPath(['path' => $alias, 'content_id' => $id, 'is_current' => false]);
        }

        return $content
            ->setRelation('workingRevision', $revision)
            ->setRelation('publishedRevision', $revision)
            ->setRelation('revisions', $revision->newCollection([$revision]))
            ->setRelation('events', $event->newCollection([$event]))
            ->setRelation('paths', $content->newCollection($paths));
    }

    /** @return array<string, array<string, mixed>> */
    private function entries(): array
    {
        $path = (string) config('cms.bundled_path');
        if ($this->loadedPath === $path) {
            return $this->entries;
        }

        $entries = [];
        $owners = [];
        foreach (glob($path.'/*.json') ?: [] as $file) {
            try {
                $entry = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
                $this->assertShape($entry);
                foreach ([$entry['id'], $entry['paths']['current'], ...($entry['paths']['aliases'] ?? [])] as $key) {
                    if (isset($owners[$key])) {
                        throw new RuntimeException("\"{$key}\" is also in {$owners[$key]}.");
                    }
                    $owners[$key] = basename($file);
                }
            } catch (Throwable $exception) {
                throw new RuntimeException('Bundled CMS file '.basename($file).': '.$exception->getMessage(), previous: $exception);
            }
            $entries[$entry['id']] = $entry;
        }
        $this->loadedPath = $path;

        return $this->entries = $entries;
    }

    /** The document itself is checked by tests over the shipped files, not on every request. */
    private function assertShape(mixed $entry): void
    {
        $isPath = fn (mixed $path) => is_string($path) && preg_match('~\A(?:/[a-z0-9-]+)+\z~', $path) === 1;
        $valid = is_array($entry)
            && in_array($entry['type'] ?? null, CmsContent::TYPES, true)
            // The type prefix keeps the readable ids apart from generated ULIDs.
            && preg_match('/\A'.$entry['type'].'-'.Field::SLUG_PATTERN.'\z/', (string) ($entry['id'] ?? '')) === 1
            && strlen($entry['id']) <= 40
            && (! isset($entry['fixed_path']) || $isPath($entry['fixed_path']))
            && $isPath($entry['paths']['current'] ?? null)
            // The first publication after an edit puts the content at its fixed path.
            && ($entry['fixed_path'] ?? $entry['paths']['current']) === $entry['paths']['current']
            && array_filter($entry['paths']['aliases'] ?? [], fn (mixed $alias) => ! $isPath($alias)) === []
            && is_string($entry['published_at'] ?? null)
            && is_string($entry['document']['title'] ?? null)
            && is_array($entry['document']['blocks'] ?? null);
        if (! $valid) {
            throw new RuntimeException('id, type, fixed_path, paths, published_at or document is missing or malformed.');
        }
    }
}
