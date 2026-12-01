<?php

namespace Tests\Unit\CanonicalPricing;

use App\Services\CanonicalPricing\DTO\CanonicalComponent;
use App\Services\CanonicalPricing\DTO\PhaseBoundary;
use App\Services\CanonicalPricing\DTO\PricingPhase;
use App\Services\CanonicalPricing\DTO\RecurringScheduleData;
use App\Services\CanonicalPricing\DTO\WindowSegment;
use App\Services\CanonicalPricing\Enums\BoundaryKind;
use App\Services\CanonicalPricing\Enums\ComponentType;
use App\Services\CanonicalPricing\Enums\ComponentUnit;
use App\Services\CanonicalPricing\Enums\PhaseKind;
use App\Services\CanonicalPricing\Enums\PriceRole;
use App\Services\CanonicalPricing\Support\PhaseTimelineBuilder;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class TimelineFractionReuseTest extends TestCase
{
    public function test_timeline_matches_original_boundary_and_fraction_arithmetic(): void
    {
        foreach (['2023-01-31', '2024-02-29', '2024-03-15', '2024-10-15'] as $date) {
            $start = CarbonImmutable::parse($date, 'Europe/Helsinki');
            $end = $start->addMonthsNoOverflow(12);
            $phases = [
                $this->phase(0, 1),
                $this->phase(2, 6),
                $this->phase(2, 4), // Equal starts: the later input wins.
                $this->phase(1, 2, false), // Empty pricing does not fill the gap.
            ];
            $phases[] = new PricingPhase(
                'dated split', PhaseKind::Future,
                new PhaseBoundary(BoundaryKind::Date, $start->addDays(10)->toDateString()),
                new PhaseBoundary(BoundaryKind::Date, $start->addDays(20)->toDateString()),
                $phases[0]->components,
            );
            $ranges = [
                [0, $start, $start->addMonthsNoOverflow(1)],
                [1, $start->addMonthsNoOverflow(2), $start->addMonthsNoOverflow(6)],
                [2, $start->addMonthsNoOverflow(2), $start->addMonthsNoOverflow(4)],
                [4, $start->addDays(10), $start->addDays(21)],
            ];
            $points = [$start->getTimestamp() => $start, $end->getTimestamp() => $end];
            $cursor = $start->addMonthNoOverflow()->startOfMonth();
            while ($cursor->lessThan($end)) {
                $points[$cursor->getTimestamp()] = $cursor;
                $cursor = $cursor->addMonthNoOverflow();
            }
            for ($month = 1; $month < 12; $month++) {
                $point = $start->addMonthsNoOverflow($month);
                $points[$point->getTimestamp()] = $point;
            }
            foreach ($ranges as [$index, $rangeStart, $rangeEnd]) {
                $points[$rangeStart->getTimestamp()] = $rangeStart;
                $points[$rangeEnd->getTimestamp()] = $rangeEnd;
            }
            ksort($points);
            $points = array_values($points);
            $expected = [];
            $fractions = array_fill(0, 12, 0.0);
            for ($i = 0; $i < count($points) - 1; $i++) {
                $a = $points[$i];
                $b = $points[$i + 1];
                $governing = null;
                foreach ($ranges as [$index, $rangeStart, $rangeEnd]) {
                    if ($rangeStart->lessThanOrEqualTo($a) && $rangeEnd->greaterThanOrEqualTo($b)) {
                        $governing = $index;
                    }
                }
                $monthIndex = (int) $a->month - 1;
                $fraction = max(0.0, min(1.0, $a->diffInDays($b) / (int) $a->daysInMonth));
                $fractions[$monthIndex] += $fraction;
                $expected[] = [$a, $b, $monthIndex, $governing, $fraction];
            }

            $segments = (new PhaseTimelineBuilder)->build($phases, new RecurringScheduleData(false, 'none', null, null, null), $start);
            $this->assertCount(count($expected), $segments);
            foreach ($segments as $i => $segment) {
                [$a, $b, $monthIndex, $governing, $fraction] = $expected[$i];
                $month = 0;
                while ($month < 11 && $a->greaterThanOrEqualTo($start->addMonthsNoOverflow($month + 1))) {
                    $month++;
                }
                $billingDays = $start->addMonthsNoOverflow($month)->diffInDays($start->addMonthsNoOverflow($month + 1));
                $this->assertSame($a->toIso8601String(), $segment->start->toIso8601String());
                $this->assertSame($b->toIso8601String(), $segment->end->toIso8601String());
                $this->assertSame($monthIndex, $segment->monthIndex);
                $this->assertSame($governing, $segment->phaseIndex);
                $this->assertSame($governing !== null, $segment->isCovered());
                $this->assertSame($fraction, $segment->monthFraction());
                $this->assertSame($fraction * (1 / $fractions[$monthIndex]), $segment->annualMonthFraction());
                $this->assertSame($billingDays, $segment->billingMonthDays);
                $this->assertSame($a->diffInDays($b) / $billingDays, $segment->billingMonthFraction());
            }
        }
    }

    public function test_segment_fractions_keep_clamping_signed_duration_and_null_fallback(): void
    {
        foreach ([
            ['2024-02-29', '2024-03-01'],
            ['2024-03-30', '2024-04-01'],
            ['2024-10-26', '2024-10-28'],
            ['2024-01-31', '2024-03-15'],
            ['2024-03-31', '2024-03-30'],
            ['2024-02-29', '2024-02-29'],
            ['2024-03-31 00:30', '2024-03-31 04:30'],
        ] as [$from, $to]) {
            $start = CarbonImmutable::parse($from, 'Europe/Helsinki');
            $end = CarbonImmutable::parse($to, 'Europe/Helsinki');
            $days = $start->diffInDays($end);
            $calendar = max(0.0, min(1.0, $days / (int) $start->daysInMonth));
            foreach ([null, 29.0, -29.0] as $billingDays) {
                $segment = new WindowSegment($start, $end, (int) $start->month - 1, null, 1.125, $billingDays);
                for ($repeat = 0; $repeat < 3; $repeat++) {
                    $this->assertSame($calendar, $segment->monthFraction());
                    $this->assertSame($calendar * 1.125, $segment->annualMonthFraction());
                    $this->assertSame($billingDays === null ? $calendar : $days / $billingDays, $segment->billingMonthFraction());
                }
            }
        }
    }

    public function test_split_segments_keep_their_denominators_and_fractions(): void
    {
        foreach ([['2024-02-01', '2024-02-15', '2024-03-01'], ['2024-03-01', '2024-03-31', '2024-04-01'], ['2024-10-01', '2024-10-27', '2024-11-01']] as [$from, $split, $to]) {
            $a = CarbonImmutable::parse($from, 'Europe/Helsinki');
            $b = CarbonImmutable::parse($split, 'Europe/Helsinki');
            $c = CarbonImmutable::parse($to, 'Europe/Helsinki');
            $whole = new WindowSegment($a, $c, (int) $a->month - 1, 2, 1.025, 30.0);
            $left = new WindowSegment($a, $b, $whole->monthIndex, $whole->phaseIndex, $whole->annualMonthScale, $whole->billingMonthDays);
            $right = new WindowSegment($b, $c, $whole->monthIndex, $whole->phaseIndex, $whole->annualMonthScale, $whole->billingMonthDays);
            foreach (['monthFraction', 'annualMonthFraction', 'billingMonthFraction'] as $method) {
                $this->assertEqualsWithDelta($whole->$method(), $left->$method() + $right->$method(), 1e-15);
            }
        }
    }

    public function test_segment_duration_is_calculated_once_not_on_each_fraction_read(): void
    {
        // A time of day takes CalendarDays' Carbon fallback, so the one duration is countable.
        $start = CountingTimelineDate::parse('2024-03-30 12:00', 'Europe/Helsinki');
        $end = CarbonImmutable::parse('2024-04-01', 'Europe/Helsinki');
        CountingTimelineDate::$dayDiffCalls = 0;
        $segment = new WindowSegment($start, $end, 2, 0, 1.125, 31.0);
        for ($i = 0; $i < 10; $i++) {
            $segment->monthFraction();
            $segment->annualMonthFraction();
            $segment->billingMonthFraction();
        }
        $this->assertSame(1, CountingTimelineDate::$dayDiffCalls);
    }

    public function test_builder_calculates_anniversaries_once_per_window_start(): void
    {
        // The window calendar is cached per exact window start; this start is used by no other test.
        $start = CountingTimelineDate::parse('2031-01-31', 'Europe/Helsinki');
        $none = new RecurringScheduleData(false, 'none', null, null, null);
        CountingTimelineDate::$anniversaryCalls = 0;
        CountingTimelineDate::$dayDiffCalls = 0;

        $first = (new PhaseTimelineBuilder)->build([], $none, $start);
        $coldCalls = CountingTimelineDate::$anniversaryCalls;
        $this->assertGreaterThan(0, $coldCalls);

        $second = (new PhaseTimelineBuilder)->build([], $none, $start);
        $this->assertSame($coldCalls, CountingTimelineDate::$anniversaryCalls);
        $this->assertEquals($first, $second);

        // Midnight-aligned billing months and segments use CalendarDays' integer day count.
        $this->assertSame(0, CountingTimelineDate::$dayDiffCalls);
    }

    public function test_window_calendars_keep_exact_start_identity(): void
    {
        $helsinki = 'Europe/Helsinki';
        $starts = [
            CarbonImmutable::parse('2031-03-31', $helsinki),
            CarbonImmutable::parse('2031-03-31 12:00', $helsinki),
            CarbonImmutable::parse('2031-03-31', $helsinki)->addMicroseconds(1),
            CarbonImmutable::parse('2031-03-31', 'UTC'),
            // The repeated 03:30 of the autumn DST night: same wall time, two instants.
            CarbonImmutable::parse('2026-10-25 00:30', 'UTC')->setTimezone($helsinki),
            CarbonImmutable::parse('2026-10-25 01:30', 'UTC')->setTimezone($helsinki),
        ];
        $builder = new PhaseTimelineBuilder;

        // Interleave and revisit, so a key that drops any part of the start returns another start's months.
        foreach ([...$starts, ...array_reverse($starts)] as $start) {
            $expected = array_map(static fn (int $month) => $start->addMonthsNoOverflow($month), range(0, 12));
            $this->assertEquals($expected, $builder->anniversaries($start), (string) $start->toIso8601ZuluString('microsecond'));
        }
    }

    public function test_window_calendar_cache_stays_bounded(): void
    {
        $builder = new PhaseTimelineBuilder;
        $first = CountingTimelineDate::parse('2033-01-01', 'Europe/Helsinki');
        CountingTimelineDate::$anniversaryCalls = 0;
        $builder->anniversaries($first);
        $coldCalls = CountingTimelineDate::$anniversaryCalls;

        // 64 more distinct starts cannot fit beside the first in a 64-entry cache.
        for ($day = 1; $day <= 64; $day++) {
            $builder->anniversaries(CarbonImmutable::parse('2033-01-01', 'Europe/Helsinki')->addDays($day));
        }

        CountingTimelineDate::$anniversaryCalls = 0;
        $again = $builder->anniversaries($first);
        $this->assertSame($coldCalls, CountingTimelineDate::$anniversaryCalls, 'the first start was evicted and recomputed');
        $this->assertEquals(array_map(static fn (int $month) => $first->addMonthsNoOverflow($month), range(0, 12)), $again);
    }

    private function phase(int $start, int $end, bool $known = true): PricingPhase
    {
        return new PricingPhase(
            'test', PhaseKind::CurrentStructured,
            new PhaseBoundary(BoundaryKind::AfterMonths, (string) $start),
            new PhaseBoundary(BoundaryKind::AfterMonths, (string) $end),
            $known ? [new CanonicalComponent(ComponentType::EnergyGeneral, 8.0, null, ComponentUnit::CentsPerKwh, PriceRole::Current)] : [],
        );
    }
}

class CountingTimelineDate extends CarbonImmutable
{
    public static int $dayDiffCalls = 0;

    public static int $anniversaryCalls = 0;

    public function __call(string $method, array $parameters): mixed
    {
        if ($method === 'addMonthsNoOverflow') {
            self::$anniversaryCalls++;
        }

        return parent::__call($method, $parameters);
    }

    public function diffInDays($date = null, bool $absolute = false, bool $utc = false): float
    {
        self::$dayDiffCalls++;

        return parent::diffInDays($date, $absolute, $utc);
    }
}
