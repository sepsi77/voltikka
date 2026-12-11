<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\ElectricityContract;
use App\Models\Municipality;
use App\Models\Postcode;
use App\Support\DefaultSupplyAreas;
use App\Support\DefaultSupplyTable;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** /postinumerolotto and /postinumerolotto.csv (VOL-77, U3 + U4) on fixture data. */
class DefaultSupplyPageTest extends TestCase
{
    use RefreshDatabase;

    private const PENDING_NOTE = 'Vertailu halvimpaan määräaikaiseen sopimukseen lisätään, kun se on tarkistettu.';

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            ['905', 'Vaasa'], ['091', 'Helsinki'], ['499', 'Mustasaari'], ['853', 'Turku'], ['837', 'Tampere'], ['564', 'Oulu'],
        ] as [$code, $name]) {
            Municipality::query()->create([
                'code' => $code, 'slug' => Municipality::generateSlug($name), 'name' => $name,
                'name_locative' => $name.'ssa', 'name_genitive' => $name.'n',
            ]);
        }
        foreach ([
            ['65100', 'Vaasa', '905', 'Vaasa'],
            ['00100', 'Helsinki', '091', 'Helsinki'],
            ['65610', 'Mustasaari', '499', 'Mustasaari'],
            ['20100', 'Turku', '853', 'Turku'],
            ['33100', 'Tampere', '837', 'Tampere'],
            ['90100', 'Oulu', '564', 'Oulu'],
        ] as [$postcode, $place, $code, $municipality]) {
            Postcode::query()->create([
                'postcode' => $postcode, 'postcode_fi_name' => $place,
                'municipal_code' => $code, 'municipal_name_fi' => $municipality,
            ]);
        }
    }

    /**
     * Alfa (A): 18.50 c + 4.90 €/kk on the reference date, 12.67 c on the check date; whole 905,
     * partial 499 and 837.
     * Beta (B): 9.99 c + 36.00 €/v (3.00 a month); whole 091 and 853.
     * Gamma (C): 14.20 c + 5.50 €/kk ending 2026-12-31, so the latest earlier tariff; whole 837 and 853.
     * 853 is claimed whole by B and C: a split municipality. 837 is whole in C and partly in A (mixed).
     * Comparator 2,000 kWh: inactive contract; 5,000 and 18,000 kWh: active contract.
     */
    private function bindFixture(bool $comparator): void
    {
        $area = fn (string $network, array $whole, array $partial, array $tariffs, ?string $note = null) => [
            'network_company' => $network,
            'seller' => "{$network} Myynti Oy",
            'product' => 'Toimitusvelvollinen yleissähkö',
            'note' => $note,
            'contract_id' => null,
            'municipality_codes' => $whole,
            'partial_municipality_codes' => $partial,
            'municipalities_source_url' => $whole === [] && $partial === [] ? null : 'https://example.fi/kunnat/'.strtolower(strtok($network, ' ')),
            'municipalities_checked_on' => $whole === [] && $partial === [] ? null : '2026-12-10',
            'tariffs' => $tariffs,
            'source_url' => 'https://example.fi/'.strtolower(strtok($network, ' ')),
            'checked_on' => '2026-12-11',
        ];
        $tariff = fn (float $cents, float $fee, string $from, ?string $to) => [
            'cents_per_kwh' => $cents, 'eur_per_month' => $fee, 'valid_from' => $from, 'valid_to' => $to,
        ];

        $presets = [];
        foreach ([2000 => ['cmp-inactive', 300.0], 5000 => ['cmp-active', 600.0], 18000 => ['cmp-active', 2622.2]] as $kwh => [$id, $total]) {
            $presets[$kwh] = $comparator
                ? ['contract_id' => $id, 'contract_name' => "Halpa {$kwh}", 'seller' => 'Halpa Oy', 'total_eur' => $total, 'source' => 'https://example.fi/ehdot']
                : ['contract_id' => null, 'contract_name' => null, 'seller' => null, 'total_eur' => null, 'source' => null];
        }

        $this->app->instance(DefaultSupplyAreas::class, new DefaultSupplyAreas([
            'reference_date' => '2027-01-01',
            'comparator' => ['checked_on' => $comparator ? '2026-12-14' : null, 'presets' => $presets],
            'areas' => [
                $area('Beta Verkko Oy', ['091', '853'], [], [['cents_per_kwh' => 9.99, 'eur_per_year' => 36.00, 'valid_from' => '2027-01-01', 'valid_to' => null]]),
                $area('Alfa Verkko Oy', ['905'], ['499', '837'], [
                    $tariff(12.67, 4.90, '2026-10-01', '2026-12-31'),
                    $tariff(18.50, 4.90, '2027-01-01', '2027-03-31'),
                ], 'Kulutusvaikutus ei ole mukana.'),
                $area('Gamma Verkko Oy', ['837', '853'], [], [$tariff(14.20, 5.50, '2026-07-01', '2026-12-31')]),
            ],
        ]));
    }

    /**
     * One-row fixture with comparator 250 / 500 / 1800 €, whole Vaasa (905).
     *
     * @param  list<array<string, mixed>>  $tariffs
     */
    private function bindSingle(array $tariffs, string $checkedOn = '2026-12-11'): void
    {
        $presets = [];
        foreach ([2000 => 250.0, 5000 => 500.0, 18000 => 1800.0] as $kwh => $total) {
            $presets[$kwh] = ['contract_id' => null, 'contract_name' => "Halpa {$kwh}", 'seller' => 'Halpa Oy', 'total_eur' => $total, 'source' => 'https://example.fi/ehdot'];
        }
        $this->app->instance(DefaultSupplyAreas::class, new DefaultSupplyAreas([
            'reference_date' => '2027-01-01',
            'comparator' => ['checked_on' => '2026-12-14', 'presets' => $presets],
            'areas' => [[
                'network_company' => 'Yksi Verkko Oy', 'seller' => 'Yksi Myynti Oy', 'product' => 'Toimitusvelvollinen yleissähkö',
                'contract_id' => null, 'municipality_codes' => ['905'], 'partial_municipality_codes' => [],
                'municipalities_source_url' => 'https://example.fi/kunnat', 'municipalities_checked_on' => '2026-12-10',
                'tariffs' => $tariffs, 'source_url' => 'https://example.fi/yksi', 'checked_on' => $checkedOn,
            ]],
        ]));
    }

    /** @return list<array<string, string>> CSV data records keyed by the header */
    private static function csvRecords(string $csv): array
    {
        $lines = array_map('str_getcsv', array_values(array_filter(explode("\n", substr($csv, 3)), fn ($l) => $l !== '' && ! str_starts_with($l, '"#') && ! str_starts_with($l, '#'))));
        $header = array_shift($lines);

        return array_map(fn ($l) => array_combine($header, $l), $lines);
    }

    private static function resultText(TestResponse $response): string
    {
        return self::clean(self::xpath($response)->query('//*[@data-default-supply-result]')->item(0)->textContent);
    }

    private static function clean(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $text)));
    }

    private static function xpath(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());

        return new DOMXPath($document);
    }

    /**
     * The network-area blocks shown on the page, in order: data-field => text. Each preset's
     * "2 000 kWh vuodessa 429 € torkkumaksu 129 €" is split into "Vuodessa, 2 000 kWh" (429 €) and,
     * when shown, "Torkkumaksu, 2 000 kWh" (129 €, or the words when the default is not dearer).
     *
     * @return list<array<string, string>>
     */
    private static function areaRows(TestResponse $response): array
    {
        $xpath = self::xpath($response);
        $rows = [];
        foreach ($xpath->query('//*[@data-default-supply-area]') as $area) {
            $fields = [];
            foreach ($xpath->query('.//*[@data-field]', $area) as $node) {
                $label = self::clean($node->getAttribute('data-field'));
                $text = self::clean($node->textContent);
                if (preg_match('/\A(\d[\d ]*) kWh\z/u', $label) === 1) {
                    preg_match('/\A[\d ]+ kWh vuodessa ([\d ]+ €)\s*(.*)\z/u', $text, $m);
                    $fields["Vuodessa, {$label}"] = $m[1];
                    if ($m[2] !== '') {
                        $fields["Torkkumaksu, {$label}"] = preg_replace('/\Atorkkumaksu /u', '', $m[2]);
                    }

                    continue;
                }
                $fields[$label] = $text;
            }
            $rows[] = $fields;
        }

        return $rows;
    }

    private function assertCanonicalAndRobots(TestResponse $response, ?string $robots): void
    {
        $response->assertSee('<link rel="canonical" href="'.config('app.url').'/postinumerolotto">', false);
        if ($robots === null) {
            $response->assertDontSee('<meta name="robots"', false);
        } else {
            $response->assertSee('<meta name="robots" content="'.$robots.'">', false);
        }
    }

    public function test_page_renders_shell_and_lists_every_row_most_expensive_first(): void
    {
        $this->bindFixture(comparator: false);

        $response = $this->get('/postinumerolotto')->assertOk();

        $this->assertCanonicalAndRobots($response, null);
        $xpath = self::xpath($response);
        $h1 = mb_strtolower(self::clean($xpath->query('//h1')->item(0)->textContent));
        $this->assertSame(1, $xpath->query('//h1')->length);
        preg_match('#<title>([^<]+)</title>#', $response->getContent(), $title);
        foreach ([$h1, mb_strtolower(html_entity_decode($title[1]))] as $heading) {
            $this->assertStringContainsString('sähkön postinumerolotto', $heading);
            $this->assertStringContainsString('toimitusvelvollinen sähkö', $heading);
        }
        $response->assertSee('<meta name="description"', false);

        // The action strip is the first element after the hero section.
        $strip = $xpath->query('//*[@data-page-action-strip]')->item(0);
        $previous = $strip->previousSibling;
        while ($previous !== null && ! $previous instanceof \DOMElement) {
            $previous = $previous->previousSibling;
        }
        $this->assertSame('section', $previous->nodeName);
        $this->assertStringContainsString('vk-lr-hero', $previous->getAttribute('class'));
        $response->assertSee('https://news.google.com/swg/js/v1/publisher.js', false);
        $response->assertSee('data-feedback-page-type="default_supply"', false);

        $rows = self::areaRows($response);
        $this->assertSame(['Alfa Verkko Oy', 'Gamma Verkko Oy', 'Beta Verkko Oy'], array_column($rows, 'Verkkoalue'));
        $this->assertSame('Vaasa, Mustasaari (osa), Tampere (osa)', $rows[0]['Kunnat']);
        $this->assertSame('Tampere, Turku', $rows[1]['Kunnat']);
        $response->assertSee('<a href="https://example.fi/kunnat/alfa" rel="nofollow noopener" target="_blank"', false);
        $this->assertSame('Toimitusvelvollinen myyjä on Beta Verkko Oy Myynti Oy ja sopimus Toimitusvelvollinen yleissähkö: 9,99 c/kWh ja 36,00 €/v, voimassa 1.1.2027.', $rows[2]['Myyjä ja sopimus']);
        $this->assertSame('Hinta: myyjän sivu, tarkistettu 11.12.2026. Kunnat: verkkoyhtiön sivu, tarkistettu 10.12.2026.', $rows[0]['Lähde']);
        $response->assertSee('<a href="https://example.fi/alfa" rel="nofollow noopener" target="_blank"', false);
        $response->assertSee('href="/postinumerolotto.csv"', false);
        $response->assertSee('<form method="get" action="/postinumerolotto#hae"', false);
        $response->assertSee('id="alueet"', false);
        $response->assertSee('Toimitusvelvollinen sähkö verkkoalueittain</h2>', false);
        $response->assertDontSee('Kaikki 3 verkkoaluetta');
        // The explainer gives the 5,000 kWh range of the listed areas: Beta 536 € to Alfa 984 €.
        $response->assertSee('id="mita-se-on"', false);
        $this->assertStringContainsString('kWh:n vuosikulutuksella 536 eurosta 984 euroon vuodessa.', self::clean(html_entity_decode($response->getContent())));
        // Stateless: no session cookie on the page.
        $this->assertSame([], $response->headers->getCookies());
    }

    public function test_a_tracking_only_query_is_noindex_without_a_lookup(): void
    {
        $this->bindFixture(comparator: false);
        $response = $this->get('/postinumerolotto?utm_source=x')->assertOk();

        $this->assertCanonicalAndRobots($response, 'noindex,follow');
        $response->assertDontSee('data-default-supply-result', false);
        $this->assertSame(['Alfa Verkko Oy', 'Gamma Verkko Oy', 'Beta Verkko Oy'], array_column(self::areaRows($response), 'Verkkoalue'));
    }

    public function test_annual_costs_match_hand_arithmetic_with_tariff_labels(): void
    {
        $this->bindFixture(comparator: false);
        $rows = self::areaRows($this->get('/postinumerolotto')->assertOk());

        // A: 18.50 × 20 + 58.8 = 428.8; × 50 + 58.8 = 983.8; × 180 + 58.8 = 3388.8
        // C: 14.20 × 20 + 66 = 350; 776; 2622 (tariff before the reference date)
        // B:  9.99 × 20 + 36 = 235.8; 535.5; 1834.2
        $expected = [
            ['429 €', '984 €', '3 389 €'],
            ['350 €', '776 €', '2 622 €'],
            ['236 €', '536 €', '1 834 €'],
        ];
        foreach ($expected as $i => $figures) {
            $this->assertSame($figures, [
                $rows[$i]['Vuodessa, 2 000 kWh'], $rows[$i]['Vuodessa, 5 000 kWh'], $rows[$i]['Vuodessa, 18 000 kWh'],
            ]);
        }

        // The check-date tariff is labelled with its validity, never "nyt", and shown only when it
        // differs from the headline tariff.
        $this->assertStringContainsString('18,50 c/kWh ja 4,90 €/kk, voimassa 1.1.2027.', $rows[0]['Myyjä ja sopimus']);
        $this->assertSame('Hinta voimassa 1.10.–31.12.2026: 12,67 c/kWh ja 4,90 €/kk.', $rows[0]['Tarkistuspäivän hinta']);
        foreach ($rows as $row) {
            $this->assertStringNotContainsString('nyt', $row['Myyjä ja sopimus'].($row['Tarkistuspäivän hinta'] ?? ''));
        }
        // The fallback is labelled by its own validity, not by the check date.
        $this->assertStringContainsString('14,20 c/kWh ja 5,50 €/kk, voimassa 1.7.–31.12.2026 (1.1.2027 alkavaa hintaa ei ollut julkaistu tarkistuspäivänä 11.12.2026).', $rows[1]['Myyjä ja sopimus']);
        $this->assertArrayNotHasKey('Tarkistuspäivän hinta', $rows[1]);
        $this->assertStringContainsString('9,99 c/kWh ja 36,00 €/v, voimassa 1.1.2027.', $rows[2]['Myyjä ja sopimus']);
        $this->assertArrayNotHasKey('Tarkistuspäivän hinta', $rows[2]);

        // Alfa's last tariff ends 31.3.2027 and Gamma's 31.12.2026: both held and labelled; Beta is open.
        $this->assertStringContainsString('hinta tiedossa 31.3.2027 asti; sen jälkeen oletamme saman hinnan', $rows[0]['Myyjä ja sopimus']);
        $this->assertSame('Kulutusvaikutus ei ole mukana.', $rows[0]['Huomio']);
        $this->assertArrayNotHasKey('Huomio', $rows[1]);
        $this->assertStringContainsString('hinta tiedossa 31.12.2026 asti; sen jälkeen oletamme saman hinnan', $rows[1]['Myyjä ja sopimus']);
        $this->assertStringNotContainsString('oletamme', $rows[2]['Myyjä ja sopimus']);
    }

    public function test_an_interior_tariff_gap_is_disclosed_in_list_and_csv(): void
    {
        // 12 c in January, nothing published for February and March, 8 c from April: Feb–Mar hold 12 c.
        // Σ c = 3 × 12 + 9 × 8 = 108; 5000 × 108 / 1200 = 450 + 12 × 3 = 486 €.
        $this->bindSingle([
            ['cents_per_kwh' => 12.0, 'eur_per_month' => 3.0, 'valid_from' => '2027-01-01', 'valid_to' => '2027-01-31'],
            ['cents_per_kwh' => 8.0, 'eur_per_month' => 3.0, 'valid_from' => '2027-04-01', 'valid_to' => null],
        ]);
        $disclosure = '1.2.–31.3.2027 ei julkaistua hintaa; oletamme edellisen hinnan';

        $response = $this->get('/postinumerolotto?postinumero=65100')->assertOk();
        $row = self::areaRows($response)[0];
        $this->assertSame('486 €', $row['Vuodessa, 5 000 kWh']);
        $this->assertStringContainsString($disclosure, $row['Myyjä ja sopimus']);
        $this->assertStringNotContainsString('hinta tiedossa', $row['Myyjä ja sopimus']);
        $this->assertStringContainsString("Vuosikustannus: {$disclosure}.", $row['Myyjä ja sopimus']);

        $record = self::csvRecords($this->get('/postinumerolotto.csv')->assertOk()->streamedContent())[0];
        $this->assertSame(['486', '2027-02-01/2027-03-31', $disclosure], [$record['annual_cost_eur_5000'], $record['assumed_periods'], $record['assumed_prices_note']]);
    }

    public function test_a_null_start_tariff_in_list_and_csv(): void
    {
        // Start of 12.67 c not published (in force on 11.12.2026), 18.50 c from 1.1.2027: 984 € at 5,000 kWh.
        $this->bindSingle([
            ['cents_per_kwh' => 12.67, 'eur_per_month' => 4.90, 'valid_from' => null, 'valid_to' => '2026-12-31'],
            ['cents_per_kwh' => 18.50, 'eur_per_month' => 4.90, 'valid_from' => '2027-01-01', 'valid_to' => null],
        ]);

        $response = $this->get('/postinumerolotto?postinumero=65100')->assertOk();
        $row = self::areaRows($response)[0];
        $this->assertSame('984 €', $row['Vuodessa, 5 000 kWh']);
        $this->assertSame('Hinta voimassa 31.12.2026 asti: 12,67 c/kWh ja 4,90 €/kk.', $row['Tarkistuspäivän hinta']);
        $this->assertStringContainsString('18,50 c/kWh ja 4,90 €/kk, voimassa 1.1.2027.', $row['Myyjä ja sopimus']);

        $csv = $this->get('/postinumerolotto.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('# tariff_valid_from ja tariff_at_check_valid_from: tyhjä = myyjä ei ole julkaissut hinnan alkamispäivää; hinta oli voimassa tarkistuspäivänä (checked_on).', $csv);
        $record = self::csvRecords($csv)[0];
        $this->assertSame(['2027-01-01', '12.67', '', '2026-12-31', '984'], [$record['tariff_valid_from'], $record['tariff_at_check_cents_per_kwh'], $record['tariff_at_check_valid_from'], $record['tariff_at_check_valid_to'], $record['annual_cost_eur_5000']]);
    }

    public function test_a_null_start_tariff_ending_before_the_reference_date_reads_correctly(): void
    {
        // Only tariff: start not published, ends 31.12.2026 → held for the whole window. 12 × 50 + 36 = 636 €.
        $this->bindSingle([['cents_per_kwh' => 12.0, 'eur_per_month' => 3.0, 'valid_from' => null, 'valid_to' => '2026-12-31']]);

        $response = $this->get('/postinumerolotto?postinumero=65100')->assertOk();
        $row = self::areaRows($response)[0];
        $text = $row['Myyjä ja sopimus'];
        $this->assertStringContainsString('12,00 c/kWh ja 3,00 €/kk, voimassa 31.12.2026 asti (1.1.2027 alkavaa hintaa ei ollut julkaistu tarkistuspäivänä 11.12.2026).', $text);
        $this->assertStringContainsString('hinta tiedossa 31.12.2026 asti; sen jälkeen oletamme saman hinnan', $text);
        // The check-date tariff is the headline itself: no second price line.
        $this->assertArrayNotHasKey('Tarkistuspäivän hinta', $row);
        $this->assertSame('636 €', $row['Vuodessa, 5 000 kWh']);

        $record = self::csvRecords($this->get('/postinumerolotto.csv')->assertOk()->streamedContent())[0];
        $this->assertSame(['', '2026-12-31', '0', '2027-01-01/2027-12-31'], [$record['tariff_valid_from'], $record['tariff_valid_to'], $record['tariff_in_force_on_reference_date'], $record['assumed_periods']]);
    }

    public function test_a_fee_change_inside_the_window_through_the_page(): void
    {
        // Energy 10 c all year; fee 3 €/kk to June, 6 €/kk from July: fees 54 €.
        // 254 / 554 / 1854 €, comparator 250 / 500 / 1800 → torkkumaksu 4 / 54 / 54 €.
        $this->bindSingle([
            ['cents_per_kwh' => 10.0, 'eur_per_month' => 3.0, 'valid_from' => '2026-10-01', 'valid_to' => '2027-06-30'],
            ['cents_per_kwh' => 10.0, 'eur_per_month' => 6.0, 'valid_from' => '2027-07-01', 'valid_to' => null],
        ]);

        $row = self::areaRows($this->get('/postinumerolotto')->assertOk())[0];
        $this->assertSame(['254 €', '554 €', '1 854 €'], [$row['Vuodessa, 2 000 kWh'], $row['Vuodessa, 5 000 kWh'], $row['Vuodessa, 18 000 kWh']]);
        $this->assertSame(['4 €', '54 €', '54 €'], [$row['Torkkumaksu, 2 000 kWh'], $row['Torkkumaksu, 5 000 kWh'], $row['Torkkumaksu, 18 000 kWh']]);
        $this->assertStringContainsString('10,00 c/kWh ja 3,00 €/kk, voimassa 1.1.2027.', $row['Myyjä ja sopimus']);
    }

    public function test_a_raw_query_that_normalizes_to_empty_is_still_noindex(): void
    {
        $this->bindFixture(comparator: false);
        $response = $this->get('/postinumerolotto?&&')->assertOk();

        $this->assertCanonicalAndRobots($response, 'noindex,follow');
        $response->assertDontSee('data-default-supply-result', false);
    }

    public function test_a_fallback_checked_after_it_ended_is_labelled_by_its_own_dates(): void
    {
        // 12 c + 3 €/kk 1.6.–31.12.2026, nothing later, checked 10.1.2027: the price was not in
        // force on the check date. Held for the window: 12 × 50 + 36 = 636 €.
        $this->bindSingle([['cents_per_kwh' => 12.0, 'eur_per_month' => 3.0, 'valid_from' => '2026-06-01', 'valid_to' => '2026-12-31']], '2027-01-10');

        $response = $this->get('/postinumerolotto?postinumero=65100')->assertOk();
        $row = self::areaRows($response)[0];
        $this->assertStringContainsString('12,00 c/kWh ja 3,00 €/kk, voimassa 1.6.–31.12.2026 (1.1.2027 alkavaa hintaa ei ollut julkaistu tarkistuspäivänä 10.1.2027).', $row['Myyjä ja sopimus']);
        $this->assertArrayNotHasKey('Tarkistuspäivän hinta', $row);
        $this->assertSame('Hinta: myyjän sivu, tarkistettu 10.1.2027. Kunnat: verkkoyhtiön sivu, tarkistettu 10.12.2026.', $row['Lähde']);
        $this->assertSame('636 €', $row['Vuodessa, 5 000 kWh']);

        // No published tariff covers the check date: the tariff_at_check cells are blank.
        $record = self::csvRecords($this->get('/postinumerolotto.csv')->assertOk()->streamedContent())[0];
        $this->assertSame(['2026-06-01', '2026-12-31', '0', '', '', '', '', ''], [
            $record['tariff_valid_from'], $record['tariff_valid_to'], $record['tariff_in_force_on_reference_date'],
            $record['tariff_at_check_cents_per_kwh'], $record['tariff_at_check_eur_per_month'], $record['tariff_at_check_eur_per_year'],
            $record['tariff_at_check_valid_from'], $record['tariff_at_check_valid_to'],
        ]);
    }

    public function test_a_fallback_that_differs_from_the_check_date_tariff_labels_each_by_its_dates(): void
    {
        // 12 c + 3 €/kk through November, 18 c + 4 €/kk in December, nothing for 1.1.2027, checked
        // 20.11.2026: the headline is December's 18 c, the check-date tariff 12 c.
        // Held for the window: 18 × 50 + 48 = 948 €.
        $this->bindSingle([
            ['cents_per_kwh' => 12.0, 'eur_per_month' => 3.0, 'valid_from' => '2026-06-01', 'valid_to' => '2026-11-30'],
            ['cents_per_kwh' => 18.0, 'eur_per_month' => 4.0, 'valid_from' => '2026-12-01', 'valid_to' => '2026-12-31'],
        ], '2026-11-20');

        $response = $this->get('/postinumerolotto?postinumero=65100')->assertOk();
        $row = self::areaRows($response)[0];
        $this->assertStringContainsString('18,00 c/kWh ja 4,00 €/kk, voimassa 1.12.–31.12.2026 (1.1.2027 alkavaa hintaa ei ollut julkaistu tarkistuspäivänä 20.11.2026).', $row['Myyjä ja sopimus']);
        $this->assertStringNotContainsString('20.11.2026:', $row['Myyjä ja sopimus'].$row['Tarkistuspäivän hinta']);
        $this->assertSame('Hinta voimassa 1.6.–30.11.2026: 12,00 c/kWh ja 3,00 €/kk.', $row['Tarkistuspäivän hinta']);
        $this->assertSame('948 €', $row['Vuodessa, 5 000 kWh']);

        $record = self::csvRecords($this->get('/postinumerolotto.csv')->assertOk()->streamedContent())[0];
        $this->assertSame(['18', '2026-12-01', '2026-12-31', '0', '12', '3', '', '2026-06-01', '2026-11-30'], [
            $record['cents_per_kwh'], $record['tariff_valid_from'], $record['tariff_valid_to'], $record['tariff_in_force_on_reference_date'],
            $record['tariff_at_check_cents_per_kwh'], $record['tariff_at_check_eur_per_month'], $record['tariff_at_check_eur_per_year'],
            $record['tariff_at_check_valid_from'], $record['tariff_at_check_valid_to'],
        ]);
    }

    public function test_an_active_comparator_at_2000_kwh_links_with_its_preset(): void
    {
        Company::query()->create(['name' => 'Halpa Oy', 'name_slug' => 'halpa-oy']);
        ElectricityContract::factory()->forCompany('Halpa Oy')->active()->create(['id' => 'cmp-2000']);
        $presets = [];
        foreach ([2000 => 'cmp-2000', 5000 => null, 18000 => null] as $kwh => $id) {
            $presets[$kwh] = ['contract_id' => $id, 'contract_name' => "Halpa {$kwh}", 'seller' => 'Halpa Oy', 'total_eur' => 300.0, 'source' => 'https://example.fi/ehdot'];
        }
        $this->app->instance(DefaultSupplyAreas::class, new DefaultSupplyAreas([
            'reference_date' => '2027-01-01',
            'comparator' => ['checked_on' => '2026-12-14', 'presets' => $presets],
            'areas' => [[
                'network_company' => 'Yksi Verkko Oy', 'seller' => 'Yksi Myynti Oy', 'product' => 'Toimitusvelvollinen yleissähkö',
                'contract_id' => null, 'municipality_codes' => ['905'], 'partial_municipality_codes' => [],
                'municipalities_source_url' => 'https://example.fi/kunnat', 'municipalities_checked_on' => '2026-12-10',
                'tariffs' => [['cents_per_kwh' => 10.0, 'eur_per_month' => 3.0, 'valid_from' => '2027-01-01', 'valid_to' => null]],
                'source_url' => 'https://example.fi/yksi', 'checked_on' => '2026-12-11',
            ]],
        ]));

        $response = $this->get('/postinumerolotto')->assertOk();
        $response->assertSee('<a href="'.e(route('contract.detail', ['contractId' => 'cmp-2000', 'kulutus' => 2000])).'"', false);
        $this->assertStringContainsString('cmp-2000?kulutus=2000', html_entity_decode($response->getContent()));
    }

    public function test_pending_comparator_shows_no_torkkumaksu_figures_and_one_pending_note(): void
    {
        $this->bindFixture(comparator: false);
        $response = $this->get('/postinumerolotto?postinumero=65100')->assertOk();
        $content = html_entity_decode($response->getContent());

        $this->assertSame(1, substr_count($content, self::PENDING_NOTE));
        $this->assertStringNotContainsString('ds-torkku', $content);
        $this->assertStringNotContainsString('torkkumaksu 0', $content);
        $this->assertStringNotContainsString('Torkkumaksu, vertailu', $content);
        $this->assertStringNotContainsString('Halvin määräaikainen sopimus', $content);
        foreach (self::areaRows($response) as $row) {
            $this->assertEmpty(array_filter(array_keys($row), fn (string $label) => str_starts_with($label, 'Torkkumaksu')));
        }
    }

    public function test_comparator_present_shows_torkkumaksu_dates_and_not_dearer_labels(): void
    {
        Company::query()->create(['name' => 'Halpa Oy', 'name_slug' => 'halpa-oy']);
        ElectricityContract::factory()->forCompany('Halpa Oy')->active()->create(['id' => 'cmp-active']);
        ElectricityContract::factory()->forCompany('Halpa Oy')->create(['id' => 'cmp-inactive']);
        $this->bindFixture(comparator: true);

        $response = $this->get('/postinumerolotto')->assertOk();
        $content = html_entity_decode($response->getContent());
        $rows = self::areaRows($response);

        // Comparator 300 / 600 / 2622.2 €. A: 128.8, 383.8, 766.6; C: 50, 176, −0.2; B: −64.2, −64.5, −788.
        $this->assertSame(['129 €', '384 €', '767 €'], [$rows[0]['Torkkumaksu, 2 000 kWh'], $rows[0]['Torkkumaksu, 5 000 kWh'], $rows[0]['Torkkumaksu, 18 000 kWh']]);
        $this->assertSame(['50 €', '176 €', 'yhtä halpa kuin halvin määräaikainen'], [$rows[1]['Torkkumaksu, 2 000 kWh'], $rows[1]['Torkkumaksu, 5 000 kWh'], $rows[1]['Torkkumaksu, 18 000 kWh']]);
        $this->assertSame(array_fill(0, 3, 'halvempi kuin halvin määräaikainen'), [$rows[2]['Torkkumaksu, 2 000 kWh'], $rows[2]['Torkkumaksu, 5 000 kWh'], $rows[2]['Torkkumaksu, 18 000 kWh']]);

        $this->assertStringContainsString('Torkkumaksu on laskettu halvimman määräaikaisen sopimuksen 14.12.2026 hinnasta.', $content);
        $this->assertStringNotContainsString(self::PENDING_NOTE, $content);
        $this->assertDoesNotMatchRegularExpression('/>\s*(torkkumaksu\s+)?0\s€/u', str_replace("\u{00A0}", ' ', $content));

        // Comparator contracts: the active one is linked with its preset (no parameter at the 5,000 kWh
        // default), the inactive one keeps its figure without a link.
        $response->assertSee('<a href="'.route('contract.detail', 'cmp-active').'"', false);
        $response->assertSee('<a href="'.e(route('contract.detail', ['contractId' => 'cmp-active', 'kulutus' => 18000])).'"', false);
        $this->assertStringContainsString('cmp-active?kulutus=18000', $content);
        $response->assertDontSee('/sahkosopimus/sopimus/cmp-inactive', false);
        $this->assertStringContainsString('Halpa 2000,', $content);
        // Every filled preset shows its saved source, the inactive 2,000 kWh contract included.
        $this->assertSame(3, substr_count($content, '<a href="https://example.fi/ehdot" class="vk-inked-link vk-focus" rel="noopener">example.fi</a>)'));
        $this->assertStringContainsString('koko Suomessa myytävät', $content);
        $this->assertStringContainsString("2\u{00A0}622\u{00A0}€", html_entity_decode($response->getContent(), ENT_QUOTES | ENT_HTML5));
    }

    public function test_lookup_of_a_whole_area_municipality_narrows_the_list_to_that_area(): void
    {
        $this->bindFixture(comparator: true);
        $response = $this->get('/postinumerolotto?postinumero=%2065100%20')->assertOk();

        $this->assertCanonicalAndRobots($response, 'noindex,follow');
        $response->assertSee('data-default-supply-result="whole"', false);
        $text = self::resultText($response);
        $this->assertSame('65100 Vaasa', $text);

        // The list narrows to the one area, with a way back to all of them.
        $rows = self::areaRows($response);
        $this->assertSame(['Alfa Verkko Oy'], array_column($rows, 'Verkkoalue'));
        $response->assertSee('Postinumerosi verkkoalue</h2>', false);
        $response->assertSee('<a href="/postinumerolotto#alueet" class="vk-inked-link vk-focus">Kaikki 3 verkkoaluetta</a>', false);
        $response->assertDontSee('href="/postinumerolotto.csv"', false);
        $this->assertSame('Toimitusvelvollinen myyjä on Alfa Verkko Oy Myynti Oy ja sopimus Toimitusvelvollinen yleissähkö: 18,50 c/kWh ja 4,90 €/kk, voimassa 1.1.2027. Vuosikustannus: hinta tiedossa 31.3.2027 asti; sen jälkeen oletamme saman hinnan.', $rows[0]['Myyjä ja sopimus']);
        $this->assertSame('Kulutusvaikutus ei ole mukana.', $rows[0]['Huomio']);
        $this->assertSame(['984 €', '384 €'], [$rows[0]['Vuodessa, 5 000 kWh'], $rows[0]['Torkkumaksu, 5 000 kWh']]);
        $this->assertStringContainsString('Torkkumaksu on laskettu halvimman määräaikaisen sopimuksen 14.12.2026 hinnasta.', self::clean(html_entity_decode($response->getContent())));
        $this->assertStringNotContainsString('nyt', implode(' ', $rows[0]));

        // A default that is not dearer: the words, without a "torkkumaksu" prefix.
        $beta = $this->get('/postinumerolotto?postinumero=00100');
        $this->assertSame('halvempi kuin halvin määräaikainen', self::areaRows($beta)[0]['Torkkumaksu, 2 000 kWh']);
        $this->assertStringNotContainsString('torkkumaksu halvempi', self::clean($beta->getContent()));
        $response->assertSee('value="65100"', false);
    }

    public function test_lookup_of_a_split_municipality_shows_every_candidate(): void
    {
        $this->bindFixture(comparator: false);
        $response = $this->get('/postinumerolotto?postinumero=20100')->assertOk();

        $this->assertCanonicalAndRobots($response, 'noindex,follow');
        $response->assertSee('data-default-supply-result="split"', false);
        $text = self::resultText($response);
        $this->assertStringContainsString('useampi verkkoalue', $text);
        $this->assertStringContainsString('riippuu osoitteesta', $text);
        $this->assertStringContainsString('siirtolaskussa', $text);
        // Both candidates, in list order (dearest first).
        $rows = self::areaRows($response);
        $this->assertSame(['Gamma Verkko Oy', 'Beta Verkko Oy'], array_column($rows, 'Verkkoalue'));
        // Candidates, not a confirmed area.
        $response->assertSee('Mahdolliset alueesi</h2>', false);
        $response->assertDontSee('Postinumerosi verkkoalue');
        // Gamma has no tariff on the reference date: its own validity, and the check date as such.
        $this->assertStringContainsString('14,20 c/kWh ja 5,50 €/kk, voimassa 1.7.–31.12.2026 (1.1.2027 alkavaa hintaa ei ollut julkaistu tarkistuspäivänä 11.12.2026).', $rows[0]['Myyjä ja sopimus']);
        foreach ($rows as $row) {
            $this->assertEmpty(array_filter(array_keys($row), fn (string $label) => str_starts_with($label, 'Torkkumaksu')));
        }
    }

    public function test_lookup_of_a_municipality_with_a_whole_and_a_partial_area_lists_both_in_list_order(): void
    {
        $this->bindFixture(comparator: false);
        $response = $this->get('/postinumerolotto?postinumero=33100')->assertOk();

        $response->assertSee('data-default-supply-result="split"', false);
        $this->assertStringContainsString('useampi verkkoalue', self::resultText($response));
        // Alfa (partial, 984 €) is dearer than Gamma (whole, 776 €): list order, not whole first.
        $this->assertSame(['Alfa Verkko Oy', 'Gamma Verkko Oy'], array_column(self::areaRows($response), 'Verkkoalue'));
        $response->assertSee('Mahdolliset alueesi</h2>', false);
    }

    public function test_lookup_of_a_partly_covered_municipality_points_to_the_transfer_bill(): void
    {
        $this->bindFixture(comparator: false);
        $response = $this->get('/postinumerolotto?postinumero=65610')->assertOk();

        $this->assertCanonicalAndRobots($response, 'noindex,follow');
        $response->assertSee('data-default-supply-result="split"', false);
        $text = self::resultText($response);
        $this->assertStringContainsString('Alla oleva verkkoalue kattaa vain osan kunnasta', $text);
        // No other area covers Mustasaari: nothing promises one in the list.
        $this->assertStringNotContainsString('listasta', $text);
        // The other areas of the municipality are not in the lookup; nothing claims they are unchecked.
        $this->assertStringContainsString('Kunnan muut verkkoalueet eivät ole vielä haussa.', $text);
        $this->assertStringNotContainsString('tarkistaneet', $text);
        $this->assertStringContainsString('siirtolaskussa', $text);
        $this->assertSame(['Alfa Verkko Oy'], array_column(self::areaRows($response), 'Verkkoalue'));
        // Only part of the municipality: a possible area, never "your area".
        $response->assertSee('Mahdollinen alueesi</h2>', false);
        $response->assertDontSee('Postinumerosi verkkoalue');
    }

    /** @return array<string, array{string, string, string}> */
    public static function lookupFailures(): array
    {
        return [
            'outside the verified areas' => ['90100', 'unchecked', 'Emme pysty kertomaan tämän postinumeron verkkoaluetta. Verkkoyhtiösi nimi lukee sähkön siirtolaskussa; etsi se alla olevasta listasta. Jos verkkoyhtiötäsi ei ole listassa, emme ole vielä tarkistaneet sen alueen hintaa.'],
            'unknown postcode' => ['99999', 'unknown', 'Postinumeroa 99999 ei löytynyt.'],
            'too short' => ['6510', 'invalid', 'Postinumerossa on viisi numeroa.'],
            'letters' => ['651a0', 'invalid', 'Postinumerossa on viisi numeroa.'],
            'empty' => ['', 'invalid', 'Postinumerossa on viisi numeroa.'],
            'embedded newline' => ["65100\n1", 'invalid', 'Postinumerossa on viisi numeroa.'],
        ];
    }

    #[DataProvider('lookupFailures')]
    public function test_lookup_without_a_verified_area_keeps_the_full_list(string $input, string $status, string $message): void
    {
        $this->bindFixture(comparator: false);
        $response = $this->get('/postinumerolotto?postinumero='.urlencode($input))->assertOk();

        $this->assertCanonicalAndRobots($response, 'noindex,follow');
        $response->assertSee('data-default-supply-result="'.$status.'"', false);
        $this->assertStringContainsString($message, self::clean(html_entity_decode($response->getContent())));
        $this->assertSame(['Alfa Verkko Oy', 'Gamma Verkko Oy', 'Beta Verkko Oy'], array_column(self::areaRows($response), 'Verkkoalue'));
        // No example postcode that would suggest it resolves to an area.
        $this->assertStringNotContainsString('esimerkiksi', self::resultText($response));
        $response->assertSee('aria-invalid="'.($status === 'invalid' ? 'true' : 'false').'"', false);
    }

    public function test_csv_has_the_same_rows_figures_and_dates_as_the_page(): void
    {
        $this->bindFixture(comparator: true);
        $pageRows = self::areaRows($this->get('/postinumerolotto')->assertOk());

        $response = $this->get('/postinumerolotto.csv')->assertOk();
        $this->assertSame('text/csv; charset=UTF-8', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('public', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('max-age=3600', $response->headers->get('Cache-Control'));
        $this->assertSame([], $response->headers->getCookies());
        $this->assertStringContainsString('voltikka-postinumerolotto-2027-01-01.csv', $response->headers->get('Content-Disposition'));
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF\"# Voltikka — Sähkön postinumerolotto", $csv);

        $lines = array_map('str_getcsv', array_values(array_filter(explode("\n", substr($csv, 3)), fn ($l) => $l !== '')));
        $comments = array_column(array_filter($lines, fn ($l) => str_starts_with($l[0], '#')), 0);
        $this->assertContains('# Vertailu: 2026-12-14', $comments);
        $this->assertContains('# Vertailu 2000 kWh: Halpa 2000, Halpa Oy, 12 kuukauden hinta 300 €, tarkistettu 2026-12-14, lähde: https://example.fi/ehdot', $comments);
        $this->assertContains('# Vertailu 18000 kWh: Halpa 18000, Halpa Oy, 12 kuukauden hinta 2622.2 €, tarkistettu 2026-12-14, lähde: https://example.fi/ehdot', $comments);
        $this->assertTrue((bool) array_filter($comments, fn ($c) => str_contains($c, 'koko Suomessa myytävä') && str_contains($c, 'torkkumaksu_eur_<kWh> = annual_cost_eur_<kWh>')));
        $this->assertTrue((bool) array_filter($comments, fn ($c) => str_contains($c, '0 = ero pyöristyy nollaan (alle 0,50 €')));
        $this->assertTrue((bool) array_filter($comments, fn ($c) => str_starts_with($c, '# tariff_at_check_*')));
        $this->assertTrue((bool) array_filter($comments, fn ($c) => str_contains($c, 'voimassa 2027-01-01') && str_contains($c, 'viimeisin ennen 2027-01-01 voimassa oleva julkaistu hinta')));
        $this->assertContains('# tariff_at_check_*: hinta, joka oli voimassa tarkistuspäivänä (checked_on); voimassaolo tariff_at_check_valid_from–tariff_at_check_valid_to. Tyhjä, kun se on sama hinta kuin yllä tai kun mikään julkaistu hinta ei ollut voimassa tarkistuspäivänä.', $comments);
        $this->assertTrue((bool) array_filter($comments, fn ($c) => str_contains($c, 'arvonlisäveron 25,5 %')));

        $data = array_values(array_filter($lines, fn ($l) => ! str_starts_with($l[0], '#')));
        $header = array_shift($data);
        $records = array_map(fn ($l) => array_combine($header, $l), $data);

        $this->assertSame(array_column($pageRows, 'Verkkoalue'), array_column($records, 'network_company'));
        foreach ($records as $i => $record) {
            foreach ([2000 => '2 000', 5000 => '5 000', 18000 => '18 000'] as $kwh => $label) {
                // Raw CSV cell against the page's whole euros, without a cast that would hide decimals.
                $this->assertSame(str_replace([' ', '€'], '', $pageRows[$i]["Vuodessa, {$label} kWh"]), $record["annual_cost_eur_{$kwh}"]);
            }
            $this->assertStringContainsString($record['assumed_prices_note'], $pageRows[$i]['Myyjä ja sopimus']);
            $this->assertSame($record['municipalities'], $pageRows[$i]['Kunnat']);
            $this->assertSame('2026-12-10', $record['municipalities_checked_on']);
            $this->assertStringStartsWith('https://example.fi/kunnat/', $record['municipalities_source_url']);
            $this->assertSame('2026-12-11', $record['checked_on']);
            $this->assertSame('2026-12-14', $record['comparator_checked_on']);
        }
        // All nine torkkumaksu cells. A: 128.8, 383.8, 766.6; C: 50, 176, −0.2; B: −64.2, −64.5, −788.
        $torkku = fn (array $r) => [$r['torkkumaksu_eur_2000'], $r['torkkumaksu_eur_5000'], $r['torkkumaksu_eur_18000']];
        $this->assertSame(['129', '384', '767'], $torkku($records[0]));
        $this->assertSame(['50', '176', '0'], $torkku($records[1]));
        $this->assertSame(['-64', '-65', '-788'], $torkku($records[2]));
        $this->assertSame(['18.5', '4.9', '', '2027-01-01', '2027-03-31', '1', 'Kulutusvaikutus ei ole mukana.'], [$records[0]['cents_per_kwh'], $records[0]['eur_per_month'], $records[0]['eur_per_year'], $records[0]['tariff_valid_from'], $records[0]['tariff_valid_to'], $records[0]['tariff_in_force_on_reference_date'], $records[0]['note']]);
        $this->assertSame(['2027-04-01/2027-12-31', 'hinta tiedossa 31.3.2027 asti; sen jälkeen oletamme saman hinnan'], [$records[0]['assumed_periods'], $records[0]['assumed_prices_note']]);
        // The check-date tariff the page shows as "voimassa 1.10.–31.12.2026: 12,67".
        $this->assertSame(['12.67', '4.9', '', '2026-10-01', '2026-12-31'], [$records[0]['tariff_at_check_cents_per_kwh'], $records[0]['tariff_at_check_eur_per_month'], $records[0]['tariff_at_check_eur_per_year'], $records[0]['tariff_at_check_valid_from'], $records[0]['tariff_at_check_valid_to']]);
        $this->assertSame(['', '36', '', '', '', ''], [$records[2]['eur_per_month'], $records[2]['eur_per_year'], $records[2]['tariff_valid_to'], $records[2]['assumed_periods'], $records[2]['assumed_prices_note'], $records[2]['note']]);
        // Blank for both reasons: Gamma's check-date tariff is its headline; Beta's only tariff starts
        // 1.1.2027, so no published tariff covers its check date 11.12.2026.
        foreach ([1, 2] as $i) {
            $this->assertSame(['', '', '', '', ''], [$records[$i]['tariff_at_check_cents_per_kwh'], $records[$i]['tariff_at_check_eur_per_month'], $records[$i]['tariff_at_check_eur_per_year'], $records[$i]['tariff_at_check_valid_from'], $records[$i]['tariff_at_check_valid_to']]);
        }
        $this->assertSame(['2026-07-01', '2026-12-31', '0', '2027-01-01/2027-12-31'], [$records[1]['tariff_valid_from'], $records[1]['tariff_valid_to'], $records[1]['tariff_in_force_on_reference_date'], $records[1]['assumed_periods']]);
    }

    public function test_comparator_source_links_a_url_by_host_and_shows_other_text_as_it_is(): void
    {
        $this->assertSame(['url' => 'https://www.vattenfall.fi/hinnasto', 'label' => 'vattenfall.fi'], DefaultSupplyTable::source('https://www.vattenfall.fi/hinnasto'));
        $this->assertSame(['url' => null, 'label' => 'Myyjän hinnasto 12/2026'], DefaultSupplyTable::source(' Myyjän hinnasto 12/2026 '));
    }

    public function test_csv_marks_a_pending_comparator(): void
    {
        $this->bindFixture(comparator: false);
        $csv = $this->get('/postinumerolotto.csv')->assertOk()->streamedContent();

        $this->assertStringContainsString('# Vertailu: odottaa tarkistusta', $csv);
        $this->assertStringNotContainsString('# Vertailu 2000 kWh', $csv);
        $lines = array_map('str_getcsv', array_values(array_filter(explode("\n", substr($csv, 3)), fn ($l) => $l !== '' && ! str_starts_with($l, '"#') && ! str_starts_with($l, '#'))));
        $header = array_shift($lines);
        $this->assertCount(3, $lines);
        foreach ($lines as $line) {
            $record = array_combine($header, $line);
            $this->assertSame(['', '', '', ''], [$record['torkkumaksu_eur_2000'], $record['torkkumaksu_eur_5000'], $record['torkkumaksu_eur_18000'], $record['comparator_checked_on']]);
        }
    }

    public function test_a_row_without_published_municipalities_stays_in_list_and_csv_but_not_in_lookup(): void
    {
        $this->app->instance(DefaultSupplyAreas::class, new DefaultSupplyAreas([
            'reference_date' => '2027-01-01',
            'comparator' => ['checked_on' => null, 'presets' => array_fill_keys(DefaultSupplyAreas::PRESETS, [
                'contract_id' => null, 'contract_name' => null, 'seller' => null, 'total_eur' => null, 'source' => null,
            ])],
            'areas' => [[
                'network_company' => 'Hiljainen Verkko Oy', 'seller' => 'Hiljainen Myynti Oy', 'product' => 'Toimitusvelvollinen yleissähkö',
                'contract_id' => null, 'municipality_codes' => [], 'partial_municipality_codes' => [],
                'municipalities_source_url' => null, 'municipalities_checked_on' => null,
                'tariffs' => [['cents_per_kwh' => 10.0, 'eur_per_month' => 5.0, 'valid_from' => '2027-01-01', 'valid_to' => null]],
                'source_url' => 'https://example.fi/hiljainen', 'checked_on' => '2026-12-11',
            ]],
        ]));

        $response = $this->get('/postinumerolotto?postinumero=65100')->assertOk();
        $rows = self::areaRows($response);
        $this->assertSame('Verkkoyhtiö ei julkaise alueensa kuntia.', $rows[0]['Kunnat']);
        $this->assertSame('Hinta: myyjän sivu, tarkistettu 11.12.2026.', $rows[0]['Lähde']);
        $response->assertSee('data-default-supply-result="unchecked"', false);
        // True for this case too: the area is in the list, but the postcode cannot tell which.
        $text = self::resultText($response);
        $this->assertStringContainsString('Emme pysty kertomaan tämän postinumeron verkkoaluetta.', $text);
        $this->assertStringContainsString('siirtolaskussa', $text);
        $this->assertStringContainsString('listasta', $text);
        $this->assertStringContainsString('Jos verkkoyhtiötäsi ei ole listassa, emme ole vielä tarkistaneet sen alueen hintaa.', $text);
        $response->assertSee('Jos verkkoyhtiö ei julkaise kuntiaan, aluetta ei voi hakea postinumerolla.', false);

        $csv = $this->get('/postinumerolotto.csv')->assertOk()->streamedContent();
        $lines = array_values(array_filter(explode("\n", substr($csv, 3)), fn ($l) => $l !== '' && ! str_starts_with($l, '"#') && ! str_starts_with($l, '#')));
        $record = array_combine(str_getcsv($lines[0]), str_getcsv($lines[1]));
        $this->assertSame(['', '', ''], [$record['municipalities'], $record['municipalities_source_url'], $record['municipalities_checked_on']]);
    }

    public function test_an_empty_area_list_shows_no_price_range(): void
    {
        $this->app->instance(DefaultSupplyAreas::class, new DefaultSupplyAreas([
            'reference_date' => '2027-01-01',
            'comparator' => ['checked_on' => null, 'presets' => array_fill_keys(DefaultSupplyAreas::PRESETS, [
                'contract_id' => null, 'contract_name' => null, 'seller' => null, 'total_eur' => null, 'source' => null,
            ])],
            'areas' => [],
        ]));

        $response = $this->get('/postinumerolotto')->assertOk();
        $text = self::clean(html_entity_decode($response->getContent()));
        $this->assertStringContainsString('Myyjä päättää hinnan itse.', $text);
        $this->assertStringNotContainsString('eurosta', $text);
        $this->assertStringContainsString('Tarkistettuja verkkoalueita ei vielä ole.', $text);
        $this->assertSame([], self::areaRows($response));
    }

    public function test_the_page_is_linked_as_postinumerolotto_under_sahkodata(): void
    {
        $this->bindFixture(comparator: false);
        $xpath = self::xpath($this->get('/postinumerolotto')->assertOk());

        // Desktop menu: the link sits in the Sähködata dropdown, which is the active item here.
        $menu = '//nav[@id="site-desktop-nav"]/div[a[contains(normalize-space(.), "%s")]]';
        $link = $xpath->query(sprintf($menu, 'Sähködata').'//a[@href="/postinumerolotto"]');
        $this->assertSame(1, $link->length);
        $this->assertSame('Postinumerolotto', self::clean($link->item(0)->textContent));
        $this->assertSame('page', $link->item(0)->getAttribute('aria-current'));
        $this->assertStringContainsString('is-active', $xpath->query(sprintf($menu, 'Sähködata').'/a')->item(0)->getAttribute('class'));
        $this->assertSame(0, $xpath->query(sprintf($menu, 'Sähkösopimukset').'//a[@href="/postinumerolotto"]')->length);
        $this->assertStringNotContainsString('is-active', $xpath->query(sprintf($menu, 'Sähkösopimukset').'/a')->item(0)->getAttribute('class'));
        $this->assertSame(0, $xpath->query('//a[normalize-space(.)="Toimitusvelvollinen sähkö"]')->length);
    }

    public function test_page_renders_with_the_released_data_file(): void
    {
        $page = $this->get('/postinumerolotto')->assertOk()->assertSee('Sähkön postinumerolotto');
        $page->assertSee('data-feedback-page-type="default_supply"', false);
        $this->assertSame([], $page->headers->getCookies());
        $this->assertSame([], $this->get('/postinumerolotto.csv')->assertOk()->headers->getCookies());
    }
}
