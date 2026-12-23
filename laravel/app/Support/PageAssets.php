<?php

namespace App\Support;

use Closure;
use Illuminate\Foundation\Vite;
use Illuminate\Support\HtmlString;
use RuntimeException;

/**
 * Loads a Vite entry in the form that the current page needs: normally the tags of @vite, and in a
 * CMS preview the built code itself, so that the HTML works without any other file.
 *
 * Request-scoped. The chart components are shared by public pages and previews and cannot be told
 * which page they are on, so the preview renderer sets the mode around the whole render.
 */
final class PageAssets
{
    private bool $inline = false;

    /** @var array<string, true> entries that this inline page already holds */
    private array $written = [];

    public function __construct(private readonly Vite $vite) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $render
     * @return T
     */
    public function inlined(Closure $render): mixed
    {
        [$this->inline, $this->written] = [true, []];
        try {
            return $render();
        } finally {
            $this->inline = false;
        }
    }

    public function load(string $entry): HtmlString
    {
        if (! $this->inline) {
            return ($this->vite)([$entry]);
        }
        if (isset($this->written[$entry])) {
            return new HtmlString;
        }
        $this->written[$entry] = true;

        return new HtmlString($this->built($entry));
    }

    private function built(string $entry): string
    {
        $chunk = $this->chunk($entry);
        // An inline module cannot import a neighbour file. Give the entry its own bundle instead.
        if (($chunk['imports'] ?? []) !== []) {
            throw new RuntimeException("The build of {$entry} imports other files and cannot be inlined.");
        }

        $content = $this->vite->content($entry);
        if (str_ends_with($chunk['file'], '.css')) {
            return $this->style($content);
        }

        $styles = array_map(fn (string $file) => $this->style((string) file_get_contents(public_path("build/{$file}"))), $chunk['css'] ?? []);

        return implode("\n", $styles)."\n".'<script type="module">'.str_ireplace('</script', '<\/script', $content).'</script>';
    }

    private function style(string $css): string
    {
        return '<style>'.str_ireplace('</style', '<\/style', $css).'</style>';
    }

    /** @return array<string, mixed> */
    private function chunk(string $entry): array
    {
        $path = public_path('build/manifest.json');
        $manifest = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return $manifest[$entry]
            ?? throw new RuntimeException("The Vite build has no {$entry}. Run npm run build.");
    }
}
