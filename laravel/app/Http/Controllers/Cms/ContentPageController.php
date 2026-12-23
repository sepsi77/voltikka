<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Models\Cms\CmsContent;
use App\Services\Cms\ContentListing;
use App\Services\Cms\PublicContent;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Public CMS pages: /artikkeli and every path below it. show() reads the path from the request, so
 * a route outside /artikkeli can also use it. The view is a placeholder until the rendering slice
 * of VOL-62 replaces it.
 */
class ContentPageController extends Controller
{
    public function index(ContentListing $listing): View
    {
        $lists = $listing->index();
        abort_if($lists['categories']->isEmpty() && $lists['articles']->isEmpty(), 404);

        return view('cms.placeholder', ['title' => 'Artikkelit', 'lists' => $lists]);
    }

    public function show(Request $request, PublicContent $public, ContentListing $listing): View|RedirectResponse
    {
        $content = $public->resolve('/'.$request->path());
        abort_if($content === null, 404);
        if (is_string($content)) {
            // The query stays: published links to a former path carry campaign parameters. A browser
            // must ask again each time (no-cache), because a content can move back to a former path.
            return redirect($content.($request->getQueryString() === null ? '' : '?'.$request->getQueryString()), 301)
                ->header('Cache-Control', 'no-cache, private');
        }

        $document = $content->publishedRevision->document;

        return view('cms.placeholder', [
            'title' => $document['title'],
            'lists' => $content->type === CmsContent::TYPE_CATEGORY ? $listing->category($content->id, $document) : [],
        ]);
    }
}
