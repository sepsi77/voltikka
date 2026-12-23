<?php

namespace App\Http\Controllers\Cms;

use App\Http\Controllers\Controller;
use App\Services\Cms\PublicContent;
use App\Services\Cms\Rendering\ContentPage;
use App\Services\Cms\Rendering\RenderContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Public CMS pages: /artikkeli and every path below it. show() reads the path from the request, so
 * a route outside /artikkeli can also use it.
 */
class ContentPageController extends Controller
{
    public function index(ContentPage $page): View
    {
        $view = $page->index(RenderContext::forPublic());
        abort_if(collect($view->getData()['lists'])->every->isEmpty(), 404);

        return $view;
    }

    public function show(Request $request, PublicContent $public, ContentPage $page): View|RedirectResponse
    {
        $content = $public->resolve('/'.$request->path());
        abort_if($content === null, 404);
        if (is_string($content)) {
            // The query stays: published links to a former path carry campaign parameters. A browser
            // must ask again each time (no-cache), because a content can move back to a former path.
            return redirect($content.($request->getQueryString() === null ? '' : '?'.$request->getQueryString()), 301)
                ->header('Cache-Control', 'no-cache, private');
        }

        return $page->view($content, $content->publishedRevision->document, RenderContext::forPublic());
    }
}
