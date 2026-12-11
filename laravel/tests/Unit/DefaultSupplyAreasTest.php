<?php

namespace Tests\Unit;

use App\Support\DefaultSupplyAreas;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DefaultSupplyAreasTest extends TestCase
{
    /**
     * A row with listed municipalities gets a municipality source unless the overrides set one.
     *
     * @param  array<string, mixed>  $overrides
     */
    private static function area(string $network, array $overrides = []): array
    {
        $listed = ($overrides['municipality_codes'] ?? []) !== [] || ($overrides['partial_municipality_codes'] ?? []) !== [];
        if ($listed && ! array_key_exists('municipalities_source_url', $overrides) && ! array_key_exists('municipalities_checked_on', $overrides)) {
            $overrides += ['municipalities_source_url' => 'https://example.fi/kunnat', 'municipalities_checked_on' => '2026-12-11'];
        }

        return [
            'network_company' => $network,
            'seller' => "{$network} Myynti Oy",
            'product' => 'Toimitusvelvollinen yleissähkö',
            'contract_id' => null,
            'municipality_codes' => [],
            'partial_municipality_codes' => [],
            'tariffs' => [
                ['cents_per_kwh' => 10.0, 'eur_per_month' => 5.0, 'valid_from' => '2026-10-01', 'valid_to' => null],
            ],
            'source_url' => 'https://example.fi/toimitusvelvollinen',
            'checked_on' => '2026-12-11',
            ...$overrides,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $areas
     * @param  array<int, float|null>  $totals
     */
    private static function data(array $areas, array $totals = [2000 => 300.0, 5000 => 600.0, 18000 => 2000.0]): array
    {
        $presets = [];
        foreach ([2000, 5000, 18000] as $kwh) {
            $total = $totals[$kwh] ?? null;
            $presets[$kwh] = $total === null
                ? ['contract_id' => null, 'contract_name' => null, 'seller' => null, 'total_eur' => null, 'source' => null]
                : ['contract_id' => 'x', 'contract_name' => 'Halpa 12 kk', 'seller' => 'Halpa Oy', 'total_eur' => $total, 'source' => 'https://example.fi/ehdot'];
        }

        return [
            'reference_date' => '2027-01-01',
            'comparator' => ['checked_on' => '2026-12-14', 'presets' => $presets],
            'areas' => $areas,
        ];
    }

    private static function tariff(float $cents, float $fee, ?string $from, ?string $to): array
    {
        return ['cents_per_kwh' => $cents, 'eur_per_month' => $fee, 'valid_from' => $from, 'valid_to' => $to];
    }

    /** @return array<string, array<string, mixed>> keyed by network company */
    private static function byNetwork(DefaultSupplyAreas $areas): array
    {
        return array_column($areas->rows(), null, 'network_company');
    }

    public function test_annual_cost_and_torkkumaksu_match_hand_arithmetic_and_rows_sort_by_5000_kwh(): void
    {
        $areas = new DefaultSupplyAreas(self::data([
            self::area('B Verkko', ['tariffs' => [self::tariff(9.99, 3.00, '2027-01-01', null)]]),
            self::area('A Verkko', ['tariffs' => [self::tariff(18.50, 4.90, '2027-01-01', '2027-03-31')]]),
            self::area('C Verkko', ['tariffs' => [self::tariff(14.20, 5.50, '2026-07-01', null)]]),
        ]));

        // Hand arithmetic, comparator 300 / 600 / 2000 €:
        // A: 18.50 c, 4.90 €/kk → 370 + 58.8 = 428.8; 925 + 58.8 = 983.8; 3330 + 58.8 = 3388.8
        // B:  9.99 c, 3.00 €/kk → 199.8 + 36 = 235.8; 499.5 + 36 = 535.5; 1798.2 + 36 = 1834.2
        // C: 14.20 c, 5.50 €/kk → 284 + 66 = 350; 710 + 66 = 776; 2556 + 66 = 2622
        $expected = [
            'A Verkko' => [
                2000 => [428.8, 429, 128.8, 129, true],
                5000 => [983.8, 984, 383.8, 384, true],
                18000 => [3388.8, 3389, 1388.8, 1389, true],
            ],
            'B Verkko' => [
                2000 => [235.8, 236, -64.2, -64, false],
                5000 => [535.5, 536, -64.5, -65, false],
                18000 => [1834.2, 1834, -165.8, -166, false],
            ],
            'C Verkko' => [
                2000 => [350.0, 350, 50.0, 50, true],
                5000 => [776.0, 776, 176.0, 176, true],
                18000 => [2622.0, 2622, 622.0, 622, true],
            ],
        ];

        $rows = self::byNetwork($areas);
        foreach ($expected as $network => $presets) {
            foreach ($presets as $kwh => [$annual, $annualDisplay, $torkku, $torkkuDisplay, $positive]) {
                $figures = $rows[$network]['presets'][$kwh];
                $this->assertEqualsWithDelta($annual, $figures['annual_cost_eur'], 1e-9, "{$network} {$kwh} annual");
                $this->assertSame($annualDisplay, $figures['annual_cost_display'], "{$network} {$kwh} annual display");
                $this->assertEqualsWithDelta($torkku, $figures['torkkumaksu_eur'], 1e-9, "{$network} {$kwh} torkkumaksu");
                $this->assertSame($torkkuDisplay, $figures['torkkumaksu_display'], "{$network} {$kwh} torkkumaksu display");
                $this->assertSame($positive, $figures['has_torkkumaksu'], "{$network} {$kwh} positive");
            }
        }

        $this->assertSame(['A Verkko', 'C Verkko', 'B Verkko'], array_column($areas->rows(), 'network_company'));
    }

    public function test_equal_costs_tie_break_by_network_company(): void
    {
        $areas = new DefaultSupplyAreas(self::data([self::area('Ö Verkko'), self::area('Ä Verkko'), self::area('A Verkko')]));

        $this->assertSame(['A Verkko', 'Ä Verkko', 'Ö Verkko'], array_column($areas->rows(), 'network_company'));
    }

    public function test_headline_tariff_is_the_one_in_force_on_the_reference_date(): void
    {
        $areas = new DefaultSupplyAreas(self::data([self::area('V Verkko', [
            'tariffs' => [
                self::tariff(18.50, 4.90, '2027-01-01', '2027-03-31'),
                self::tariff(12.67, 4.90, '2026-10-01', '2026-12-31'),
            ],
        ])]));
        $row = $areas->rows()[0];

        $this->assertSame(18.50, $row['headline_tariff']['cents_per_kwh']);
        $this->assertTrue($row['headline_covers_reference_date']);
        $this->assertSame(12.67, $row['tariff_at_check']['cents_per_kwh']);
        $this->assertSame('2026-12-31', $row['tariff_at_check']['valid_to']);
        $this->assertSame(['2026-10-01', '2027-01-01'], array_column($row['tariffs'], 'valid_from'));
    }

    public function test_open_ended_tariff_covers_the_reference_date_and_has_no_separate_tariff_at_check(): void
    {
        $row = (new DefaultSupplyAreas(self::data([self::area('O Verkko', [
            'tariffs' => [self::tariff(11.0, 4.0, '2026-06-01', null)],
        ])])))->rows()[0];

        $this->assertSame(11.0, $row['headline_tariff']['cents_per_kwh']);
        $this->assertNull($row['headline_tariff']['valid_to']);
        $this->assertTrue($row['headline_covers_reference_date']);
        $this->assertNull($row['tariff_at_check']);
        $this->assertSame([], $row['assumed_periods']);
    }

    public function test_without_a_tariff_on_the_reference_date_the_latest_earlier_tariff_is_flagged(): void
    {
        $row = (new DefaultSupplyAreas(self::data([self::area('E Verkko', [
            'tariffs' => [
                self::tariff(9.0, 3.0, '2026-04-01', '2026-09-30'),
                self::tariff(12.0, 3.5, '2026-10-01', '2026-12-31'),
            ],
        ])])))->rows()[0];

        $this->assertSame(12.0, $row['headline_tariff']['cents_per_kwh']);
        $this->assertFalse($row['headline_covers_reference_date']);
        $this->assertNull($row['tariff_at_check']);
        // 12 c × 5000 / 100 + 12 × 3.5 = 600 + 42
        $this->assertEqualsWithDelta(642.0, $row['presets'][5000]['annual_cost_eur'], 1e-9);
        // The whole window is held, from the reference date.
        $this->assertSame([['from' => '2027-01-01', 'to' => '2027-12-31', 'held_until' => '2026-12-31', 'trailing' => true]], $row['assumed_periods']);
    }

    public function test_annual_cost_sums_the_price_schedule_month_by_month(): void
    {
        $row = (new DefaultSupplyAreas(self::data([self::area('S Verkko', ['tariffs' => [
            self::tariff(14.21, 3.90, '2027-01-01', '2027-03-31'),
            self::tariff(10.79, 3.90, '2027-04-01', null),
        ]])])))->rows()[0];

        // Σ c over the 12 months = 3 × 14.21 + 9 × 10.79 = 139.74; fees 12 × 3.90 = 46.8.
        // 2000: 2000/12 × 1.3974 = 232.9 + 46.8 = 279.7; 5000: 582.25 + 46.8 = 629.05; 18000: 2096.1 + 46.8 = 2142.9
        $this->assertEqualsWithDelta(279.7, $row['presets'][2000]['annual_cost_eur'], 1e-9);
        $this->assertEqualsWithDelta(629.05, $row['presets'][5000]['annual_cost_eur'], 1e-9);
        $this->assertEqualsWithDelta(2142.9, $row['presets'][18000]['annual_cost_eur'], 1e-9);
        $this->assertSame([280, 629, 2143], array_map(fn (int $kwh) => $row['presets'][$kwh]['annual_cost_display'], DefaultSupplyAreas::PRESETS));
        $this->assertSame([], $row['assumed_periods']);
        $this->assertSame(14.21, $row['headline_tariff']['cents_per_kwh']);
    }

    public function test_a_tariff_ending_inside_the_window_is_held_and_flagged(): void
    {
        $row = (new DefaultSupplyAreas(self::data([self::area('H Verkko', [
            'tariffs' => [self::tariff(18.50, 4.90, '2027-01-01', '2027-03-31')],
        ])])))->rows()[0];

        // Held for all 12 months: 18.50 × 50 + 58.8 = 983.8
        $this->assertEqualsWithDelta(983.8, $row['presets'][5000]['annual_cost_eur'], 1e-9);
        $this->assertSame([['from' => '2027-04-01', 'to' => '2027-12-31', 'held_until' => '2027-03-31', 'trailing' => true]], $row['assumed_periods']);
    }

    public function test_a_gap_between_tariffs_holds_the_earlier_tariff(): void
    {
        $row = (new DefaultSupplyAreas(self::data([self::area('G Verkko', [
            'tariffs' => [
                self::tariff(12.0, 3.0, '2027-01-01', '2027-01-31'),
                self::tariff(8.0, 3.0, '2027-04-01', null),
            ],
        ])])))->rows()[0];

        // January, February and March at 12 c (Feb and Mar held), then 9 months at 8 c: Σ c = 108.
        // 5000 × 108 / 1200 = 450 + 36 = 486
        $this->assertEqualsWithDelta(486.0, $row['presets'][5000]['annual_cost_eur'], 1e-9);
        $this->assertSame(486, $row['presets'][5000]['annual_cost_display']);
        // The two held months are disclosed as one interior period.
        $this->assertSame([['from' => '2027-02-01', 'to' => '2027-03-31', 'held_until' => '2027-01-31', 'trailing' => false]], $row['assumed_periods']);
    }

    public function test_an_interior_gap_and_a_trailing_hold_are_two_periods(): void
    {
        $row = (new DefaultSupplyAreas(self::data([self::area('T Verkko', [
            'tariffs' => [
                self::tariff(12.0, 3.0, '2027-01-01', '2027-01-31'),
                self::tariff(8.0, 3.0, '2027-04-01', '2027-09-30'),
            ],
        ])])))->rows()[0];

        $this->assertSame([
            ['from' => '2027-02-01', 'to' => '2027-03-31', 'held_until' => '2027-01-31', 'trailing' => false],
            ['from' => '2027-10-01', 'to' => '2027-12-31', 'held_until' => '2027-09-30', 'trailing' => true],
        ], $row['assumed_periods']);
    }

    public function test_a_fee_change_inside_the_window_is_summed_month_by_month(): void
    {
        $row = (new DefaultSupplyAreas(self::data([self::area('F Verkko', ['tariffs' => [
            self::tariff(10.0, 3.0, '2026-10-01', '2027-06-30'),
            self::tariff(10.0, 6.0, '2027-07-01', null),
        ]])])))->rows()[0];

        // Energy 10 c all year; fees 6 × 3 + 6 × 6 = 54. A headline-fee shortcut would give 36, the last fee 72.
        // 2000: 200 + 54 = 254; 5000: 500 + 54 = 554; 18000: 1800 + 54 = 1854; comparator 300 / 600 / 2000.
        $this->assertSame([254, 554, 1854], array_map(fn (int $kwh) => $row['presets'][$kwh]['annual_cost_display'], DefaultSupplyAreas::PRESETS));
        $this->assertSame([-46, -46, -146], array_map(fn (int $kwh) => $row['presets'][$kwh]['torkkumaksu_display'], DefaultSupplyAreas::PRESETS));
        $this->assertSame([], $row['assumed_periods']);
    }

    public function test_a_null_start_tariff_counts_from_the_start_of_the_window(): void
    {
        // Start not published, in force on checked_on (2026-12-11) until 28.2.2027; 8 c from March.
        // Σ c = 2 × 12 + 10 × 8 = 104; 5000 × 104 / 1200 = 433.333… + 12 × 3 = 469.333… → 469.
        $row = (new DefaultSupplyAreas(self::data([self::area('N Verkko', ['tariffs' => [
            self::tariff(8.0, 3.0, '2027-03-01', null),
            self::tariff(12.0, 3.0, null, '2027-02-28'),
        ]])])))->rows()[0];

        $this->assertEqualsWithDelta(469.333333, $row['presets'][5000]['annual_cost_eur'], 1e-9);
        $this->assertSame(469, $row['presets'][5000]['annual_cost_display']);
        $this->assertSame([null, '2027-03-01'], array_column($row['tariffs'], 'valid_from'));
        $this->assertSame(12.0, $row['headline_tariff']['cents_per_kwh']);
        $this->assertTrue($row['headline_covers_reference_date']);
        $this->assertNull($row['tariff_at_check']);
        $this->assertSame([], $row['assumed_periods']);
    }

    public function test_a_null_start_tariff_followed_by_an_announced_tariff(): void
    {
        $row = (new DefaultSupplyAreas(self::data([self::area('V Verkko', ['tariffs' => [
            self::tariff(12.67, 4.90, null, '2026-12-31'),
            self::tariff(18.50, 4.90, '2027-01-01', null),
        ]])])))->rows()[0];

        // The window is all 18.50 c: 18.50 × 50 + 58.8 = 983.8 → 984; the null-start tariff is the check-date tariff.
        $this->assertEqualsWithDelta(983.8, $row['presets'][5000]['annual_cost_eur'], 1e-9);
        $this->assertSame(984, $row['presets'][5000]['annual_cost_display']);
        $this->assertSame(18.50, $row['headline_tariff']['cents_per_kwh']);
        $this->assertSame(12.67, $row['tariff_at_check']['cents_per_kwh']);
        $this->assertNull($row['tariff_at_check']['valid_from']);
        $this->assertSame([], $row['assumed_periods']);
    }

    public function test_an_open_null_start_tariff_gives_the_single_rate_formula(): void
    {
        $row = (new DefaultSupplyAreas(self::data([self::area('O Verkko', [
            'tariffs' => [self::tariff(10.0, 5.0, null, null)],
        ])])))->rows()[0];

        // 10 × 50 + 60 = 560
        $this->assertEqualsWithDelta(560.0, $row['presets'][5000]['annual_cost_eur'], 1e-9);
        $this->assertTrue($row['headline_covers_reference_date']);
        $this->assertNull($row['tariff_at_check']);
        $this->assertSame([], $row['assumed_periods']);
    }

    public function test_a_null_start_tariff_ending_before_the_reference_date_is_held(): void
    {
        $row = (new DefaultSupplyAreas(self::data([self::area('E Verkko', [
            'tariffs' => [self::tariff(12.0, 3.0, null, '2026-12-31')],
        ])])))->rows()[0];

        $this->assertFalse($row['headline_covers_reference_date']);
        $this->assertSame([['from' => '2027-01-01', 'to' => '2027-12-31', 'held_until' => '2026-12-31', 'trailing' => true]], $row['assumed_periods']);
    }

    public function test_one_open_ended_tariff_gives_the_single_rate_formula(): void
    {
        $row = (new DefaultSupplyAreas(self::data([self::area('O Verkko', [
            'tariffs' => [self::tariff(9.99, 3.00, '2026-10-01', null)],
        ])])))->rows()[0];

        // 9.99 × 50 + 36 = 535.5 exactly, so euros() rounds it up to 536.
        $this->assertSame(535.5, $row['presets'][5000]['annual_cost_eur']);
        $this->assertSame(536, $row['presets'][5000]['annual_cost_display']);
        $this->assertSame([], $row['assumed_periods']);
    }

    public function test_a_per_year_fee_counts_one_twelfth_a_month(): void
    {
        $row = (new DefaultSupplyAreas(self::data([self::area('Y Verkko', [
            'tariffs' => [['cents_per_kwh' => 10.0, 'eur_per_year' => 36.44, 'valid_from' => '2026-10-01', 'valid_to' => null]],
        ])])))->rows()[0];

        // 10 × 50 + 36.44 = 536.44
        $this->assertEqualsWithDelta(536.44, $row['presets'][5000]['annual_cost_eur'], 1e-9);
        $this->assertNull($row['headline_tariff']['eur_per_month']);
        $this->assertSame(36.44, $row['headline_tariff']['eur_per_year']);
        $this->assertEqualsWithDelta(36.44 / 12, $row['headline_tariff']['monthly_fee_eur'], 1e-12);
    }

    public function test_municipality_source_is_exposed_and_null_for_empty_lists(): void
    {
        $rows = array_column((new DefaultSupplyAreas(self::data([
            self::area('L Verkko', ['municipality_codes' => ['905']]),
            self::area('E Verkko'),
        ])))->rows(), null, 'network_company');

        $this->assertSame(['https://example.fi/kunnat', '2026-12-11'], [$rows['L Verkko']['municipalities_source_url'], $rows['L Verkko']['municipalities_checked_on']]);
        $this->assertSame([null, null], [$rows['E Verkko']['municipalities_source_url'], $rows['E Verkko']['municipalities_checked_on']]);
    }

    public function test_note_is_trimmed_and_optional(): void
    {
        $areas = new DefaultSupplyAreas(self::data([
            self::area('N Verkko', ['note' => '  Kulutusvaikutus ei ole mukana. ']),
            self::area('M Verkko'),
        ]));

        $this->assertSame(['M Verkko' => null, 'N Verkko' => 'Kulutusvaikutus ei ole mukana.'], array_column($areas->rows(), 'note', 'network_company'));
    }

    public function test_pending_comparator_preset_gives_no_torkkumaksu(): void
    {
        $areas = new DefaultSupplyAreas(self::data([self::area('P Verkko')], [2000 => 100.0, 5000 => null, 18000 => null]));
        $presets = $areas->rows()[0]['presets'];

        // 10 c × 2000 / 100 + 60 = 260; minus 100
        $this->assertEqualsWithDelta(160.0, $presets[2000]['torkkumaksu_eur'], 1e-9);
        $this->assertTrue($presets[2000]['has_torkkumaksu']);
        foreach ([5000, 18000] as $kwh) {
            $this->assertNull($presets[$kwh]['torkkumaksu_eur']);
            $this->assertNull($presets[$kwh]['torkkumaksu_display']);
            $this->assertNull($presets[$kwh]['has_torkkumaksu']);
        }
        $this->assertNull($areas->comparator(5000)['total_eur']);
        $this->assertSame('2026-12-14', $areas->comparatorCheckedOn());
        $this->assertSame('2027-01-01', $areas->referenceDate());
    }

    public function test_default_equal_to_comparator_has_no_torkkumaksu(): void
    {
        // 10 c × 5000 / 100 + 60 = 560
        $row = (new DefaultSupplyAreas(self::data([self::area('Z Verkko')], [2000 => 300.0, 5000 => 560.0, 18000 => 2000.0])))->rows()[0];

        $this->assertEqualsWithDelta(0.0, $row['presets'][5000]['torkkumaksu_eur'], 1e-9);
        $this->assertFalse($row['presets'][5000]['has_torkkumaksu']);
    }

    public function test_torkkumaksu_under_half_a_euro_is_no_torkkumaksu_and_half_a_euro_is(): void
    {
        // 10 c × 2000 / 100 + 60 = 260 → 260 − 259.7 = 0.3 (rounds to 0); 5000: 560 − 559.5 = 0.5 (rounds to 1)
        $presets = (new DefaultSupplyAreas(self::data([self::area('R Verkko')], [2000 => 259.7, 5000 => 559.5, 18000 => 2000.0])))->rows()[0]['presets'];

        $this->assertEqualsWithDelta(0.3, $presets[2000]['torkkumaksu_eur'], 1e-9);
        $this->assertSame(0, $presets[2000]['torkkumaksu_display']);
        $this->assertFalse($presets[2000]['has_torkkumaksu']);
        $this->assertEqualsWithDelta(0.5, $presets[5000]['torkkumaksu_eur'], 1e-9);
        $this->assertSame(1, $presets[5000]['torkkumaksu_display']);
        $this->assertTrue($presets[5000]['has_torkkumaksu']);
    }

    public function test_an_exact_half_euro_torkkumaksu_survives_float_noise(): void
    {
        // 10 c + 12.30 €/v at 5,000 kWh = 512.30; against 511.80 the difference is exactly 0.50 → 1 €.
        // Unrounded, 512.3 − 511.8 is 0.49999999999994 in floating point and would round to 0.
        $row = (new DefaultSupplyAreas(self::data([self::area('H Verkko', [
            'tariffs' => [['cents_per_kwh' => 10.0, 'eur_per_year' => 12.30, 'valid_from' => '2026-10-01', 'valid_to' => null]],
        ])], [2000 => 300.0, 5000 => 511.80, 18000 => 2000.0])))->rows()[0];

        $this->assertSame(512, $row['presets'][5000]['annual_cost_display']);
        $this->assertSame(0.5, $row['presets'][5000]['torkkumaksu_eur']);
        $this->assertSame(1, $row['presets'][5000]['torkkumaksu_display']);
        $this->assertTrue($row['presets'][5000]['has_torkkumaksu']);
    }

    public function test_for_municipality_whole_split_partial_and_none(): void
    {
        $areas = new DefaultSupplyAreas(self::data([
            self::area('Vaasa Verkko', ['municipality_codes' => ['905'], 'partial_municipality_codes' => ['499']]),
            self::area('Iso Verkko', [
                'municipality_codes' => ['091', '049'],
                'partial_municipality_codes' => ['499'],
                'tariffs' => [self::tariff(20.0, 5.0, '2026-10-01', null)],
            ]),
            self::area('Pieni Verkko', ['municipality_codes' => ['049']]),
        ]));

        $match = fn (string $code) => [$areas->forMunicipality($code)['status'], array_column($areas->forMunicipality($code)['rows'], 'network_company')];

        $this->assertSame(['whole', ['Vaasa Verkko']], $match('905'));
        // Two whole claimants: split, in table order (Iso is the dearer row).
        $this->assertSame(['split', ['Iso Verkko', 'Pieni Verkko']], $match('049'));
        // Two partial claimants.
        $this->assertSame(['split', ['Iso Verkko', 'Vaasa Verkko']], $match('499'));
        $this->assertSame(['none', []], $match('837'));
        // The matcher pads the code itself; anything but 1–3 digits matches nothing.
        $this->assertSame(['whole', ['Iso Verkko']], $match('91'));
        $this->assertSame(['whole', ['Iso Verkko']], $match(' 091 '));
        $this->assertSame(['none', []], $match('0091'));
        $this->assertSame(['none', []], $match(''));
        $this->assertSame(['none', []], $match('9a'));
    }

    public function test_for_municipality_mixed_whole_and_partial_is_split_in_table_order(): void
    {
        $areas = new DefaultSupplyAreas(self::data([
            self::area('Halpa Verkko', ['municipality_codes' => ['564'], 'tariffs' => [self::tariff(8.0, 3.0, '2026-10-01', null)]]),
            self::area('Kallis Verkko', ['partial_municipality_codes' => ['564'], 'tariffs' => [self::tariff(20.0, 5.0, '2026-10-01', null)]]),
        ]));

        $match = $areas->forMunicipality('564');
        $this->assertSame('split', $match['status']);
        // Table order (dearest first), not whole claimant first.
        $this->assertSame(['Kallis Verkko', 'Halpa Verkko'], array_column($match['rows'], 'network_company'));
    }

    public function test_last_checked_on_is_the_latest_check_date_in_the_data(): void
    {
        // Rows checked 11.12. and 20.12., municipalities 22.12.; comparator 14.12.
        $areas = new DefaultSupplyAreas(self::data([
            self::area('Alfa Verkko Oy'),
            self::area('Beta Verkko Oy', ['checked_on' => '2026-12-20', 'municipality_codes' => ['905'], 'municipalities_source_url' => 'https://example.fi/kunnat', 'municipalities_checked_on' => '2026-12-22']),
        ]));
        $this->assertSame('2026-12-22', $areas->lastCheckedOn());

        // A comparator checked after every row wins; the reference date is not a check date.
        $data = self::data([self::area('Alfa Verkko Oy')]);
        $data['comparator']['checked_on'] = '2026-12-30';
        $this->assertSame('2026-12-30', (new DefaultSupplyAreas($data))->lastCheckedOn());

        // No rows and a pending comparator: no check date.
        $empty = self::data([], [2000 => null, 5000 => null, 18000 => null]);
        $empty['comparator']['checked_on'] = null;
        $this->assertNull((new DefaultSupplyAreas($empty))->lastCheckedOn());
    }

    public function test_production_data_file_is_complete(): void
    {
        $areas = $this->app->make(DefaultSupplyAreas::class);

        $this->assertSame($areas, $this->app->make(DefaultSupplyAreas::class));
        $this->assertNotEmpty($areas->rows());
        foreach ($areas->rows() as $row) {
            $this->assertMatchesRegularExpression('#^https://#', $row['source_url'], $row['network_company']);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $row['checked_on'], $row['network_company']);
            $this->assertLessThanOrEqual($areas->referenceDate(), $row['headline_tariff']['valid_from'], $row['network_company']);
            $this->assertNotSame('', $row['seller']);
            $this->assertNotSame('', $row['product']);
            if ($row['municipality_codes'] !== [] || $row['partial_municipality_codes'] !== []) {
                $this->assertMatchesRegularExpression('#^https://#', $row['municipalities_source_url'], $row['network_company']);
                $this->assertNotNull($row['municipalities_checked_on'], $row['network_company']);
            }
        }
        $vaasa = array_column($areas->rows(), null, 'network_company')['Vaasan Sähköverkko Oy'] ?? null;
        if ($vaasa !== null && $vaasa['tariffs'][count($vaasa['tariffs']) - 1]['valid_to'] === '2027-03-31') {
            $this->assertSame('2027-03-31', end($vaasa['assumed_periods'])['held_until']);
        }
        foreach (DefaultSupplyAreas::PRESETS as $kwh) {
            $comparator = $areas->comparator($kwh);
            if ($comparator['total_eur'] !== null) {
                $this->assertNotNull($areas->comparatorCheckedOn());
                $this->assertNotEmpty($comparator['source']);
            }
        }
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function malformedData(): array
    {
        $tariff = self::tariff(10.0, 5.0, '2026-10-01', null);

        return [
            'missing seller' => [self::data([self::area('M Verkko', ['seller' => ''])]), 'areas[0] (M Verkko) field seller'],
            'missing product' => [self::data([self::area('M Verkko', ['product' => null])]), 'areas[0] (M Verkko) field product'],
            'missing network company' => [self::data([self::area('M Verkko', ['network_company' => ' '])]), 'areas[0] field network_company'],
            'bad source url' => [self::data([self::area('M Verkko', ['source_url' => 'vaasansahko.fi'])]), 'areas[0] (M Verkko) field source_url'],
            'bad checked_on' => [self::data([self::area('M Verkko', ['checked_on' => '11.12.2026'])]), 'areas[0] (M Verkko) field checked_on'],
            'no tariffs' => [self::data([self::area('M Verkko', ['tariffs' => []])]), 'areas[0] (M Verkko) field tariffs'],
            'string price' => [self::data([self::area('M Verkko', ['tariffs' => [['cents_per_kwh' => '10,0'] + $tariff]])]), 'tariffs[0] field cents_per_kwh'],
            'missing fee' => [self::data([self::area('M Verkko', ['tariffs' => [array_diff_key($tariff, ['eur_per_month' => 0])]])]), 'tariffs[0] field eur_per_month'],
            'missing valid_from' => [self::data([self::area('M Verkko', ['tariffs' => [array_diff_key($tariff, ['valid_from' => 0])]])]), 'tariffs[0] field valid_from is missing'],
            'two null starts' => [self::data([self::area('M Verkko', ['tariffs' => [
                self::tariff(10.0, 5.0, null, '2026-12-31'),
                self::tariff(11.0, 5.0, null, null),
            ]])]), 'areas[0] (M Verkko) field valid_from: at most one'],
            'null start not the earliest' => [self::data([self::area('M Verkko', ['tariffs' => [
                self::tariff(10.0, 5.0, '2026-01-01', '2026-06-30'),
                self::tariff(11.0, 5.0, null, '2026-12-31'),
            ]])]), 'areas[0] (M Verkko) field valid_from: the tariff with a null valid_from must be the earliest'],
            'open null start before a later tariff' => [self::data([self::area('M Verkko', ['tariffs' => [
                self::tariff(10.0, 5.0, null, null),
                self::tariff(11.0, 5.0, '2027-01-01', null),
            ]])]), 'the tariff with a null valid_from must be the earliest'],
            'null start ending before checked_on' => [self::data([self::area('M Verkko', ['tariffs' => [
                self::tariff(10.0, 5.0, null, '2026-11-30'),
                self::tariff(11.0, 5.0, '2026-12-01', null),
            ]])]), 'areas[0] (M Verkko) tariffs[0] field valid_to: a tariff with a null valid_from must be in force on checked_on 2026-12-11'],
            'integer municipality code' => [self::data([self::area('M Verkko', ['municipality_codes' => [91]])]), 'field municipality_codes'],
            'short municipality code' => [self::data([self::area('M Verkko', ['partial_municipality_codes' => ['91']])]), 'field partial_municipality_codes'],
            'municipality code with a newline' => [self::data([self::area('M Verkko', ['municipality_codes' => ["091\n"]])]), 'field municipality_codes'],
            'partial code with a newline' => [self::data([self::area('M Verkko', ['partial_municipality_codes' => ["091\n"]])]), 'field partial_municipality_codes'],
            'source url with a newline' => [self::data([self::area('M Verkko', ['source_url' => "https://example.fi/x\n"])]), 'areas[0] (M Verkko) field source_url'],
            'municipality source url with a newline' => [self::data([self::area('M Verkko', ['municipality_codes' => ['905'], 'municipalities_source_url' => "https://example.fi/kunnat\n", 'municipalities_checked_on' => '2026-12-11'])]), 'field municipalities_source_url must be a URL'],
            'checked_on with a newline' => [self::data([self::area('M Verkko', ['checked_on' => "2026-12-11\n"])]), 'areas[0] (M Verkko) field checked_on'],
            'valid_from with a newline' => [self::data([self::area('M Verkko', ['tariffs' => [['valid_from' => "2026-10-01\n"] + $tariff]])]), 'tariffs[0] field valid_from'],
            'only future tariffs' => [self::data([self::area('M Verkko', ['tariffs' => [self::tariff(10.0, 5.0, '2027-02-01', null)]])]), 'areas[0] (M Verkko) has no tariff starting on or before'],
            'comparator total without check date' => [['comparator' => ['checked_on' => null] + self::data([self::area('Ok Verkko')])['comparator']] + self::data([self::area('Ok Verkko')]), 'comparator.checked_on is required'],
            'both fees' => [self::data([self::area('M Verkko', ['tariffs' => [['eur_per_year' => 36.0] + $tariff]])]), 'tariffs[0] field eur_per_month or eur_per_year: exactly one'],
            'negative year fee' => [self::data([self::area('M Verkko', ['tariffs' => [['eur_per_year' => -1.0, 'eur_per_month' => null] + $tariff]])]), 'tariffs[0] field eur_per_year must not be negative'],
            'mid-month valid_from' => [self::data([self::area('M Verkko', ['tariffs' => [self::tariff(10.0, 5.0, '2026-10-15', null)]])]), 'tariffs[0] field valid_from must be the first day of a month'],
            'mid-month valid_to' => [self::data([self::area('M Verkko', ['tariffs' => [self::tariff(10.0, 5.0, '2026-10-01', '2027-03-30')]])]), 'tariffs[0] field valid_to must be the last day of a month'],
            'reference date mid-month' => [['reference_date' => '2027-01-02'] + self::data([self::area('M Verkko')]), 'reference_date must be the first day of a month'],
            'overlapping tariffs' => [self::data([self::area('M Verkko', ['tariffs' => [
                self::tariff(10.0, 5.0, '2026-10-01', '2027-01-31'),
                self::tariff(11.0, 5.0, '2027-01-01', null),
            ]])]), 'areas[0] (M Verkko) has overlapping tariffs'],
            'open tariff before a later one' => [self::data([self::area('M Verkko', ['tariffs' => [
                self::tariff(10.0, 5.0, '2026-10-01', null),
                self::tariff(11.0, 5.0, '2027-01-01', null),
            ]])]), 'areas[0] (M Verkko) has overlapping tariffs'],
            'duplicate network company' => [self::data([self::area('M Verkko'), self::area('M Verkko')]), 'areas[1] (M Verkko) repeats a network_company'],
            'list without source url' => [self::data([self::area('M Verkko', ['municipality_codes' => ['905'], 'municipalities_source_url' => null, 'municipalities_checked_on' => '2026-12-11'])]), 'areas[0] (M Verkko) field municipalities_source_url must be a URL'],
            'list without check date' => [self::data([self::area('M Verkko', ['partial_municipality_codes' => ['905'], 'municipalities_source_url' => 'https://example.fi/kunnat'])]), 'areas[0] (M Verkko) field municipalities_checked_on'],
            'source with empty lists' => [self::data([self::area('M Verkko', ['municipalities_source_url' => 'https://example.fi/kunnat', 'municipalities_checked_on' => '2026-12-11'])]), 'areas[0] (M Verkko) field municipalities_source_url must be null'],
            'check date with empty lists' => [self::data([self::area('M Verkko', ['municipalities_checked_on' => '2026-12-11'])]), 'areas[0] (M Verkko) field municipalities_checked_on must be null'],
            'empty note' => [self::data([self::area('M Verkko', ['note' => ' '])]), 'areas[0] (M Verkko) field note'],
            'second row named' => [self::data([self::area('Ok Verkko'), self::area('M Verkko', ['seller' => null])]), 'areas[1] (M Verkko) field seller'],
        ];
    }

    #[DataProvider('malformedData')]
    public function test_malformed_data_throws_naming_row_and_field(array $data, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new DefaultSupplyAreas($data);
    }
}
