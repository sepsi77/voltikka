<?php

namespace App\Services\Cms;

use App\Models\Cms\CmsContent;
use Illuminate\Support\Collection;

/** The automatic listings of a category page and of /artikkeli. They hold only public contents. */
final class ContentListing
{
    public function __construct(private readonly ContentRepository $contents) {}

    /**
     * The direct child categories, the featured articles in the order of the category, and the other
     * articles that have this primary or secondary category.
     *
     * @param  array<string, mixed>  $document  the category document to list for; a preview gives its draft
     * @return array{categories: Collection<int, CmsContent>, featured: Collection<int, CmsContent>, articles: Collection<int, CmsContent>}
     */
    public function category(string $id, array $document): array
    {
        $articles = $this->contents->published(CmsContent::TYPE_ARTICLE)->keyBy('id');
        $featuredIds = $document['featured_article_ids'] ?? [];

        return [
            'categories' => $this->categories($id),
            'featured' => collect($featuredIds)->map(fn (string $article) => $articles->get($article))->filter()->values(),
            'articles' => $this->newestFirst($articles->except($featuredIds)->filter(function (CmsContent $article) use ($id) {
                $document = $article->publishedRevision->document;

                return in_array($id, [$document['primary_category_id'] ?? null, ...$document['secondary_category_ids'] ?? []], true);
            })),
        ];
    }

    /**
     * The top of the tree: categories without a parent and articles without a primary category.
     *
     * @return array{categories: Collection<int, CmsContent>, articles: Collection<int, CmsContent>}
     */
    public function index(): array
    {
        return [
            'categories' => $this->categories(null),
            'articles' => $this->newestFirst($this->contents->published(CmsContent::TYPE_ARTICLE)->filter(
                fn (CmsContent $article) => ! isset($article->publishedRevision->document['primary_category_id']),
            )),
        ];
    }

    /** @return Collection<int, CmsContent> by title */
    private function categories(?string $parentId): Collection
    {
        return $this->contents->published(CmsContent::TYPE_CATEGORY)
            ->filter(fn (CmsContent $category) => ($category->publishedRevision->document['parent_id'] ?? null) === $parentId)
            ->sortBy(fn (CmsContent $category) => mb_strtolower($category->publishedRevision->document['title']))
            ->values();
    }

    /**
     * By the date that the article shows, or else by its first publication. A correction moves nothing.
     *
     * @param  Collection<array-key, CmsContent>  $articles
     * @return Collection<int, CmsContent>
     */
    private function newestFirst(Collection $articles): Collection
    {
        $date = fn (CmsContent $article) => $article->publishedRevision->document['published_on']
            ?? $article->first_published_at->clone()->setTimezone('Europe/Helsinki')->toDateString();

        return $articles->sortBy([
            fn (CmsContent $a, CmsContent $b) => $date($b) <=> $date($a),
            fn (CmsContent $a, CmsContent $b) => $b->first_published_at <=> $a->first_published_at,
            ['id', 'desc'],
        ])->values();
    }
}
