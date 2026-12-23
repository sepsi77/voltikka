<?php

namespace App\Http\Controllers;

use App\Services\Cms\ContentWriter;
use App\Services\SitemapService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * /sitemap.xml, cached in the application for 7 days. Clients revalidate it on every request,
 * because a CMS publication changes it at any time.
 */
class SitemapController extends Controller
{
    private const CACHE_SECONDS = 604800;

    public function __invoke(Request $request, SitemapService $sitemap, ContentWriter $cms): Response
    {
        $xml = $this->xml($sitemap, $cms->treeVersion());
        $response = response($xml, 200, [
            'Content-Type' => 'text/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=0, must-revalidate',
        ])->setEtag(md5($xml));
        $response->isNotModified($request);

        return $response;
    }

    /**
     * An entry of another tree version is stale, so nothing has to delete it after a publication.
     * The version is read before the content: a publication in between only causes one more build.
     */
    private function xml(SitemapService $sitemap, int $treeVersion): string
    {
        $cached = Cache::get(SitemapService::CACHE_KEY);
        if (is_array($cached) && $cached['tree_version'] === $treeVersion) {
            return $cached['xml'];
        }

        $xml = $sitemap->generateXml();
        Cache::put(SitemapService::CACHE_KEY, ['tree_version' => $treeVersion, 'xml' => $xml], self::CACHE_SECONDS);

        return $xml;
    }
}
