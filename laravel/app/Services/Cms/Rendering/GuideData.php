<?php

namespace App\Services\Cms\Rendering;

use App\Services\ContractMarketInsights\ContractMarketInsightService;
use App\Services\ContractMarketInsights\SpotMarketSnapshot;
use App\Support\Guides\FixedTermGuide;
use App\Support\Guides\SpotGuide;

/** The data of the guide widgets. Request-scoped: a page with twelve widgets makes each data call once. */
final class GuideData
{
    /** @var array<string, mixed>|null */
    private ?array $fixedTerm = null;

    /** @var array<string, mixed>|null */
    private ?array $spot = null;

    public function __construct(
        private readonly ContractMarketInsightService $insights,
        private readonly SpotMarketSnapshot $snapshot,
    ) {}

    /** @return array<string, mixed> the variables of resources/views/guides/fixed-term/ */
    public function fixedTerm(): array
    {
        return $this->fixedTerm ??= FixedTermGuide::viewData($this->insights->fixedTermArticle());
    }

    /** @return array<string, mixed> the variables of resources/views/guides/spot/ */
    public function spot(): array
    {
        return $this->spot ??= SpotGuide::viewData($this->snapshot->get());
    }
}
