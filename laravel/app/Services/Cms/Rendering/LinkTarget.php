<?php

namespace App\Services\Cms\Rendering;

/** Where a managed link leads. A private target exists only in a preview. */
final readonly class LinkTarget
{
    public function __construct(public string $url, public bool $private = false) {}
}
