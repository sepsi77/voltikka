<?php

namespace App\Services\Cms;

use Illuminate\Container\Attributes\Scoped;

/**
 * The CMS articles that the top bar, the footer and the home page name. A link follows its article
 * to a new address and disappears while the article is not public, so navigation never leads to a 404.
 */
#[Scoped]
final class NavigationLinks
{
    public const SONG = 'article-vartti-kerrallaan';

    public const SPOT_GUIDE = 'article-kannattaako-porssisahko';

    public const FIXED_TERM_GUIDE = 'article-kannattaako-maaraaikainen';

    /** @var array<string, string>|null read together once per request, because every page shows them */
    private ?array $paths = null;

    public function __construct(private readonly ContentRepository $contents) {}

    /** The current path of the article, or null while it is not public. */
    public function path(string $id): ?string
    {
        $this->paths ??= $this->contents->publicPaths([self::SONG, self::SPOT_GUIDE, self::FIXED_TERM_GUIDE]);

        return $this->paths[$id] ?? null;
    }
}
