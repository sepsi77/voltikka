<?php

namespace Tests\Unit;

use App\Support\DefaultSupplyAreas;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DefaultSupplyAreasTest extends TestCase
{
    /** @param array<string, mixed> $overrides */
    private static function area(string $network, array $overrides = []): array
    {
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

    private static function tariff(float $cents, float $fee, string $from, ?string $to): array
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
        $this->assertSame(12.67, $row['current_tariff']['cents_per_kwh']);
        $this->assertSame(['2026-10-01', '2027-01-01'], array_column($row['tariffs'], 'valid_from'));
    }

    public function test_open_ended_tariff_covers_the_reference_date_and_has_no_separate_current_tariff(): void
    {
        $row = (new DefaultSupplyAreas(self::data([self::area('O Verkko', [
            'tariffs' => [self::tariff(11.0, 4.0, '2026-06-01', null)],
        ])])))->rows()[0];

        $this->assertSame(11.0, $row['headline_tariff']['cents_per_kwh']);
        $this->assertNull($row['headline_tariff']['valid_to']);
        $this->assertTrue($row['headline_covers_reference_date']);
        $this->assertNull($row['current_tariff']);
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
        $this->assertNull($row['current_tariff']);
        // 12 c × 5000 / 100 + 12 × 3.5 = 600 + 42
        $this->assertEqualsWithDelta(642.0, $row['presets'][5000]['annual_cost_eur'], 1e-9);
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

        $whole = $areas->forMunicipality('905');
        $this->assertSame(['Vaasa Verkko'], array_column($whole['whole'], 'network_company'));
        $this->assertSame([], $whole['partial']);

        $split = $areas->forMunicipality('049');
        $this->assertSame([], $split['whole']);
        $this->assertSame(['Iso Verkko', 'Pieni Verkko'], array_column($split['partial'], 'network_company'));

        $partial = $areas->forMunicipality('499');
        $this->assertSame([], $partial['whole']);
        $this->assertSame(['Iso Verkko', 'Vaasa Verkko'], array_column($partial['partial'], 'network_company'));

        $this->assertSame(['whole' => [], 'partial' => []], $areas->forMunicipality('837'));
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
            'missing valid_from' => [self::data([self::area('M Verkko', ['tariffs' => [['valid_from' => null] + $tariff]])]), 'tariffs[0] field valid_from'],
            'integer municipality code' => [self::data([self::area('M Verkko', ['municipality_codes' => [91]])]), 'field municipality_codes'],
            'short municipality code' => [self::data([self::area('M Verkko', ['partial_municipality_codes' => ['91']])]), 'field partial_municipality_codes'],
            'only future tariffs' => [self::data([self::area('M Verkko', ['tariffs' => [self::tariff(10.0, 5.0, '2027-02-01', null)]])]), 'areas[0] (M Verkko) has no tariff starting on or before'],
            'comparator total without check date' => [['comparator' => ['checked_on' => null] + self::data([self::area('Ok Verkko')])['comparator']] + self::data([self::area('Ok Verkko')]), 'comparator.checked_on is required'],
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
