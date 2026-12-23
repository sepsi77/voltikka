<?php

namespace App\Services\Cms\Rendering;

use Illuminate\Support\HtmlString;

/** Renders the live widgets of Documents\Widgets: their views, their data and their section list entries. */
final class WidgetViews
{
    /**
     * Widget id => view, data source ("spot", "fixed-term" or none for a Livewire chart, which reads
     * its own data), which date of the guide its figures have (FixedTermGuide, marketDates) and the
     * entry in the section list, if the widget is a section of the article.
     *
     * @var array<string, array{view: string, data?: string, date?: string, toc?: array{string, string}}>
     */
    private const VIEWS = [
        'spot-market-scoreboard' => ['view' => 'guides.spot.scoreboard', 'data' => 'spot'],
        'spot-market-conclusion' => ['view' => 'guides.spot.conclusion', 'data' => 'spot'],
        'contract-price-comparison' => ['view' => 'cms.widgets.contract-price-comparison'],
        'spot-seasonality' => ['view' => 'cms.widgets.spot-seasonality'],
        'spot-win-rate' => ['view' => 'cms.widgets.spot-win-rate'],
        'spot-volatility' => ['view' => 'cms.widgets.spot-volatility', 'toc' => ['hintavaihtelu', 'Tuntihintojen vaihtelu ja riskit']],
        'fixed-term-verdict' => ['view' => 'guides.fixed-term.verdict', 'data' => 'fixed-term', 'date' => 'annual'],
        'fixed-term-annual' => ['view' => 'guides.fixed-term.annual', 'data' => 'fixed-term', 'date' => 'annual', 'toc' => ['annual-heading', 'Mitä eri sopimustyypit maksavat vuodessa?']],
        'fixed-term-risk' => ['view' => 'guides.fixed-term.risk', 'data' => 'fixed-term', 'date' => 'annual'],
        'fixed-term-vs-spot' => ['view' => 'guides.fixed-term.spot', 'data' => 'fixed-term', 'date' => 'annual'],
        'fixed-term-vs-open-ended' => ['view' => 'guides.fixed-term.open-ended', 'data' => 'fixed-term', 'date' => 'annual'],
        'fixed-term-vs-reset' => ['view' => 'guides.fixed-term.reset', 'data' => 'fixed-term', 'date' => 'annual'],
        'fixed-term-vs-quarterly' => ['view' => 'guides.fixed-term.quarterly', 'data' => 'fixed-term', 'date' => 'annual'],
        'fixed-term-vs-hybrid' => ['view' => 'guides.fixed-term.hybrid', 'data' => 'fixed-term', 'date' => 'annual'],
        'fixed-term-current' => ['view' => 'guides.fixed-term.current', 'data' => 'fixed-term', 'date' => 'current', 'toc' => ['current-heading', 'Mikä on kiinteän sähkön hinta nyt?']],
        'fixed-term-duration' => ['view' => 'guides.fixed-term.duration', 'data' => 'fixed-term', 'date' => 'current', 'toc' => ['duration-heading', 'Mitä sopimusajan pituus merkitsee?']],
        'fixed-term-history' => ['view' => 'guides.fixed-term.history', 'data' => 'fixed-term', 'date' => 'history', 'toc' => ['history-heading', 'Miten määräaikaisten sopimusten hinnat ovat muuttuneet?']],
        'fixed-term-forecast' => ['view' => 'guides.fixed-term.forecast', 'data' => 'fixed-term', 'date' => 'forecast', 'toc' => ['forecast-heading', 'Mitä ennuste kertoo hinnoista?']],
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
     * The newest date of the market data that the document shows: a widget of another part of the
     * fixed-term guide can have newer data, which says nothing about this page.
     *
     * @param  array<string, mixed>  $document
     */
    public function marketDate(array $document): ?string
    {
        $shown = array_filter(array_map(
            fn (string $widget) => self::VIEWS[$widget]['date'] ?? null,
            array_column($document['blocks'], 'widget'),
        ));
        $dates = $shown === [] ? [] : array_filter(array_intersect_key($this->guides->fixedTerm()['marketDates'], array_flip($shown)));

        return $dates === [] ? null : max($dates);
    }
}
