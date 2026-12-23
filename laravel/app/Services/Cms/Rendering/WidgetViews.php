<?php

namespace App\Services\Cms\Rendering;

use Illuminate\Support\HtmlString;

/** Renders the live widgets of Documents\Widgets: their views, their data and their section list entries. */
final class WidgetViews
{
    /**
     * Widget id => view, data source ("spot", "fixed-term" or none for a Livewire chart, which reads
     * its own data) and the entry in the section list, if the widget is a section of the article.
     *
     * @var array<string, array{view: string, data?: string, toc?: array{string, string}}>
     */
    private const VIEWS = [
        'spot-market-scoreboard' => ['view' => 'guides.spot.scoreboard', 'data' => 'spot'],
        'spot-market-conclusion' => ['view' => 'guides.spot.conclusion', 'data' => 'spot'],
        'contract-price-comparison' => ['view' => 'cms.widgets.contract-price-comparison'],
        'spot-seasonality' => ['view' => 'cms.widgets.spot-seasonality'],
        'spot-win-rate' => ['view' => 'cms.widgets.spot-win-rate'],
        'spot-volatility' => ['view' => 'cms.widgets.spot-volatility', 'toc' => ['hintavaihtelu', 'Tuntihintojen vaihtelu ja riskit']],
        'fixed-term-verdict' => ['view' => 'guides.fixed-term.verdict', 'data' => 'fixed-term'],
        'fixed-term-annual' => ['view' => 'guides.fixed-term.annual', 'data' => 'fixed-term', 'toc' => ['annual-heading', 'Mitä eri sopimustyypit maksavat vuodessa?']],
        'fixed-term-risk' => ['view' => 'guides.fixed-term.risk', 'data' => 'fixed-term'],
        'fixed-term-vs-spot' => ['view' => 'guides.fixed-term.spot', 'data' => 'fixed-term'],
        'fixed-term-vs-open-ended' => ['view' => 'guides.fixed-term.open-ended', 'data' => 'fixed-term'],
        'fixed-term-vs-reset' => ['view' => 'guides.fixed-term.reset', 'data' => 'fixed-term'],
        'fixed-term-vs-quarterly' => ['view' => 'guides.fixed-term.quarterly', 'data' => 'fixed-term'],
        'fixed-term-vs-hybrid' => ['view' => 'guides.fixed-term.hybrid', 'data' => 'fixed-term'],
        'fixed-term-current' => ['view' => 'guides.fixed-term.current', 'data' => 'fixed-term', 'toc' => ['current-heading', 'Mikä on kiinteän sähkön hinta nyt?']],
        'fixed-term-duration' => ['view' => 'guides.fixed-term.duration', 'data' => 'fixed-term', 'toc' => ['duration-heading', 'Mitä sopimusajan pituus merkitsee?']],
        'fixed-term-history' => ['view' => 'guides.fixed-term.history', 'data' => 'fixed-term', 'toc' => ['history-heading', 'Miten määräaikaisten sopimusten hinnat ovat muuttuneet?']],
        'fixed-term-forecast' => ['view' => 'guides.fixed-term.forecast', 'data' => 'fixed-term', 'toc' => ['forecast-heading', 'Mitä ennuste kertoo hinnoista?']],
    ];

    public function __construct(private readonly GuideData $guides) {}

    public function render(string $widget): HtmlString
    {
        $definition = self::VIEWS[$widget];

        return new HtmlString(view($definition['view'], match ($definition['data'] ?? null) {
            'spot' => $this->guides->spot(),
            'fixed-term' => $this->guides->fixedTerm(),
            null => [],
        })->render());
    }

    /** The live text of a `lead_widget`, plain. */
    public function lead(string $widget): string
    {
        return match ($widget) {
            'spot-market-conclusion' => $this->guides->spot()['marketConclusion'],
        };
    }

    /** @return array{title: string, text: string} a live item of a `steps` block, plain */
    public function step(string $id): array
    {
        return match ($id) {
            'spot-market-summary' => [
                'title' => $this->guides->spot()['marketSummaryHeading'],
                'text' => $this->guides->spot()['marketConclusion'],
            ],
        };
    }

    /** @return array{string, string}|null anchor and label */
    public function tocEntry(string $widget): ?array
    {
        return self::VIEWS[$widget]['toc'] ?? null;
    }

    /**
     * The date of the market data, when the document shows the fixed-term guide.
     *
     * @param  array<string, mixed>  $document
     */
    public function marketDate(array $document): ?string
    {
        foreach ($document['blocks'] as $block) {
            if (isset($block['widget']) && (self::VIEWS[$block['widget']]['data'] ?? null) === 'fixed-term') {
                return $this->guides->fixedTerm()['dataDate'];
            }
        }

        return null;
    }
}
