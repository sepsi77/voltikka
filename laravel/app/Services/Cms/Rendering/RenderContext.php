<?php

namespace App\Services\Cms\Rendering;

use App\Models\Cms\CmsAsset;
use App\Models\Cms\CmsAssetVariant;
use App\Models\Cms\CmsContent;
use App\Services\Cms\ContentRepository;
use App\Services\Cms\Markdown\Markdown;
use App\Services\Cms\Media\AssetRepository;
use App\Services\Cms\PublicContent;
use Closure;
use Illuminate\Support\HtmlString;

/**
 * Who reads the page: the public or, in a private preview, a colleague. It is the only place that
 * decides where managed links lead and which address an image has. Every block view gets it as $context.
 */
final class RenderContext
{
    private const PROSE = ['p' => 'vk-lr-text', 'ul' => 'vk-lr-list vk-lr-text', 'ol' => 'vk-lr-numlist vk-lr-text'];

    /** @var array<string, LinkTarget|null> */
    private array $targets = [];

    /** Use forPublic() or forPreview(). Public only because the container builds it. */
    public function __construct(
        public readonly bool $preview,
        private readonly Markdown $markdown,
        private readonly ContentRepository $contents,
        private readonly PublicContent $public,
        private readonly AssetRepository $assets,
    ) {}

    public static function forPublic(): self
    {
        return app()->make(self::class, ['preview' => false]);
    }

    public static function forPreview(): self
    {
        return app()->make(self::class, ['preview' => true]);
    }

    /** Running text of the reading column. */
    public function prose(string $markdown): HtmlString
    {
        $html = $this->markdown->block($markdown, $this->resolver(), self::PROSE);

        // The Markdown renderer escapes text, so this tag can only be a quote.
        return new HtmlString(strtr($html, [
            '<blockquote>' => '<blockquote class="vk-lr-quote"><span class="vk-lr-quote-mark" aria-hidden="true">“</span><div class="vk-lr-quote-body cms-quote">',
            '</blockquote>' => '</div></blockquote>',
        ]));
    }

    /** Text inside a block that has its own type style: one paragraph comes without its <p>. */
    public function flow(string $markdown): HtmlString
    {
        $html = $this->markdown->block($markdown, $this->resolver(), ['ul' => 'vk-lr-list', 'ol' => 'vk-lr-numlist']);

        return new HtmlString(preg_match('~\A<p>((?:(?!</?p>).)*)</p>\z~s', $html, $match) === 1 ? $match[1] : $html);
    }

    public function inline(string $markdown): HtmlString
    {
        return new HtmlString($this->markdown->inline($markdown, $this->resolver()));
    }

    /** The address of a link field, or null when this reader must not get a link. */
    public function link(string $href): ?LinkTarget
    {
        return Markdown::target($href, $this->resolver());
    }

    /** Where a content is, or null when this reader must not get a link to it. */
    public function target(string $contentId): ?LinkTarget
    {
        if (! array_key_exists($contentId, $this->targets)) {
            $this->targets[$contentId] = $this->resolve($contentId);
        }

        return $this->targets[$contentId];
    }

    /** @return array{src: string, srcset: ?string, width: int, height: int} the picture of an asset for <img> */
    public function picture(string $assetId): array
    {
        $pictures = $this->assets->findOrFail($assetId)->pictures();
        $widest = $pictures->first();

        return [
            'src' => $this->preview ? $this->assets->dataUri($widest) : $widest->url(),
            // A preview holds each file once.
            'srcset' => $this->preview || $pictures->count() < 2 ? null
                : $pictures->map(fn (CmsAssetVariant $variant) => $variant->url().' '.$variant->width.'w')->implode(', '),
            'width' => $widest->width,
            'height' => $widest->height,
        ];
    }

    /**
     * A video block for <x-market-review.video>. A preview asks YouTube for nothing, so it has no id.
     *
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    public function video(array $block): array
    {
        $poster = $this->picture($block['poster_asset_id'])['src'];

        return [
            ...$block,
            'youtube_id' => $this->preview ? null : $block['youtube_id'],
            'poster' => $poster,
            'poster_960' => $this->preview ? $poster : ($this->asset($block['poster_asset_id'])->variant('960')?->url() ?? $poster),
            'player_label' => $block['player_label'] ?? $block['title'],
        ];
    }

    public function asset(string $assetId): CmsAsset
    {
        return $this->assets->findOrFail($assetId);
    }

    /**
     * The categories above a content, from the top. In public they are always public.
     *
     * @param  array<string, mixed>  $document
     * @return list<array{title: string, url: ?string}>
     */
    public function ancestors(string $type, array $document): array
    {
        $ancestors = [];
        $seen = [];
        $parent = $document[$type === CmsContent::TYPE_CATEGORY ? 'parent_id' : 'primary_category_id'] ?? null;
        while ($parent !== null && ! isset($seen[$parent])) {
            $seen[$parent] = true;
            $category = $this->contents->find($parent);
            $revision = $category?->publishedRevision ?? ($this->preview ? $category?->workingRevision : null);
            if ($revision === null) {
                break;
            }
            array_unshift($ancestors, ['title' => $revision->document['title'], 'url' => $this->target($parent)?->url]);
            $parent = $revision->document['parent_id'] ?? null;
        }

        return $ancestors;
    }

    private function resolve(string $contentId): ?LinkTarget
    {
        $path = $this->public->pathOf($contentId);
        if ($path !== null) {
            return new LinkTarget($path);
        }

        return $this->preview && $this->contents->typeOf($contentId) !== null
            ? new LinkTarget(route('filament.admin.cms-preview', ['content' => $contentId]), private: true)
            : null;
    }

    private function resolver(): Closure
    {
        return $this->target(...);
    }
}
