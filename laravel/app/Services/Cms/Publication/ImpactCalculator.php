<?php

namespace App\Services\Cms\Publication;

use App\Models\Cms\CmsContent;
use App\Services\Cms\CmsException;
use App\Services\Cms\ContentRepository;
use App\Services\Cms\Documents\DocumentValidator;
use App\Services\Cms\References\DocumentReferences;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Computes what a publish or unpublish of one content changes in public. cms:impact shows it, and
 * the actions compute it again inside their transaction and compare the digest. It only reads.
 */
final class ImpactCalculator
{
    /** The routes that serve CMS paths. A path that another route answers is reserved. */
    private const CONTENT_ROUTE = 'cms.content';

    private const REVIEW_ROUTE = 'market-review.show';

    private const MAX_PATH = 500;

    public function __construct(
        private readonly ContentRepository $contents,
        private readonly DocumentValidator $documents,
        private readonly DocumentReferences $references,
        private readonly TypePublicationChecks $typeChecks,
        private readonly Router $router,
    ) {}

    /** @param  int|string  $revision  a revision number, "working" or "published" */
    public function publish(string $id, int|string $revision = 'working'): Impact
    {
        $content = $this->contents->findOrFail($id);
        $candidate = $this->contents->revision($content, $revision);
        $impact = fn (array $changes, array $blockers, array $notices = []) => new Impact(
            Impact::PUBLISH, $id, $content->version, $candidate->number, $changes, $blockers, $notices,
        );

        // Validate again: the schema or a referenced content can have changed since the save.
        try {
            $document = $this->documents->validate($content->type, $candidate->document);
        } catch (CmsException $exception) {
            return $impact([], $exception->fields === []
                ? [new Finding('invalid_document', $exception->getMessage())]
                : array_map(
                    fn (string $field, string $message) => new Finding('invalid_document', "{$field}: {$message}", $field),
                    array_keys($exception->fields),
                    $exception->fields,
                ));
        }

        $published = $this->contents->published()->keyBy('id');
        $after = PublishedTree::of($published)->with($content, $document);
        $blockers = [
            ...$this->categoryBlockers($content, $document, $after),
            ...$this->typeChecks->blockers($content, $document),
        ];
        if ($content->publishedRevision?->number === $candidate->number) {
            $blockers[] = new Finding('already_published', "Revision {$candidate->number} is already public.");
        }

        $changes = [$this->change(
            $content, $document['title'], $content->publishedRevision === null ? 'publish' : 'update', $after->path($id),
        )];
        foreach ($after->descendants($id) as $descendantId) {
            $descendant = $published[$descendantId];
            $path = $after->path($descendantId);
            if ($path !== $descendant->currentPath()) {
                $changes[] = $this->change($descendant, $descendant->publishedRevision->document['title'], 'move', $path);
            }
        }
        foreach ($changes as $change) {
            $changed = $change['id'] === $id ? $content : $published[$change['id']];
            if ($change['new_path'] !== null && ($blocker = $this->pathBlocker($changed, $change['new_path'])) !== null) {
                $blockers[] = $blocker;
            }
        }

        return $impact($changes, $blockers, [
            ...$this->privateTargets($content, $document, $after),
            ...($content->publishedRevision === null ? $this->referencesTo($id, $published) : []),
        ]);
    }

    public function unpublish(string $id): Impact
    {
        $content = $this->contents->findOrFail($id);
        $published = $this->contents->published()->keyBy('id');
        $revision = $content->publishedRevision;
        $blockers = [];
        $changes = [];
        if ($revision === null) {
            $blockers[] = new Finding('not_published', 'The content is not public.');
        } else {
            $changes[] = $this->change($content, $revision->document['title'], 'unpublish', null);
            $descendants = PublishedTree::of($published)->descendants($id);
            if ($descendants !== []) {
                $blockers[] = new Finding(
                    'has_public_descendants',
                    'Public content is below this category. Move or unpublish it first: '.implode(', ', $descendants).'.',
                    ids: $descendants,
                );
            }
            // A secondary category gives no path, so its articles are not below it in the tree.
            $listed = $published
                ->filter(fn (CmsContent $page) => in_array($id, $page->publishedRevision->document['secondary_category_ids'] ?? [], true))
                ->keys()->all();
            if ($listed !== []) {
                $blockers[] = new Finding(
                    'is_public_secondary_category',
                    'Public articles have this as a secondary category. Publish them without it, or unpublish them, first: '.implode(', ', $listed).'.',
                    ids: $listed,
                );
            }
        }

        return new Impact(
            Impact::UNPUBLISH, $id, $content->version, $revision?->number, $changes, $blockers, $this->referencesTo($id, $published),
        );
    }

    /**
     * @param  array<string, mixed>  $document
     * @return list<Finding>
     */
    private function categoryBlockers(CmsContent $content, array $document, PublishedTree $after): array
    {
        $parentField = $content->type === CmsContent::TYPE_CATEGORY ? 'parent_id' : 'primary_category_id';
        if ($after->inCycle($content->id)) {
            return [new Finding('category_cycle', 'The parent is this category or a category below it.', $parentField, [$document[$parentField]])];
        }
        $categories = [$parentField => $after->parentId($content->id)];
        foreach ($document['secondary_category_ids'] ?? [] as $i => $category) {
            $categories["secondary_category_ids[{$i}]"] = $category;
        }

        $blockers = [];
        foreach (array_filter($categories) as $field => $category) {
            if (! $after->has($category)) {
                $blockers[] = new Finding('category_not_public', "Category \"{$category}\" is not public. Publish it first.", $field, [$category]);
            }
        }

        return $blockers;
    }

    private function pathBlocker(CmsContent $content, string $path): ?Finding
    {
        $owner = $this->contents->pathOwner($path);
        if ($owner !== null && $owner !== $content->id) {
            return new Finding(Finding::PATH_TAKEN, "{$path} is a current or former path of \"{$owner}\".", ids: [$content->id, $owner]);
        }
        if ($path === $content->fixed_path) {
            return null;
        }
        if (strlen($path) > self::MAX_PATH) {
            return new Finding('path_too_long', "{$path} is longer than ".self::MAX_PATH.' characters.', ids: [$content->id]);
        }

        return $this->isServedByCms($content, $path)
            ? null
            : new Finding(Finding::PATH_RESERVED, "{$path} belongs to another page of the application.", ids: [$content->id]);
    }

    private function isServedByCms(CmsContent $content, string $path): bool
    {
        try {
            $route = $this->router->getRoutes()->match(Request::create($path));
        } catch (HttpException) {
            return false;
        }

        return $route->getName() === ($content->type === CmsContent::TYPE_REVIEW ? self::REVIEW_ROUTE : self::CONTENT_ROUTE);
    }

    /**
     * @param  array<string, mixed>  $document
     * @return list<Finding>
     */
    private function privateTargets(CmsContent $content, array $document, PublishedTree $after): array
    {
        $private = fn (array $ids) => array_values(array_filter($ids, fn (string $target) => ! $after->has($target)));
        $notices = [];
        if (($links = $private($this->references->of($content->type, $document)['links'])) !== []) {
            $notices[] = new Finding('link_not_public', 'Links to these contents show only their text, because the contents are not public.', ids: $links);
        }
        if (($featured = $private($document['featured_article_ids'] ?? [])) !== []) {
            $notices[] = new Finding('featured_not_public', 'These featured articles stay hidden until they are public.', 'featured_article_ids', $featured);
        }

        return $notices;
    }

    /**
     * @param  Collection<string, CmsContent>  $published
     * @return list<Finding>
     */
    private function referencesTo(string $id, Collection $published): array
    {
        $pages = $published->except([$id])
            ->filter(fn (CmsContent $page) => in_array(
                $id, $this->references->of($page->type, $page->publishedRevision->document)['all'], true,
            ))
            ->keys()->all();

        return $pages === [] ? [] : [
            new Finding('referenced_by', 'These public contents refer to it; their links and listings change with it.', ids: $pages),
        ];
    }

    /** @return array{id: string, type: string, title: string, version: int, action: string, old_path: ?string, new_path: ?string, new_aliases: list<string>} */
    private function change(CmsContent $content, string $title, string $action, ?string $newPath): array
    {
        $oldPath = $content->currentPath();

        return [
            'id' => $content->id,
            'type' => $content->type,
            'title' => $title,
            'version' => $content->version,
            'action' => $action,
            'old_path' => $oldPath,
            'new_path' => $newPath,
            // The old path of an unpublished content stays its own path and answers 404.
            'new_aliases' => $oldPath !== null && $newPath !== null && $oldPath !== $newPath ? [$oldPath] : [],
        ];
    }
}
