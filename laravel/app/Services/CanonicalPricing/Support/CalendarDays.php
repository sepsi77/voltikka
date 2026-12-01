<?php

namespace App\Services\CanonicalPricing\Support;

use Carbon\CarbonInterface;

/**
 * The same value as Carbon's `$from->diffInDays($to)`, cheaply for the common case.
 *
 * When both dates are local midnight in the same timezone, Carbon's result is exactly
 * the signed calendar-day difference of their local dates, also across a DST change.
 * That difference is computed here with integer arithmetic. Any other pair (a time of
 * day, microseconds, different timezones, a year before 1971, where `gmmktime()` remaps
 * two-digit years) uses Carbon's own `diffInDays()`.
 *
 * Carbon builds a DateInterval and adds days twice per call; the phase timeline did
 * that tens of thousands of times per bill comparison (TaskBuddy VOL-46, 2026-12-01).
 */
final class CalendarDays
{
    private const MIDNIGHT = '00:00:00.000000';

    private const FIRST_FAST_YEAR = 1971;

    public static function between(CarbonInterface $from, CarbonInterface $to): float
    {
        [$fromZone, $fromTime, $fromYear, $fromMonth, $fromDay] = explode('|', $from->rawFormat('e|H:i:s.u|Y|n|j'));
        [$toZone, $toTime, $toYear, $toMonth, $toDay] = explode('|', $to->rawFormat('e|H:i:s.u|Y|n|j'));

        if ($fromZone !== $toZone || $fromTime !== self::MIDNIGHT || $toTime !== self::MIDNIGHT
            || (int) $fromYear < self::FIRST_FAST_YEAR || (int) $toYear < self::FIRST_FAST_YEAR) {
            return $from->diffInDays($to);
        }

        return (float) (
            self::dayNumber((int) $toYear, (int) $toMonth, (int) $toDay)
            - self::dayNumber((int) $fromYear, (int) $fromMonth, (int) $fromDay)
        );
    }

    private static function dayNumber(int $year, int $month, int $day): int
    {
        return intdiv(gmmktime(0, 0, 0, $month, $day, $year), 86400);
    }
}
