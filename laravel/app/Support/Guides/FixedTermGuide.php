<?php

namespace App\Support\Guides;

use Illuminate\Support\Carbon;

/**
 * The variables of the computed sections of the fixed-term guide (resources/views/guides/fixed-term/).
 * The guide page and the CMS widgets both use them, so each number and sentence has one source.
 */
final class FixedTermGuide
{
    /**
     * @param  array<string, mixed>  $articleData  ContractMarketInsightService::fixedTermArticle()
     * @return array<string, mixed>
     */
    public static function viewData(array $articleData): array
    {
        $current = $articleData['current'] ?? [];
        $annual = $articleData['annual_comparison'] ?? [];
        $history = $articleData['history'] ?? [];
        $forecast = $articleData['forecast'] ?? [];
        $currentRows = collect($current['rows'] ?? []);
        $currentRowsBySegment = $currentRows->keyBy('segment_key');
        $annualRows = collect($annual['rows'] ?? []);
        $annualRowsBySegment = $annualRows->keyBy('segment_key');
        $comparisons = collect($annual['comparisons'] ?? []);
        $spotComparison = $comparisons->get('spot', []);
        $openEndedComparison = $comparisons->get('open_ended', []);
        $resetComparison = $comparisons->get('market_reset', ['state' => 'unavailable']);
        $quarterlyComparison = $comparisons->get('quarterly', ['state' => 'unavailable']);
        $hybridComparison = $comparisons->get('hybrid', ['state' => 'base_only']);
        $fixedTwelveAnnual = $annualRowsBySegment->get('fixed_term_12');
        $summaryMonthlyDifferences = collect([$spotComparison, $openEndedComparison])
            ->filter(fn ($comparison) => ($comparison['state'] ?? null) === 'complete')
            ->map(fn ($comparison) => abs((float) $comparison['median_difference_monthly_eur']));
        $largestSummaryMonthlyDifference = $summaryMonthlyDifferences->isEmpty()
            ? null
            : $summaryMonthlyDifferences->max();
        $historySeries = collect($history['series'] ?? []);
        $historyChart = $history['chart'] ?? ['labels' => [], 'datasets' => []];
        $historyDirections = $historySeries->pluck('summary.direction')->filter()->values();
        $historyLead = match (true) {
            $historyDirections->isNotEmpty() && $historyDirections->every(fn ($direction) => $direction === 'rose') => 'Kaikkien vertailtujen sopimusaikojen mediaanihinta nousi vertailujakson aikana.',
            $historyDirections->isNotEmpty() && $historyDirections->every(fn ($direction) => $direction === 'fell') => 'Kaikkien vertailtujen sopimusaikojen mediaanihinta laski vertailujakson aikana.',
            $historyDirections->isNotEmpty() && $historyDirections->every(fn ($direction) => $direction === 'stable') => 'Vertailtujen sopimusaikojen mediaanihinnat pysyivät lähes ennallaan.',
            default => 'Hintakehitys vaihteli sopimusajan mukaan.',
        };
        $forecastDurations = collect($forecast['durations'] ?? [])->keyBy('duration_months');
        $marketDates = [
            'annual' => $annual['date'] ?? null,
            'current' => $current['date'] ?? null,
            'history' => $history['end_date'] ?? null,
            'forecast' => $forecast['date'] ?? null,
        ];
        $fiDate = fn ($date) => $date ? Carbon::parse($date)->translatedFormat('j.n.Y') : 'Ei saatavilla';
        $fmt = fn ($value, $decimals = 2) => $value === null ? 'Ei saatavilla' : number_format((float) $value, $decimals, ',', ' ');
        $confidenceLabels = ['high' => 'pitkä hintahistoria', 'medium' => 'kohtalainen hintahistoria', 'low' => 'rajallinen hintahistoria'];
        $segmentLabels = [
            'open_ended' => 'Toistaiseksi voimassa oleva, nykyinen kiinteä hinta',
            'fixed_term_6' => '6 kk, täysin kiinteä hinta',
            'fixed_term_12' => '12 kk, täysin kiinteä hinta',
            'fixed_term_24' => '24 kk, täysin kiinteä hinta',
        ];
        $annualCaveats = [
            'clean_benchmark' => 'Energiahinta pysyy samana 12 kuukautta.',
            'spot_forward_estimate' => 'Pörssisähkön vuosikustannus perustuu markkina-arvioon.',
            'seller_can_change_price' => 'Myyjä voi muuttaa hintaa myöhemmin ehtojen mukaisesti.',
            'future_periods_estimated' => 'Myöhempien hintajaksojen hinnat ovat arvioita.',
            'annualized_equivalent' => '6 kuukauden hinta on muutettu 12 kuukauden vertailuarvoksi.',
            'next_twelve_months_only' => '24 kuukauden sopimuksesta verrataan vain seuraavia 12 kuukautta.',
            'consumption_effect_ignored' => 'Vuosikustannus perustuu perushintaan. Kulutusvaikutus oletetaan nollaksi.',
        ];
        $riskTradeoffRows = collect([
            ['segment_key' => 'fixed_term_12', 'label' => 'Kiinteä 12 kk', 'predictability' => 'Korkea', 'level' => 3, 'explanation' => 'Energiahinta pysyy samana 12 kuukautta.'],
            ['segment_key' => 'open_ended', 'label' => 'Toistaiseksi voimassa oleva', 'predictability' => 'Kohtalainen', 'level' => 2, 'explanation' => 'Nykyinen hinta tunnetaan, mutta myyjä voi muuttaa sitä.'],
            ['segment_key' => 'market_reset', 'label' => 'Jaksoittain vaihtuva', 'predictability' => 'Kohtalainen', 'level' => 2, 'explanation' => 'Hinta vahvistetaan jakso kerrallaan.'],
            ['segment_key' => 'quarterly', 'label' => 'Kvartaalisopimus', 'predictability' => 'Kohtalainen', 'level' => 2, 'explanation' => 'Hinta vaihtuu yleensä kolmen kuukauden välein.'],
            ['segment_key' => 'spot', 'label' => 'Pörssisähkö', 'predictability' => 'Matala', 'level' => 1, 'explanation' => 'Hinta seuraa markkinaa ja kulutuksen ajoitusta.'],
            ['segment_key' => 'hybrid', 'label' => 'Kulutusvaikutus', 'predictability' => 'Kohtalainen', 'level' => 2, 'explanation' => 'Perushinta tunnetaan, mutta kulutusvaikutus jää avoimeksi.'],
        ])->map(fn ($row) => [
            ...$row,
            'annual' => $annualRowsBySegment->get($row['segment_key']),
        ]);
        $lowestAnnual = $annualRows->sortBy('median')->first();
        $lowestFixedCurrent = $currentRows
            ->whereNotNull('duration_months')
            ->sortBy('median')
            ->first();
        $comparisonVerdictCopy = function (array $comparison, string $alternativeSentenceStart, string $alternativeGenitive) {
            if (($comparison['state'] ?? null) !== 'complete') {
                return null;
            }
            $alternativeName = lcfirst($alternativeSentenceStart);
            if (($comparison['cheaper_direction'] ?? null) === 'equal') {
                return "Kiinteän 12 kuukauden sopimuksen ja {$alternativeGenitive} vuosikustannukset ovat samat.";
            }
            if ($comparison['difference_is_small'] ?? false) {
                return "Kiinteän 12 kuukauden sopimuksen ja {$alternativeGenitive} hintaero on pieni.";
            }

            return ($comparison['cheaper_direction'] ?? null) === 'fixed_12_cheaper'
                ? "Kiinteä 12 kuukauden sopimus on halvempi kuin {$alternativeName}."
                : "{$alternativeSentenceStart} on halvempi kuin kiinteä 12 kuukauden sopimus.";
        };
        $differenceCopy = function (array $comparison, string $alternativeGenitive) use ($fmt) {
            if (($comparison['state'] ?? null) !== 'complete') {
                return null;
            }
            $yearly = $fmt(abs($comparison['median_difference_eur']), 0);
            $monthly = $fmt(abs($comparison['median_difference_monthly_eur']), 2);

            return match ($comparison['cheaper_direction']) {
                'fixed_12_cheaper' => "Mediaanien ero on {$yearly} € vuodessa eli {$monthly} € kuukaudessa kiinteän 12 kuukauden sopimuksen hyväksi.",
                'alternative_cheaper' => "Mediaanien ero on {$yearly} € vuodessa eli {$monthly} € kuukaudessa {$alternativeGenitive} hyväksi.",
                default => 'Vuosikustannusten mediaanit ovat samat.',
            };
        };

        return compact(
            'current',
            'annual',
            'forecast',
            'currentRows',
            'annualRows',
            'spotComparison',
            'openEndedComparison',
            'resetComparison',
            'quarterlyComparison',
            'hybridComparison',
            'fixedTwelveAnnual',
            'largestSummaryMonthlyDifference',
            'historySeries',
            'historyChart',
            'historyLead',
            'forecastDurations',
            'marketDates',
            'fiDate',
            'fmt',
            'confidenceLabels',
            'segmentLabels',
            'annualCaveats',
            'riskTradeoffRows',
            'lowestAnnual',
            'lowestFixedCurrent',
            'comparisonVerdictCopy',
            'differenceCopy',
        );
    }
}
