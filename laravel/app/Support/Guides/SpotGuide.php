<?php

namespace App\Support\Guides;

/**
 * The variables of the computed parts of the spot guide (resources/views/guides/spot/). The guide
 * page and the CMS widgets both use them, so each number and sentence has one source.
 */
final class SpotGuide
{
    /**
     * @param  array<string, mixed>  $marketSnapshot  SpotMarketSnapshot::get()
     * @return array<string, mixed>
     */
    public static function viewData(array $marketSnapshot): array
    {
        $spotMedian = $marketSnapshot['spot'] ?? null;
        $fixedMedian = $marketSnapshot['fixed'] ?? null;
        $hasMedianComparison = is_numeric($spotMedian) && is_numeric($fixedMedian);
        $marketResult = ! $hasMedianComparison
            ? 'unavailable'
            : ($spotMedian < $fixedMedian ? 'spot_lower' : ($fixedMedian < $spotMedian ? 'fixed_lower' : 'equal'));
        // "x % cheaper" compares with the dearer price, whichever contract type that is.
        $savingPercent = $hasMedianComparison && max($spotMedian, $fixedMedian) > 0
            ? number_format(abs($fixedMedian - $spotMedian) / max($spotMedian, $fixedMedian) * 100, 1, ',', '').' % '
            : '';
        $differenceLabel = match ($marketResult) {
            'spot_lower' => "Pörssisähkö {$savingPercent}edullisempi",
            'fixed_lower' => "Kiinteä 12 kk {$savingPercent}edullisempi",
            default => 'Sama hintataso',
        };
        $marketConclusion = match ($marketResult) {
            'spot_lower' => 'Voltikan nykyisessä markkinavertailussa pörssisähkösopimusten vuosikustannuksen mediaani on 5 000 kWh kulutuksella pienempi kuin kiinteiden 12 kuukauden sopimusten.',
            'fixed_lower' => 'Voltikan nykyisessä markkinavertailussa kiinteiden 12 kuukauden sopimusten vuosikustannuksen mediaani on 5 000 kWh kulutuksella pienempi kuin pörssisähkösopimusten.',
            'equal' => 'Voltikan nykyisessä markkinavertailussa pörssisähkösopimusten ja kiinteiden 12 kuukauden sopimusten vuosikustannusten mediaanit ovat yhtä suuret 5 000 kWh kulutuksella.',
            default => 'Nykyistä pörssisähkösopimusten ja kiinteiden 12 kuukauden sopimusten mediaanivertailua ei ole saatavilla.',
        };
        $marketSummaryHeading = match ($marketResult) {
            'spot_lower' => 'Markkinan mediaani suosii nyt pörssisähköä.',
            'fixed_lower' => 'Markkinan mediaani suosii nyt kiinteää 12 kuukauden sopimusta.',
            'equal' => 'Markkinan mediaanit ovat nyt yhtä suuret.',
            default => 'Nykyistä mediaanivertailua ei ole saatavilla.',
        };

        return compact('marketSnapshot', 'spotMedian', 'fixedMedian', 'hasMedianComparison', 'differenceLabel', 'marketConclusion', 'marketSummaryHeading');
    }
}
