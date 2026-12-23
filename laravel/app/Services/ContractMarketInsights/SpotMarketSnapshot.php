<?php

namespace App\Services\ContractMarketInsights;

use App\Models\ContractPriceDailyStatistic;
use App\Services\CanonicalPricing\PricingMode;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/** The market situation of the spot guide: spot against fixed 12-month contracts at 5,000 kWh. */
final class SpotMarketSnapshot
{
    /**
     * Median annual costs by segment on the latest date, or [] without statistics.
     */
    public function get(): array
    {
        $mode = app(PricingMode::class);
        $pricingBasis = $mode->expectedContractPriceBasis()->value;
        $canonicalEnabled = $mode->enabled();
        $source = ContractPriceDailyStatistic::query()
            ->activeAnnualMethod()
            ->where('pricing_basis', $pricingBasis)
            ->where('consumption_kwh', 5000);
        $fingerprint = md5(json_encode([
            'canonical_enabled' => $canonicalEnabled,
            'pricing_basis' => $pricingBasis,
            'annual_method' => ContractPriceDailyStatistic::activeAnnualMethodVersion()->value,
            'latest_date' => $source->max('stat_date'),
            'latest_updated' => $source->max('updated_at'),
        ]));

        return Cache::remember(
            'article:spot-electricity:market-snapshot:v3:'.$fingerprint,
            now()->addHours(6),
            function () use ($pricingBasis) {
                $latestDate = ContractPriceDailyStatistic::query()
                    ->activeAnnualMethod()
                    ->where('pricing_basis', $pricingBasis)
                    ->where('consumption_kwh', 5000)
                    ->max('stat_date');

                if (! $latestDate) {
                    return [];
                }

                $latestDate = Carbon::parse($latestDate)
                    ->setTimezone((string) config('app.timezone'))
                    ->toDateString();

                $stats = ContractPriceDailyStatistic::query()
                    ->activeAnnualMethod()
                    ->where('pricing_basis', $pricingBasis)
                    ->where('consumption_kwh', 5000)
                    ->whereIn('segment_key', ['spot', 'fixed_term_12', 'open_ended'])
                    ->whereDate('stat_date', $latestDate)
                    ->get()
                    ->keyBy('segment_key');

                $spot = $stats->get('spot');
                $fixed = $stats->get('fixed_term_12');
                $open = $stats->get('open_ended');

                $snapshot = [
                    'date' => Carbon::parse($latestDate)->translatedFormat('j.n.Y'),
                    'pricing_basis' => $pricingBasis,
                    'spot' => $spot ? round($spot->median_value, 0) : null,
                    'fixed' => $fixed ? round($fixed->median_value, 0) : null,
                    'openEnded' => $open ? round($open->median_value, 0) : null,
                ];

                if ($snapshot['spot'] && $snapshot['fixed']) {
                    $snapshot['diff'] = $snapshot['fixed'] - $snapshot['spot'];
                    $snapshot['diffPercent'] = $snapshot['fixed'] > 0
                        ? round(($snapshot['diff'] / $snapshot['fixed']) * 100, 1)
                        : 0;
                }

                return $snapshot;
            },
        );
    }
}
