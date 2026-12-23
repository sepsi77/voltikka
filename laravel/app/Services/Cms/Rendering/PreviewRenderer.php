<?php

namespace App\Services\Cms\Rendering;

use App\Models\Cms\CmsAssetVariant;
use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsRevision;
use App\Services\Cms\CmsError;
use App\Services\Cms\CmsException;
use App\Services\Cms\Documents\Widgets;
use App\Services\Cms\Media\AssetRepository;
use App\Support\PageAssets;
use Closure;
use Livewire\Features\SupportAutoInjectedAssets\SupportAutoInjectedAssets;

/**
 * One revision as one self-contained HTML string: styles, scripts and pictures are inside it and it
 * loads nothing. The admin preview sends this string and cms:preview returns it.
 *
 * While the views render, a picture has only an EMBED address. The files come in last, so that the
 * views never copy them and the total size is known before the first one is read.
 */
final class PreviewRenderer
{
    private const EMBED = 'embed:';

    private const TYPES = ['webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'svg' => 'image/svg+xml'];

    /**
     * For the picture files of one preview together, each use counted. Measured on 2026-12-23 with all
     * widgets at memory_limit 128M (production): 10 MB of files peaks at 106 MB in cms:preview and at
     * 90 MB in the panel; cms:preview fails at 16 MB of files and the panel at 20 MB.
     */
    public const MAX_PICTURE_BYTES = 10 * 1024 * 1024;

    public function __construct(
        private readonly ContentPage $page,
        private readonly PageAssets $assets,
        private readonly AssetRepository $media,
    ) {}

    /** @throws CmsException when the pictures are too large together */
    public function render(CmsContent $content, CmsRevision $revision): string
    {
        $view = $this->page->view($content, $revision->document, RenderContext::forPreview());
        $view->with('layout', $view->getData()['layout'] + [
            'typeName' => [
                CmsContent::TYPE_ARTICLE => 'artikkeli',
                CmsContent::TYPE_CATEGORY => 'kategoria',
                CmsContent::TYPE_REVIEW => 'katsaus',
            ][$content->type],
            'revision' => $revision->number,
            'isPublic' => $content->publishedRevision?->number === $revision->number,
            'isLive' => Widgets::live($revision->document) !== [],
        ]);
        $html = $this->assets->inlined(fn () => $view->render());
        // Livewire adds its script to every response in which a component rendered. The charts of a
        // preview are inline and need no Livewire.
        SupportAutoInjectedAssets::$hasRenderedAComponentThisRequest = false;

        return $this->withPictures($html);
    }

    /** The address of a library picture until withPictures(). */
    public static function embed(CmsAssetVariant $variant): string
    {
        return self::EMBED."library/{$variant->asset_id}/{$variant->name}";
    }

    /**
     * The page content without references to other files: pictures of the site get an EMBED address,
     * and links lead to the site, also when the page is opened from disk.
     */
    public static function selfContained(string $html): string
    {
        $html = preg_replace_callback('~<img\b[^>]*>~', function (array $match) {
            $tag = preg_replace('~\s(?:srcset|sizes)="[^"]*"~', '', $match[0]);

            return preg_replace_callback('~(\ssrc=")([^"]*)"~', fn (array $src) => $src[1].self::sitePicture(html_entity_decode($src[2])).'"', $tag);
        }, $html);

        return preg_replace('~(<a\b[^>]*\shref=")/(?!/)~', '$1'.config('app.url').'/', $html);
    }

    private static function sitePicture(string $source): string
    {
        if (str_starts_with($source, self::EMBED)) {
            return $source;
        }
        // Season::art() gives an address on the current host.
        $path = rawurldecode(parse_url($source, PHP_URL_PATH) ?: '');
        $file = realpath(public_path(ltrim($path, '/')));
        // Only a picture under public/images: this must never put another file into a page.
        if (! isset(self::TYPES[pathinfo($path, PATHINFO_EXTENSION)]) || $file === false || ! str_starts_with($file, realpath(public_path('images')).DIRECTORY_SEPARATOR)) {
            return '';
        }

        return self::EMBED.'site'.$path;
    }

    private function withPictures(string $html): string
    {
        // Even parts are HTML, odd parts are the EMBED addresses between them.
        $parts = preg_split('~(?<=\ssrc=")'.self::EMBED.'([^"]+)~', $html, flags: PREG_SPLIT_DELIM_CAPTURE);
        $pictures = [];
        $bytes = 0;
        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) {
                $pictures[$part] ??= $this->picture($part);
                $bytes += $pictures[$part]['bytes'];
            }
        }
        if ($bytes > self::MAX_PICTURE_BYTES) {
            throw new CmsException(CmsError::ValidationFailed, sprintf(
                'The pictures of this preview are %.1f MB together, and the limit is %d MB. A picture counts each time that the page shows it. Use fewer or smaller pictures.',
                $bytes / 1024 ** 2, self::MAX_PICTURE_BYTES / 1024 ** 2,
            ), details: ['picture_bytes' => $bytes, 'max_picture_bytes' => self::MAX_PICTURE_BYTES]);
        }

        $html = '';
        foreach ($parts as $index => $part) {
            $html .= $index % 2 === 0 ? $part : $pictures[$part]['uri']();
        }

        return $html;
    }

    /** @return array{bytes: int, uri: Closure(): string} the size, and the file when it is needed */
    private function picture(string $address): array
    {
        [$owner, $path] = explode('/', $address, 2);
        if ($owner === 'library') {
            [$asset, $name] = explode('/', $path);
            $variant = $this->media->findOrFail($asset)->variant($name);

            return ['bytes' => $variant->bytes, 'uri' => fn () => $this->media->dataUri($variant)];
        }
        $file = public_path($path);

        return ['bytes' => filesize($file), 'uri' => fn () => 'data:'.self::TYPES[pathinfo($file, PATHINFO_EXTENSION)].';base64,'.base64_encode((string) file_get_contents($file))];
    }
}
