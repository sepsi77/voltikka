<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\Cms\CmsError;
use App\Services\Cms\CmsException;
use App\Services\Cms\ContentRepository;
use App\Services\Cms\Rendering\PreviewRenderer;
use Illuminate\Http\Response;

/** Private preview of any revision, on an authenticated route of the Filament panel (administrators only). */
class PreviewController extends Controller
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow'];

    public function __invoke(ContentRepository $contents, PreviewRenderer $preview, string $content, string $revision = 'working'): Response
    {
        try {
            $found = $contents->findOrFail($content);
            $html = $preview->render($found, $contents->revision($found, ctype_digit($revision) ? (int) $revision : $revision));
        } catch (CmsException $exception) {
            abort_if($exception->error === CmsError::NotFound, 404);

            // For example a preview with too many large pictures: the reason is all that the page shows.
            return response($exception->getMessage(), 422, ['Content-Type' => 'text/plain; charset=UTF-8', ...self::HEADERS]);
        }

        return response($html, 200, self::HEADERS);
    }
}
