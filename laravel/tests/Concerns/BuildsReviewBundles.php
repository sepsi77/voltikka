<?php

namespace Tests\Concerns;

use Carbon\CarbonImmutable;

/** Files of an invented market review, in the form that market-review/tools/site_payloads.py writes. */
trait BuildsReviewBundles
{
    /**
     * @param  float  $mean  the mean price of the month; another mean gives other files
     * @return array<string, string> file name => exact text
     */
    protected function reviewFiles(string $month, float $mean = 7.77): array
    {
        $first = CarbonImmutable::createFromFormat('!Y-m', $month, 'Europe/Helsinki');
        $short = ['tammi', 'helmi', 'maalis', 'huhti', 'touko', 'kesä', 'heinä', 'elo', 'syys', 'loka', 'marras', 'joulu'];
        $next = array_map(fn (int $i) => $first->addMonths($i), range(1, 12));
        $days = array_map(fn (int $i) => $first->addDays($i), range(0, $first->daysInMonth - 1));
        $count = count($days);
        $home = fn (string $key, int $base) => [
            'key' => $key,
            'title' => "Keksitty koti {$key}",
            'spot' => array_map(fn (int $i) => $base + $i, range(0, 11)),
            'spot_low' => array_fill(0, 12, $base - 9),
            'spot_high' => array_fill(0, 12, $base + 29),
            'fixed' => array_fill(0, 12, $base + 3),
        ];
        // Even steps around the mean. The hour of a clock change moves the mean by less than 0.01.
        $price = array_map(fn (int $i) => round($mean + ($i - ($count - 1) / 2) / 10, 2), range(0, $count - 1));
        // The first day of the month is a gap in the index, as in October 2026.
        $line = fn (string $label, float $value) => ['label' => $label, 'values' => [$value, null, ...array_fill(0, $count - 1, $value + 0.5)]];

        $name = fn (CarbonImmutable $date) => strtolower($date->locale('en')->monthName);
        $rows = [
            ['spot_mean', 'Keksitty keskihinta, "alustava"', number_format($mean, 2, '.', ''), 'c/kWh', 'ENTSO-E'],
            ['spot_change_from_'.$name($first->subMonth()), 'Muutos edelliskuusta', '-12', '%', ''],
            ['spot_change_from_'.$name($first).'_'.($first->year - 1), 'Muutos vuodentakaisesta', '34', '%', ''],
            ['seller_set_price_index_change_'.$name($first), 'Hintaindeksin muutos', '2.9', '%', ''],
        ];
        $csv = "\u{FEFF}\"# Voltikka — keksitty katsaus, {$month}\"\n# Lähde: https://voltikka.fi/markkinakatsaus/{$month}\ntunnus,kuvaus,arvo,yksikko,lisatieto\n";
        foreach ($rows as $row) {
            $csv .= implode(',', array_map(fn (string $cell) => strpbrk($cell, ',"') === false ? $cell : '"'.str_replace('"', '""', $cell).'"', $row))."\n";
        }
        $json = fn (array $data) => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return [
            'kuva-1.json' => $json([
                'months' => array_map(fn ($date) => $date->format('Y-m'), $next),
                'labels' => array_map(fn ($date) => $short[$date->month - 1].(in_array($date->month, [1, 11], true) ? $date->format(' y') : ''), $next),
                'homes' => [$home('BE03', 100), $home('BE02', 200)],
            ]),
            'kuva-2.json' => $json([
                'days' => array_map(fn ($date) => $date->toDateString(), $days),
                'labels' => array_map(fn ($date) => $date->format('j.n.'), $days),
                'price' => $price,
                'price_mean' => $mean,
                'wind' => [null, ...array_fill(0, $count - 1, 55.5)],
                'temperature_anomaly' => [...array_fill(0, $count - 1, -1.5), null],
            ]),
            'kuva-3.json' => $json([
                'x' => [$first->subDay()->getTimestamp(), ...array_map(fn ($date) => $date->getTimestamp(), $days)],
                'series' => [
                    $line('Voltikan hintaindeksi', 17.25), $line('Määräaikaiset', 14.25),
                    $line('Toistaiseksi voimassa', 21.25), $line('Kvartaali- ja kuukausihintaiset', 19.25),
                ],
                'unit' => 'cent', 'decimals' => 2, 'showPoints' => true, 'showLatestPoint' => false, 'leadStroke' => '#f97316',
            ]),
            'luvut.csv' => $csv,
        ];
    }

    /**
     * @param  array<string, string>  $files
     * @return array<string, mixed> the request of cms:review-import
     */
    protected function bundleRequest(string $month, array $files): array
    {
        return $this->asAgent(['version' => 1, 'month' => $month, 'files' => array_map(base64_encode(...), $files)]);
    }

    /** @return string the id of the imported bundle */
    protected function importBundle(string $month, float $mean = 7.77): string
    {
        return $this->cms('cms:review-import', $this->bundleRequest($month, $this->reviewFiles($month, $mean)))['id'];
    }

    /**
     * The whole text of a review with every part that the November 2026 edition had, but invented.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function reviewDocument(string $month, array $overrides = []): array
    {
        $document = json_decode(file_get_contents(base_path('tests/Fixtures/cms-review/review.json')), true, flags: JSON_THROW_ON_ERROR);

        return $overrides + ['month' => $month] + $document;
    }
}
