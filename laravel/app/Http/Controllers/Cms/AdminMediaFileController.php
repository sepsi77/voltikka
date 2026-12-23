<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\Cms\Media\AssetRepository;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** One file of the media library, also a private one, on an authenticated route of the Filament panel. */
class AdminMediaFileController extends Controller
{
    public function __invoke(Request $request, AssetRepository $assets, string $asset, string $variant): Response
    {
        $found = $assets->find($asset)?->variant($variant);
        abort_if($found === null, 404);

        return response($assets->bytes($found), 200, [
            'Content-Type' => $found->mime(),
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline')."; filename=\"{$asset}-{$found->fileName()}\"",
            // The file can be private, so not even the browser keeps it after the logout.
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
