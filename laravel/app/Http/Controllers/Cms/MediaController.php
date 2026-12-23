<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\Cms\Media\AssetRepository;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Files of uploaded assets, only while a published revision refers to them. Anything else is the
 * same 404, so the address does not tell that a private asset exists. Bundled assets are static files.
 */
class MediaController extends Controller
{
    public function __invoke(Request $request, AssetRepository $assets, string $asset, string $file): Response
    {
        $variant = $assets->isPublished($asset)
            ? $assets->find($asset)?->variants->first(fn ($variant) => $variant->exists && $variant->fileName() === $file)
            : null;
        abort_if($variant === null, 404);

        // Every use asks again, and no shared cache keeps a copy: after the last published use the
        // file must be gone at once.
        $response = (new Response('', 200, [
            'Content-Type' => $variant->mime(),
            'Cache-Control' => 'private, no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]))->setEtag($variant->sha256);
        if (! $response->isNotModified($request)) {
            $response->setContent($assets->bytes($variant));
        }

        return $response;
    }
}
