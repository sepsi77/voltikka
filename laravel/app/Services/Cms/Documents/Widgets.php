<?php

namespace App\Services\Cms\Documents;

/**
 * The closed list of live widgets. A widget takes no input and appears at most once in a document.
 * Add an id here only together with the component that renders it.
 */
final class Widgets
{
    /** Widgets for a `widget` block. */
    public const BLOCK = [
        'contract-price-comparison' => 'Median annual cost of spot and fixed contracts over time (chart)',
        'spot-seasonality' => 'Monthly spot price, day and night (chart)',
        'spot-win-rate' => 'How often spot was cheaper than a fixed price (chart)',
        'spot-volatility' => 'Variation of the hourly spot price (chart)',
    ];

    /** Widgets for the `lead_widget` field of an article: live text in the hero. None exists yet. */
    public const LEAD = [];
}
