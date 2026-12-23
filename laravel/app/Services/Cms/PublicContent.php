<?php

namespace App\Services\Cms;

use App\Models\Cms\CmsContent;

/**
 * What a public address or a managed link leads to. A former path resolves to the current path of
 * its content in one step, so every number of moves is one redirect.
 */
final class PublicContent
{
    public function __construct(private readonly ContentRepository $contents) {}

    /**
     * @param  string  $path  with the leading slash
     * @return CmsContent|string|null the public content of a current path, the path to redirect a
     *                                former path to, or null when nothing public is there
     */
    public function resolve(string $path): CmsContent|string|null
    {
        $owner = $this->contents->pathOwner($path);
        $content = $owner === null ? null : $this->contents->find($owner);
        if ($content?->publishedRevision === null) {
            return null;
        }
        $current = $content->currentPath();

        return $current === $path ? $content : $current;
    }

    /** The current path for a cms: link, or null when the content is not public. */
    public function pathOf(string $id): ?string
    {
        $content = $this->contents->find($id);

        return $content?->publishedRevision === null ? null : $content->currentPath();
    }
}
