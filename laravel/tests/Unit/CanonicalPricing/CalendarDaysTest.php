<?php

namespace Tests\Unit\CanonicalPricing;

use App\Services\CanonicalPricing\Support\CalendarDays;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class CalendarDaysTest extends TestCase
{
    public function test_midnight_pairs_equal_carbon_across_helsinki_dst_and_month_ends(): void
    {
        $days = [];
        for ($day = CarbonImmutable::parse('2026-01-25', 'Europe/Helsinki'); $day->lessThan(CarbonImmutable::parse('2027-04-10', 'Europe/Helsinki')); $day = $day->addDay()) {
            $days[] = $day;
        }

        // Every pair up to 70 days apart in both directions spans both 2026 DST changes,
        // 23 and 25-hour days, month ends and the year end.
        foreach ($days as $i => $from) {
            foreach (array_slice($days, max(0, $i - 70), 141) as $to) {
                $this->assertSame($from->diffInDays($to), CalendarDays::between($from, $to), "{$from} -> {$to}");
            }
        }
    }

    public function test_other_pairs_use_carbon_including_fractions_and_mixed_timezones(): void
    {
        $helsinki = 'Europe/Helsinki';
        $pairs = [
            [CarbonImmutable::parse('2026-03-29 03:00', $helsinki), CarbonImmutable::parse('2026-04-01', $helsinki)],
            [CarbonImmutable::parse('2026-10-25', $helsinki)->addMicroseconds(5), CarbonImmutable::parse('2026-11-01', $helsinki)],
            [CarbonImmutable::parse('2026-10-25', $helsinki), CarbonImmutable::parse('2026-11-01', 'UTC')],
            [CarbonImmutable::parse('2026-11-01', $helsinki)->utc(), CarbonImmutable::parse('2026-12-01', $helsinki)->utc()],
            // gmmktime() remaps years 0-100, so early years use Carbon.
            [CarbonImmutable::parse('0100-02-28', 'UTC'), CarbonImmutable::parse('0100-03-01', 'UTC')],
            [CarbonImmutable::parse('1969-12-31', $helsinki), CarbonImmutable::parse('1970-03-01', $helsinki)],
        ];

        foreach ($pairs as [$a, $b]) {
            $this->assertSame($a->diffInDays($b), CalendarDays::between($a, $b), "{$a} -> {$b}");
            $this->assertSame($b->diffInDays($a), CalendarDays::between($b, $a), "{$b} -> {$a}");
        }
    }
}
