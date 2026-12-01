<?php

namespace App\Services\CanonicalPricing\Support;

use App\Services\CanonicalPricing\DTO\PricingPhase;
use App\Services\CanonicalPricing\DTO\RecurringScheduleData;
use App\Services\CanonicalPricing\DTO\WindowSegment;
use App\Services\CanonicalPricing\Enums\BoundaryKind;
use Carbon\CarbonImmutable;

/**
 * Resolves canonical pricing phases onto absolute dates and segments the 12-month
 * comparison window into elemental slices, each governed by at most one known-pricing
 * phase. Phases with no known pricing, unresolved boundaries, or that fall outside the
 * window do not cover any slice (those slices are reported uncovered).
 *
 * Overlap rule: the latest-starting resolved phase wins.
 */
class PhaseTimelineBuilder
{
    private const WINDOW_CALENDAR_CACHE_SIZE = 64;

    /**
     * Calendar facts that depend only on the window start, shared by every build with the
     * same start. Nearly every contract in one batch has the same start, and computing these
     * per build was most of a bill comparison's CPU (TaskBuddy VOL-46, 2026-12-01).
     *
     * Keyed by the exact start (date, time, microseconds, timezone and UTC offset); at most
     * WINDOW_CALENDAR_CACHE_SIZE entries, cleared when full.
     *
     * @var array<string, array{0: list<CarbonImmutable>, 1: list<float>, 2: list<CarbonImmutable>}>
     */
    private static array $windowCalendars = [];

    /**
     * @param  list<PricingPhase>  $phases
     * @return list<WindowSegment>
     */
    public function build(array $phases, RecurringScheduleData $recurring, CarbonImmutable $windowStart): array
    {
        $windowStart = $windowStart->startOfDay();
        [$anniversaries, $billingMonthDays, $monthStarts] = $this->windowCalendar($windowStart);
        $windowEnd = $anniversaries[12];

        // Resolve each known-pricing phase to a clamped [start, end) inside the window.
        $resolved = [];
        foreach ($phases as $index => $phase) {
            if (! $phase->hasKnownPricing()) {
                continue;
            }

            $range = $this->resolveRange($phase, $windowStart, $windowEnd, $recurring);
            if ($range === null) {
                continue;
            }

            [$start, $end] = $range;
            if ($end->lessThanOrEqualTo($start)) {
                continue;
            }

            $resolved[] = ['index' => $index, 'start' => $start, 'end' => $end];
        }

        $boundaries = $this->boundaryPoints($resolved, $windowStart, $windowEnd, $anniversaries, $monthStarts);
        $segments = [];

        for ($i = 0; $i < count($boundaries) - 1; $i++) {
            $a = $boundaries[$i];
            $b = $boundaries[$i + 1];
            if ($b->lessThanOrEqualTo($a)) {
                continue;
            }

            $segments[] = new WindowSegment(
                start: $a,
                end: $b,
                monthIndex: (int) $a->rawFormat('n') - 1,
                phaseIndex: $this->governingPhaseIndex($resolved, $a, $b),
            );
        }

        // A calendar month can occur at both ends of a rolling year. Normalize its
        // two fractions together, including February windows that cross a leap year.
        $fractions = array_fill(0, 12, 0.0);
        foreach ($segments as $segment) {
            $fractions[$segment->monthIndex] += $segment->monthFraction();
        }

        return array_map(static function (WindowSegment $segment) use ($anniversaries, $billingMonthDays, $fractions): WindowSegment {
            $month = 0;
            while ($month < 11 && $segment->start->greaterThanOrEqualTo($anniversaries[$month + 1])) {
                $month++;
            }
            $billingDays = $billingMonthDays[$month];

            return new WindowSegment(
                $segment->start,
                $segment->end,
                $segment->monthIndex,
                $segment->phaseIndex,
                1 / $fractions[$segment->monthIndex],
                $billingDays,
            );
        }, $segments);
    }

    /**
     * `$windowStart->addMonthsNoOverflow($month)` for month 0..12, from the shared cache.
     *
     * @return list<CarbonImmutable>
     */
    public function anniversaries(CarbonImmutable $windowStart): array
    {
        return $this->windowCalendar($windowStart)[0];
    }

    /**
     * The 13 no-overflow anniversaries of the window, the day count of each billing month
     * between them, and the calendar-month starts inside the window.
     *
     * @return array{0: list<CarbonImmutable>, 1: list<float>, 2: list<CarbonImmutable>}
     */
    private function windowCalendar(CarbonImmutable $windowStart): array
    {
        // The offset separates the two instants of a repeated autumn DST wall time.
        $key = $windowStart->rawFormat('Y-m-d H:i:s.u e P');
        if (isset(self::$windowCalendars[$key])) {
            return self::$windowCalendars[$key];
        }

        $anniversaries = [];
        for ($month = 0; $month <= 12; $month++) {
            $anniversaries[] = $windowStart->addMonthsNoOverflow($month);
        }
        $windowEnd = $anniversaries[12];

        $billingMonthDays = [];
        for ($month = 0; $month < 12; $month++) {
            $billingMonthDays[] = CalendarDays::between($anniversaries[$month], $anniversaries[$month + 1]);
        }

        $monthStarts = [];
        $cursor = $windowStart->addMonthNoOverflow()->startOfMonth();
        while ($cursor->lessThan($windowEnd)) {
            $monthStarts[] = $cursor;
            $cursor = $cursor->addMonthNoOverflow();
        }

        if (count(self::$windowCalendars) >= self::WINDOW_CALENDAR_CACHE_SIZE) {
            self::$windowCalendars = [];
        }

        return self::$windowCalendars[$key] = [$anniversaries, $billingMonthDays, $monthStarts];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    private function resolveRange(PricingPhase $phase, CarbonImmutable $windowStart, CarbonImmutable $windowEnd, RecurringScheduleData $recurring): ?array
    {
        $start = $this->resolveStart($phase->starts->kind, $phase->starts->value, $windowStart, $phase, $recurring);
        $end = $this->resolveEnd($phase->ends->kind, $phase->ends->value, $windowStart, $windowEnd, $recurring);

        if ($start === null || $end === null) {
            return null;
        }

        // Drop phases that ended before the window or start at/after its end.
        if ($end->lessThanOrEqualTo($windowStart) || $start->greaterThanOrEqualTo($windowEnd)) {
            return null;
        }

        $clampedStart = $start->greaterThan($windowStart) ? $start : $windowStart;
        $clampedEnd = $end->lessThan($windowEnd) ? $end : $windowEnd;

        return [$clampedStart, $clampedEnd];
    }

    private function resolveStart(BoundaryKind $kind, ?string $value, CarbonImmutable $windowStart, PricingPhase $phase, RecurringScheduleData $recurring): ?CarbonImmutable
    {
        return match ($kind) {
            // An unknown start on a phase whose end resolves is the already-running current
            // price: it is in effect at signup, so it covers from the window start. If the end
            // is also unknown the phase is dropped in resolveRange (both boundaries null).
            BoundaryKind::ContractStart, BoundaryKind::None, BoundaryKind::Unknown => $windowStart,
            BoundaryKind::Date => $this->parseDate($value),
            BoundaryKind::AfterMonths => $this->afterMonths($windowStart, $value),
            BoundaryKind::PeriodBoundary => $this->parseDate($recurring->currentPeriodStart) ?? $windowStart,
        };
    }

    private function resolveEnd(BoundaryKind $kind, ?string $value, CarbonImmutable $windowStart, CarbonImmutable $windowEnd, RecurringScheduleData $recurring): ?CarbonImmutable
    {
        return match ($kind) {
            BoundaryKind::None => $windowEnd,
            // Disclosed end dates are inclusive; convert to an exclusive boundary.
            BoundaryKind::Date => ($d = $this->parseDate($value)) !== null ? $d->addDay() : null,
            BoundaryKind::AfterMonths => $this->afterMonths($windowStart, $value),
            BoundaryKind::PeriodBoundary => ($d = $this->parseDate($recurring->currentPeriodEnd)) !== null ? $d->addDay() : null,
            BoundaryKind::ContractStart, BoundaryKind::Unknown => null,
        };
    }

    private function afterMonths(CarbonImmutable $windowStart, ?string $value): ?CarbonImmutable
    {
        if ($value === null || ! is_numeric($value)) {
            return null;
        }

        return $windowStart->addMonthsNoOverflow((int) $value);
    }

    private function parseDate(?string $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, 'Europe/Helsinki')->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  list<array{index:int,start:CarbonImmutable,end:CarbonImmutable}>  $resolved
     * @param  list<CarbonImmutable>  $anniversaries
     * @param  list<CarbonImmutable>  $monthStarts
     * @return list<CarbonImmutable>
     */
    private function boundaryPoints(array $resolved, CarbonImmutable $windowStart, CarbonImmutable $windowEnd, array $anniversaries, array $monthStarts): array
    {
        $points = [$windowStart->getTimestamp() => $windowStart, $windowEnd->getTimestamp() => $windowEnd];

        // Calendar-month boundaries inside the window.
        foreach ($monthStarts as $monthStart) {
            $points[$monthStart->getTimestamp()] = $monthStart;
        }

        // Display bins and relative phase dates use the same no-overflow anniversaries.
        for ($month = 1; $month < 12; $month++) {
            $point = $anniversaries[$month];
            $points[$point->getTimestamp()] = $point;
        }

        // Phase boundaries.
        foreach ($resolved as $range) {
            foreach ([$range['start'], $range['end']] as $point) {
                if ($point->greaterThanOrEqualTo($windowStart) && $point->lessThanOrEqualTo($windowEnd)) {
                    $points[$point->getTimestamp()] = $point;
                }
            }
        }

        ksort($points);

        return array_values($points);
    }

    /**
     * @param  list<array{index:int,start:CarbonImmutable,end:CarbonImmutable}>  $resolved
     */
    private function governingPhaseIndex(array $resolved, CarbonImmutable $a, CarbonImmutable $b): ?int
    {
        $governing = null;
        $governingStart = null;

        foreach ($resolved as $range) {
            if ($range['start']->lessThanOrEqualTo($a) && $range['end']->greaterThanOrEqualTo($b)) {
                if ($governingStart === null || $range['start']->greaterThanOrEqualTo($governingStart)) {
                    $governing = $range['index'];
                    $governingStart = $range['start'];
                }
            }
        }

        return $governing;
    }
}
