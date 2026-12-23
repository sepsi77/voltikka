<?php

namespace App\Services\Cms\Publication;

use App\Models\Cms\CmsContent;
use Illuminate\Support\Collection;

/**
 * The published contents and the paths that follow from them. A path comes only from published
 * documents: the slug of the content and the slugs of its published ancestors. `with()` and
 * `without()` give the tree as it would be after one publication or unpublication.
 */
final readonly class PublishedTree
{
    public const ROOT = '/artikkeli';

    /** @param  array<string, array{type: string, fixed_path: ?string, document: array<string, mixed>}>  $nodes  by content id */
    private function __construct(private array $nodes) {}

    /** @param  Collection<int, CmsContent>  $published */
    public static function of(Collection $published): self
    {
        return new self($published->mapWithKeys(
            fn (CmsContent $content) => [$content->id => self::node($content, $content->publishedRevision->document)],
        )->all());
    }

    /** @param  array<string, mixed>  $document */
    public function with(CmsContent $content, array $document): self
    {
        return new self([$content->id => self::node($content, $document)] + $this->nodes);
    }

    public function without(string $id): self
    {
        return new self(array_diff_key($this->nodes, [$id => true]));
    }

    public function has(string $id): bool
    {
        return isset($this->nodes[$id]);
    }

    /** The primary category of an article or the parent of a category, public or not. */
    public function parentId(string $id): ?string
    {
        $document = $this->nodes[$id]['document'];

        return match ($this->nodes[$id]['type']) {
            CmsContent::TYPE_ARTICLE => $document['primary_category_id'] ?? null,
            CmsContent::TYPE_CATEGORY => $document['parent_id'] ?? null,
            CmsContent::TYPE_REVIEW => null,
        };
    }

    /** Null when an ancestor is not public or the ancestors form a cycle. */
    public function path(string $id): ?string
    {
        $slugs = [];
        $seen = [];
        for ($at = $id; $at !== null; $at = $this->parentId($at)) {
            if (! $this->has($at) || isset($seen[$at])) {
                return null;
            }
            $seen[$at] = true;
            $node = $this->nodes[$at];
            $base = $node['fixed_path']
                ?? ($node['type'] === CmsContent::TYPE_REVIEW ? '/markkinakatsaus/'.$node['document']['month'] : null);
            if ($base !== null) {
                return implode('/', [$base, ...$slugs]);
            }
            array_unshift($slugs, $node['document']['slug']);
        }

        return implode('/', [self::ROOT, ...$slugs]);
    }

    public function inCycle(string $id): bool
    {
        $seen = [];
        for ($at = $this->parentId($id); $at !== null && $this->has($at) && ! isset($seen[$at]); $at = $this->parentId($at)) {
            if ($at === $id) {
                return true;
            }
            $seen[$at] = true;
        }

        return false;
    }

    /** @return list<string> the ids below a category at every depth, parents before children */
    public function descendants(string $id): array
    {
        $found = [];
        for ($queue = [$id]; $queue !== [];) {
            $parent = array_shift($queue);
            foreach (array_keys($this->nodes) as $node) {
                if ($this->parentId($node) === $parent && $node !== $id && ! in_array($node, $found, true)) {
                    $found[] = $queue[] = $node;
                }
            }
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array{type: string, fixed_path: ?string, document: array<string, mixed>}
     */
    private static function node(CmsContent $content, array $document): array
    {
        return ['type' => $content->type, 'fixed_path' => $content->fixed_path, 'document' => $document];
    }
}
