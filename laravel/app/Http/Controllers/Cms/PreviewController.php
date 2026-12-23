<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\Cms\CmsException;
use App\Services\Cms\ContentRepository;
use App\Services\Cms\Rendering\PreviewRenderer;
use Illuminate\Http\Response;

/** Private preview of any revision, on an authenticated route of the Filament panel (administrators only). */
class PreviewController extends Controller
{
    public function __invoke(ContentRepository $contents, PreviewRenderer $preview, string $content, string $revision = 'working'): Response
    {
        try {
            $found = $contents->findOrFail($content);
            $html = $preview->render($found, $contents->revision($found, ctype_digit($revision) ? (int) $revision : $revision));
        } catch (CmsException) {
            abort(404);
        }

        return response($html, 200, [
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
