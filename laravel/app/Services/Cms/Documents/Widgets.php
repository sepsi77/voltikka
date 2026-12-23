<?php

namespace App\Services\Cms\Documents;

/**
 * The closed list of live widgets. A widget takes no input and appears at most once in a document.
 * Add an id here only together with its view in Rendering\WidgetViews (tested).
 */
final class Widgets
{
    /** For each widget that shows annual costs, but not both facts itself. */
    private const ANNUAL_BASIS = '. Annual costs: the text beside it must state the consumption (5,000 kWh a year) and the date of the data';

    /** Widgets for a `widget` block. The fixed-term ones are the computed sections of the guide. */
    public const BLOCK = [
        'spot-market-scoreboard' => 'Spot and fixed 12-month median annual cost now, side by side. As the first block (or after the video) it runs full width above the article',
        'spot-market-conclusion' => 'Short answer from the same medians. As the first text block it is the drop-cap opening'.self::ANNUAL_BASIS,
        'contract-price-comparison' => 'Median annual cost of spot and fixed contracts over time (chart)',
        'spot-seasonality' => 'Monthly spot price, day and night (chart)',
        'spot-win-rate' => 'How often spot was cheaper than a fixed price (chart)',
        'spot-volatility' => 'Variation of the hourly spot price (chart)',
        'fixed-term-verdict' => 'Fixed 12-month contract against the other types: the verdict'.self::ANNUAL_BASIS,
        'fixed-term-annual' => 'Median annual cost by contract type (chart and table)'.self::ANNUAL_BASIS,
        'fixed-term-risk' => 'Price and price risk side by side'.self::ANNUAL_BASIS,
        'fixed-term-vs-spot' => 'Fixed 12 months against spot'.self::ANNUAL_BASIS,
        'fixed-term-vs-open-ended' => 'Fixed 12 months against an open-ended contract'.self::ANNUAL_BASIS,
        'fixed-term-vs-reset' => 'Fixed 12 months against periodically changing prices'.self::ANNUAL_BASIS,
        'fixed-term-vs-quarterly' => 'Fixed 12 months against quarterly contracts'.self::ANNUAL_BASIS,
        'fixed-term-vs-hybrid' => 'Fixed 12 months against contracts with a consumption effect'.self::ANNUAL_BASIS,
        'fixed-term-current' => 'Current unit prices of fixed contracts',
        'fixed-term-duration' => 'What the 6, 12 and 24 month terms mean now',
        'fixed-term-history' => 'Fixed prices over time (chart and table)',
        'fixed-term-forecast' => 'Price outlook of each fixed term',
    ];

    /** Widgets for the `lead_widget` field of an article: live text before the lead in the hero. */
    public const LEAD = [
        'spot-market-conclusion' => 'One sentence: which median annual cost is lower now, spot or fixed 12 months'.self::ANNUAL_BASIS,
    ];

    /** Live items for a `steps` block. */
    public const STEP = [
        'spot-market-summary' => 'Which median annual cost is lower now, spot or fixed 12 months'.self::ANNUAL_BASIS,
    ];

    /** The heading ids inside the widgets. A heading block of the same document cannot use them. */
    private const ANCHORS = [
        'spot-market-scoreboard' => ['markkinatilanne'],
        'contract-price-comparison' => ['contract-price-comparison-heading'],
        'spot-seasonality' => ['seasonality-heading'],
        'spot-win-rate' => ['winrate-heading'],
        'spot-volatility' => ['hintavaihtelu', 'volatility-heading'],
        'fixed-term-verdict' => ['conclusion-heading'],
        'fixed-term-annual' => ['annual-heading'],
        'fixed-term-risk' => ['risk-tradeoff-heading'],
        'fixed-term-vs-spot' => ['spot-comparison-heading'],
        'fixed-term-vs-open-ended' => ['open-ended-comparison-heading'],
        'fixed-term-vs-reset' => ['reset-comparison-heading'],
        'fixed-term-vs-quarterly' => ['quarterly-comparison-heading'],
        'fixed-term-vs-hybrid' => ['hybrid-comparison-heading'],
        'fixed-term-current' => ['current-heading'],
        'fixed-term-duration' => ['duration-heading'],
        'fixed-term-history' => ['history-heading'],
        'fixed-term-forecast' => ['forecast-heading', 'forecast-6-heading', 'forecast-12-heading', 'forecast-24-heading'],
    ];

    /**
     * Everything in a document that is computed when the page is read.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, string> id => what it shows
     */
    public static function live(array $document): array
    {
        $steps = array_merge(...array_map(
            fn (array $block) => $block['type'] === 'steps' ? array_column($block['items'], 'live') : [],
            $document['blocks'],
        ));
        $ids = [$document['lead_widget'] ?? null, ...array_column($document['blocks'], 'widget'), ...$steps];

        return array_intersect_key(self::BLOCK + self::LEAD + self::STEP, array_flip(array_filter($ids)));
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @return list<string> the heading ids of the widgets in these blocks
     */
    public static function anchors(array $blocks): array
    {
        return array_merge(...array_map(
            fn (array $block) => self::ANCHORS[$block['widget'] ?? ''] ?? [],
            $blocks,
        ));
    }
}
