<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Texts of the review figures (resources/views/market-reviews/figures/) that follow from their data. */
final class MarketReviewFigures
{
    public static function number(int|float|null $value, int $decimals = 0): string
    {
        return $value === null ? '–' : number_format($value, $decimals, ',', "\u{00A0}");
    }

    public static function signed(int|float|null $value): string
    {
        return $value === null ? '–' : ($value > 0 ? '+' : ($value < 0 ? '−' : '')).number_format(abs($value), 1, ',', '');
    }

    /** @param  list<string>  $days  the days of figure 2; "marraskuu 2026", or with a case ending "marraskuussa 2026" */
    public static function month(array $days, string $ending = ''): string
    {
        $month = CarbonImmutable::parse($days[0])->locale('fi');

        return $month->monthName.$ending.' '.$month->year;
    }

    public static function day(int $timestamp, string $format = 'j.n.'): string
    {
        return CarbonImmutable::createFromTimestamp($timestamp, 'Europe/Helsinki')->format($format);
    }

    /** @param  list<int>  $midnights  the days of figure 3; "31.10.–30.11.2026" */
    public static function period(array $midnights): string
    {
        $last = $midnights[array_key_last($midnights)];
        $sameYear = self::day($midnights[0], 'Y') === self::day($last, 'Y');

        return self::day($midnights[0], $sameYear ? 'j.n.' : 'j.n.Y').'–'.self::day($last, 'j.n.Y');
    }
}
