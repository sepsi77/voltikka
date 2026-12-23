<?php

namespace App\Services\Cms\Rendering;

use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsRevision;
use App\Services\Cms\Documents\Widgets;
use App\Support\PageAssets;
use Livewire\Features\SupportAutoInjectedAssets\SupportAutoInjectedAssets;

/**
 * One revision as one self-contained HTML string: styles, scripts and pictures are inside it and it
 * loads nothing. The admin preview sends this string and cms:preview returns it.
 */
final class PreviewRenderer
{
    public function __construct(
        private readonly ContentPage $page,
        private readonly PageAssets $assets,
    ) {}

    public function render(CmsContent $content, CmsRevision $revision): string
    {
        $view = $this->page->view($content, $revision->document, RenderContext::forPreview());
        $view->with('layout', $view->getData()['layout'] + [
            'typeName' => [
                CmsContent::TYPE_ARTICLE => 'artikkeli',
                CmsContent::TYPE_CATEGORY => 'aihe',
                CmsContent::TYPE_REVIEW => 'katsaus',
            ][$content->type],
            'revision' => $revision->number,
            'isPublic' => $content->publishedRevision?->number === $revision->number,
            'isLive' => self::liveWidgets($revision->document) !== [],
        ]);
        $html = $this->assets->inlined(fn () => $view->render());
        // Livewire adds its script to every response in which a component rendered. The charts of a
        // preview are inline and need no Livewire.
        SupportAutoInjectedAssets::$hasRenderedAComponentThisRequest = false;

        return $html;
    }

    /**
     * What a preview computes from the current database: the rest of the page is the revision itself.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, string> widget id => what it shows
     */
    public static function liveWidgets(array $document): array
    {
        $ids = [$document['lead_widget'] ?? null, ...array_column($document['blocks'], 'widget')];

        return array_intersect_key(Widgets::BLOCK + Widgets::LEAD, array_flip(array_filter($ids)));
    }

    /**
     * The page content without references to other files: pictures of the site become data URIs, and
     * links lead to the site, also when the page is opened from disk.
     */
    public static function selfContained(string $html): string
    {
        $html = preg_replace_callback('~<img\b[^>]*>~', function (array $match) {
            $tag = preg_replace('~\s(?:srcset|sizes)="[^"]*"~', '', $match[0]);

            return preg_replace_callback('~(\ssrc=")([^"]*)"~', fn (array $src) => $src[1].self::embedded(html_entity_decode($src[2])).'"', $tag);
        }, $html);

        return preg_replace('~(<a\b[^>]*\shref=")/(?!/)~', '$1'.config('app.url').'/', $html);
    }

    private static function embedded(string $source): string
    {
        if (str_starts_with($source, 'data:')) {
            return $source;
        }
        // Season::art() gives an address on the current host.
        $path = parse_url($source, PHP_URL_PATH) ?: '';
        $file = realpath(public_path(ltrim(rawurldecode($path), '/')));
        $type = ['webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'svg' => 'image/svg+xml'][pathinfo($path, PATHINFO_EXTENSION)] ?? null;
        // Only a picture under public/images: this must never put another file into a page.
        if ($type === null || $file === false || ! str_starts_with($file, realpath(public_path('images')).DIRECTORY_SEPARATOR)) {
            return '';
        }

        return "data:{$type};base64,".base64_encode((string) file_get_contents($file));
    }
}
