<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\ElectricityContract;
use App\Models\Municipality;
use App\Models\Postcode;
use App\Support\DefaultSupplyAreas;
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
     * Alfa (A): 18.50 c + 4.90 €/kk on the reference date, current 12.67 c; whole 905, partial 499.
     * Beta (B): 9.99 c + 36.00 €/v (3.00 a month); whole 091 and 853.
     * Gamma (C): 14.20 c + 5.50 €/kk ending 2026-12-31, so the latest earlier tariff; whole 837 and 853.
     * 853 is claimed whole by B and C: a split municipality.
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
        foreach ([2000 => ['cmp-active', 300.0], 5000 => ['cmp-inactive', 600.0], 18000 => ['cmp-active', 2622.2]] as $kwh => [$id, $total]) {
            $presets[$kwh] = $comparator
                ? ['contract_id' => $id, 'contract_name' => "Halpa {$kwh}", 'seller' => 'Halpa Oy', 'total_eur' => $total, 'source' => 'https://example.fi/ehdot']
                : ['contract_id' => null, 'contract_name' => null, 'seller' => null, 'total_eur' => null, 'source' => null];
        }

        $this->app->instance(DefaultSupplyAreas::class, new DefaultSupplyAreas([
            'reference_date' => '2027-01-01',
            'comparator' => ['checked_on' => $comparator ? '2026-12-14' : null, 'presets' => $presets],
            'areas' => [
                $area('Beta Verkko Oy', ['091', '853'], [], [['cents_per_kwh' => 9.99, 'eur_per_year' => 36.00, 'valid_from' => '2027-01-01', 'valid_to' => null]]),
                $area('Alfa Verkko Oy', ['905'], ['499'], [
                    $tariff(12.67, 4.90, '2026-10-01', '2026-12-31'),
                    $tariff(18.50, 4.90, '2027-01-01', '2027-03-31'),
                ], 'Kulutusvaikutus ei ole mukana.'),
                $area('Gamma Verkko Oy', ['837', '853'], [], [$tariff(14.20, 5.50, '2026-07-01', '2026-12-31')]),
            ],
        ]));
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

    /** @return list<array<string, string>> table rows: data-label => cell text */
    private static function tableRows(TestResponse $response): array
    {
        $xpath = self::xpath($response);
        $rows = [];
        foreach ($xpath->query('//table[contains(@class, "ds-table")]/tbody/tr') as $tr) {
            $cells = [];
            foreach ($xpath->query('./th|./td', $tr) as $cell) {
                $cells[self::clean($cell->getAttribute('data-label'))] = self::clean($cell->textContent);
            }
            $cells['match'] = $tr->hasAttribute('data-default-supply-match') ? 'yes' : 'no';
            $rows[] = $cells;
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
        $h1 = self::clean($xpath->query('//h1')->item(0)->textContent);
        $this->assertSame('Toimitusvelvollinen sähkö verkkoalueittain: Sähkön postinumerolotto', $h1);
        $this->assertSame(1, $xpath->query('//h1')->length);
        $response->assertSee('<title>Sähkön postinumerolotto: toimitusvelvollinen sähkö verkkoalueittain | Voltikka</title>', false);
        preg_match('/<meta name="description" content="([^"]+)">/', $response->getContent(), $description);
        $this->assertGreaterThanOrEqual(150, mb_strlen(html_entity_decode($description[1])));
        $this->assertLessThanOrEqual(160, mb_strlen(html_entity_decode($description[1])));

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

        $rows = self::tableRows($response);
        $this->assertSame(['Alfa Verkko Oy', 'Gamma Verkko Oy', 'Beta Verkko Oy'], array_column($rows, 'Verkkoalue'));
        $this->assertSame(['no', 'no', 'no'], array_column($rows, 'match'));
        $this->assertSame('Vaasa, Mustasaari (osa) verkkoyhtiön sivu, tarkistettu 10.12.2026', $rows[0]['Kunnat']);
        $this->assertSame('Tampere, Turku verkkoyhtiön sivu, tarkistettu 10.12.2026', $rows[1]['Kunnat']);
        $response->assertSee('<a href="https://example.fi/kunnat/alfa" rel="nofollow noopener" target="_blank"', false);
        $this->assertSame('Beta Verkko Oy Myynti Oy Toimitusvelvollinen yleissähkö', $rows[2]['Myyjä ja sopimus']);
        $this->assertSame('Myyjän sivu tarkistettu 11.12.2026', $rows[0]['Lähde']);
        $response->assertSee('<a href="https://example.fi/alfa" rel="nofollow noopener" target="_blank"', false);
        $response->assertSee('href="/postinumerolotto.csv"', false);
    }

    public function test_annual_costs_match_hand_arithmetic_with_tariff_labels(): void
    {
        $this->bindFixture(comparator: false);
        $rows = self::tableRows($this->get('/postinumerolotto')->assertOk());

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

        $this->assertSame('18,50 nyt 12,67', $rows[0]['Energia, c/kWh']);
        $this->assertSame('4,90 €/kk nyt 4,90 €/kk', $rows[0]['Perusmaksu']);
        $this->assertSame('14,20 hinta 11.12.2026', $rows[1]['Energia, c/kWh']);
        $this->assertSame('9,99', $rows[2]['Energia, c/kWh']);
        $this->assertSame('36,00 €/v', $rows[2]['Perusmaksu']);

        // Alfa's last tariff ends 31.3.2027 and Gamma's 31.12.2026: both held, with the label and the note.
        $this->assertSame('Alfa Verkko Oy Myynti Oy Toimitusvelvollinen yleissähkö hinta tiedossa 31.3.2027 asti; sen jälkeen sama hinta oletettu Kulutusvaikutus ei ole mukana.', $rows[0]['Myyjä ja sopimus']);
        $this->assertSame('Gamma Verkko Oy Myynti Oy Toimitusvelvollinen yleissähkö hinta tiedossa 31.12.2026 asti; sen jälkeen sama hinta oletettu', $rows[1]['Myyjä ja sopimus']);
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
        foreach (self::tableRows($response) as $row) {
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
        $rows = self::tableRows($response);

        // Comparator 300 / 600 / 2622.2 €. A: 128.8, 383.8, 766.6; C: 50, 176, −0.2; B: −64.2, −64.5, −788.
        $this->assertSame(['129 €', '384 €', '767 €'], [$rows[0]['Torkkumaksu, 2 000 kWh'], $rows[0]['Torkkumaksu, 5 000 kWh'], $rows[0]['Torkkumaksu, 18 000 kWh']]);
        $this->assertSame(['50 €', '176 €', 'yhtä halpa kuin halvin määräaikainen'], [$rows[1]['Torkkumaksu, 2 000 kWh'], $rows[1]['Torkkumaksu, 5 000 kWh'], $rows[1]['Torkkumaksu, 18 000 kWh']]);
        $this->assertSame(array_fill(0, 3, 'halvempi kuin halvin määräaikainen'), [$rows[2]['Torkkumaksu, 2 000 kWh'], $rows[2]['Torkkumaksu, 5 000 kWh'], $rows[2]['Torkkumaksu, 18 000 kWh']]);

        $this->assertStringContainsString('Torkkumaksu, vertailu 14.12.2026', $content);
        $this->assertStringNotContainsString(self::PENDING_NOTE, $content);
        $this->assertDoesNotMatchRegularExpression('/>\s*(torkkumaksu\s+)?0\s€/u', str_replace("\u{00A0}", ' ', $content));

        // Comparator contracts: the active one is linked, the inactive one keeps its figure without a link.
        $response->assertSee('<a href="/sahkosopimus/sopimus/cmp-active"', false);
        $response->assertDontSee('/sahkosopimus/sopimus/cmp-inactive', false);
        $this->assertStringContainsString('Halpa 5000,', $content);
        $this->assertStringContainsString("2\u{00A0}622\u{00A0}€", html_entity_decode($response->getContent(), ENT_QUOTES | ENT_HTML5));
    }

    public function test_lookup_of_a_whole_area_municipality_shows_and_highlights_that_row(): void
    {
        $this->bindFixture(comparator: true);
        $response = $this->get('/postinumerolotto?postinumero=%2065100%20')->assertOk();

        $this->assertCanonicalAndRobots($response, 'noindex,follow');
        $response->assertSee('data-default-supply-result="whole"', false);
        $text = self::clean(self::xpath($response)->query('//*[@data-default-supply-result]')->item(0)->textContent);
        $this->assertStringContainsString('65100 Vaasa', $text);
        $this->assertStringContainsString('Alfa Verkko Oy', $text);
        $this->assertStringContainsString('Toimitusvelvollinen myyjä on Alfa Verkko Oy Myynti Oy ja sopimus Toimitusvelvollinen yleissähkö: 18,50 c/kWh ja 4,90 €/kk. Vuosikustannus: hinta tiedossa 31.3.2027 asti; sen jälkeen sama hinta oletettu. Kulutusvaikutus ei ole mukana.', $text);
        $this->assertStringContainsString('5 000 kWh vuodessa 984 € torkkumaksu 384 €', $text);
        $this->assertStringContainsString('Torkkumaksun vertailu 14.12.2026.', $text);
        $this->assertStringNotContainsString('siirtolaskussa', $text);

        // A default that is not dearer: the words, without a "torkkumaksu" prefix.
        $beta = self::clean(self::xpath($this->get('/postinumerolotto?postinumero=00100'))->query('//*[@data-default-supply-result]')->item(0)->textContent);
        $this->assertStringContainsString('2 000 kWh vuodessa 236 € halvempi kuin halvin määräaikainen', $beta);
        $this->assertStringNotContainsString('torkkumaksu halvempi', $beta);
        $this->assertSame(['yes', 'no', 'no'], array_column(self::tableRows($response), 'match'));
        $response->assertSee('value="65100"', false);
    }

    public function test_lookup_of_a_split_municipality_shows_every_candidate(): void
    {
        $this->bindFixture(comparator: false);
        $response = $this->get('/postinumerolotto?postinumero=20100')->assertOk();

        $this->assertCanonicalAndRobots($response, 'noindex,follow');
        $response->assertSee('data-default-supply-result="split"', false);
        $text = self::clean(self::xpath($response)->query('//*[@data-default-supply-result]')->item(0)->textContent);
        $this->assertStringContainsString('Kunnassa on useampi verkkoalue, joten toimitusvelvollinen sopimuksesi riippuu osoitteesta.', $text);
        $this->assertStringContainsString('Verkkoyhtiösi nimi lukee sähkön siirtolaskussa.', $text);
        $this->assertLessThan(strpos($text, 'Beta Verkko Oy'), strpos($text, 'Gamma Verkko Oy'));
        $this->assertStringContainsString('(hinta 11.12.2026)', $text);
        $this->assertStringNotContainsString('torkkumaksu', $text);
        $this->assertSame(['no', 'yes', 'yes'], array_column(self::tableRows($response), 'match'));
    }

    public function test_lookup_of_a_partly_covered_municipality_points_to_the_transfer_bill(): void
    {
        $this->bindFixture(comparator: false);
        $response = $this->get('/postinumerolotto?postinumero=65610')->assertOk();

        $this->assertCanonicalAndRobots($response, 'noindex,follow');
        $response->assertSee('data-default-supply-result="split"', false);
        $text = self::clean(self::xpath($response)->query('//*[@data-default-supply-result]')->item(0)->textContent);
        $this->assertStringContainsString('Tämä verkkoalue kattaa vain osan kunnasta', $text);
        $this->assertStringContainsString('siirtolaskussa', $text);
        $this->assertStringContainsString('Alfa Verkko Oy', $text);
        $this->assertSame(['yes', 'no', 'no'], array_column(self::tableRows($response), 'match'));
    }

    /** @return array<string, array{string, string, string}> */
    public static function lookupFailures(): array
    {
        return [
            'outside the verified areas' => ['90100', 'unchecked', 'Emme ole vielä tarkistaneet tämän alueen toimitusvelvollista sopimusta.'],
            'unknown postcode' => ['99999', 'unknown', 'Postinumeroa 99999 ei löytynyt. Tarkista numero.'],
            'too short' => ['6510', 'invalid', 'Postinumerossa on viisi numeroa, esimerkiksi 65100.'],
            'letters' => ['651a0', 'invalid', 'Postinumerossa on viisi numeroa, esimerkiksi 65100.'],
            'empty' => ['', 'invalid', 'Postinumerossa on viisi numeroa, esimerkiksi 65100.'],
        ];
    }

    #[DataProvider('lookupFailures')]
    public function test_lookup_without_a_verified_area_keeps_the_full_table(string $input, string $status, string $message): void
    {
        $this->bindFixture(comparator: false);
        $response = $this->get('/postinumerolotto?postinumero='.urlencode($input))->assertOk();

        $this->assertCanonicalAndRobots($response, 'noindex,follow');
        $response->assertSee('data-default-supply-result="'.$status.'"', false);
        $this->assertStringContainsString($message, self::clean(html_entity_decode($response->getContent())));
        $this->assertSame(['no', 'no', 'no'], array_column(self::tableRows($response), 'match'));
        $response->assertSee('aria-invalid="'.($status === 'invalid' ? 'true' : 'false').'"', false);
    }

    public function test_csv_has_the_same_rows_figures_and_dates_as_the_page(): void
    {
        $this->bindFixture(comparator: true);
        $pageRows = self::tableRows($this->get('/postinumerolotto')->assertOk());

        $response = $this->get('/postinumerolotto.csv')->assertOk();
        $this->assertSame('text/csv; charset=UTF-8', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('voltikka-postinumerolotto-2027-01-01.csv', $response->headers->get('Content-Disposition'));
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF\"# Voltikka — Sähkön postinumerolotto", $csv);

        $lines = array_map('str_getcsv', array_values(array_filter(explode("\n", substr($csv, 3)), fn ($l) => $l !== '')));
        $comments = array_column(array_filter($lines, fn ($l) => str_starts_with($l[0], '#')), 0);
        $this->assertContains('# Vertailu: 2026-12-14', $comments);
        $this->assertTrue((bool) array_filter($comments, fn ($c) => str_contains($c, 'voimassa 2027-01-01')));
        $this->assertTrue((bool) array_filter($comments, fn ($c) => str_contains($c, 'arvonlisäveron 25,5 %')));

        $data = array_values(array_filter($lines, fn ($l) => ! str_starts_with($l[0], '#')));
        $header = array_shift($data);
        $records = array_map(fn ($l) => array_combine($header, $l), $data);

        $this->assertSame(array_column($pageRows, 'Verkkoalue'), array_column($records, 'network_company'));
        foreach ($records as $i => $record) {
            foreach ([2000 => '2 000', 5000 => '5 000', 18000 => '18 000'] as $kwh => $label) {
                $this->assertSame($pageRows[$i]["Vuodessa, {$label} kWh"], number_format((int) $record["annual_cost_eur_{$kwh}"], 0, ',', ' ').' €');
            }
            $this->assertStringStartsWith($record['municipalities'].' verkkoyhtiön sivu, tarkistettu ', $pageRows[$i]['Kunnat']);
            $this->assertSame('2026-12-10', $record['municipalities_checked_on']);
            $this->assertStringStartsWith('https://example.fi/kunnat/', $record['municipalities_source_url']);
            $this->assertSame('2026-12-11', $record['checked_on']);
            $this->assertSame('2026-12-14', $record['comparator_checked_on']);
        }
        $this->assertSame(['129', '384', '767'], [$records[0]['torkkumaksu_eur_2000'], $records[0]['torkkumaksu_eur_5000'], $records[0]['torkkumaksu_eur_18000']]);
        $this->assertSame('0', $records[1]['torkkumaksu_eur_18000']);
        $this->assertSame('-64', $records[2]['torkkumaksu_eur_2000']);
        $this->assertSame(['18.5', '4.9', '', '2027-01-01', '2027-03-31', '1', '2027-03-31', 'Kulutusvaikutus ei ole mukana.'], [$records[0]['cents_per_kwh'], $records[0]['eur_per_month'], $records[0]['eur_per_year'], $records[0]['tariff_valid_from'], $records[0]['tariff_valid_to'], $records[0]['tariff_in_force_on_reference_date'], $records[0]['price_known_until'], $records[0]['note']]);
        $this->assertSame(['', '36', '', '', ''], [$records[2]['eur_per_month'], $records[2]['eur_per_year'], $records[2]['tariff_valid_to'], $records[2]['price_known_until'], $records[2]['note']]);
        $this->assertSame(['2026-07-01', '2026-12-31', '0'], [$records[1]['tariff_valid_from'], $records[1]['tariff_valid_to'], $records[1]['tariff_in_force_on_reference_date']]);
    }

    public function test_csv_marks_a_pending_comparator(): void
    {
        $this->bindFixture(comparator: false);
        $csv = $this->get('/postinumerolotto.csv')->assertOk()->streamedContent();

        $this->assertStringContainsString('# Vertailu: vertailu odottaa tarkistusta', $csv);
        $lines = array_map('str_getcsv', array_values(array_filter(explode("\n", substr($csv, 3)), fn ($l) => $l !== '' && ! str_starts_with($l, '"#') && ! str_starts_with($l, '#'))));
        $header = array_shift($lines);
        $this->assertCount(3, $lines);
        foreach ($lines as $line) {
            $record = array_combine($header, $line);
            $this->assertSame(['', '', '', ''], [$record['torkkumaksu_eur_2000'], $record['torkkumaksu_eur_5000'], $record['torkkumaksu_eur_18000'], $record['comparator_checked_on']]);
        }
    }

    public function test_a_row_without_published_municipalities_stays_in_table_and_csv_but_not_in_lookup(): void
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
        $rows = self::tableRows($response);
        $this->assertSame('ei julkaistu', $rows[0]['Kunnat']);
        $this->assertSame('no', $rows[0]['match']);
        $response->assertSee('data-default-supply-result="unchecked"', false);
        $response->assertSee('Jos verkkoyhtiö ei julkaise kuntiaan, aluetta ei voi hakea postinumerolla.', false);

        $csv = $this->get('/postinumerolotto.csv')->assertOk()->streamedContent();
        $lines = array_values(array_filter(explode("\n", substr($csv, 3)), fn ($l) => $l !== '' && ! str_starts_with($l, '"#') && ! str_starts_with($l, '#')));
        $record = array_combine(str_getcsv($lines[0]), str_getcsv($lines[1]));
        $this->assertSame(['', '', ''], [$record['municipalities'], $record['municipalities_source_url'], $record['municipalities_checked_on']]);
    }

    public function test_page_renders_with_the_released_data_file(): void
    {
        $this->get('/postinumerolotto')->assertOk()->assertSee('Sähkön postinumerolotto');
        $this->get('/postinumerolotto.csv')->assertOk();
    }
}
