<?php

namespace Tests\Feature;

use App\Models\ActiveContract;
use App\Models\Company;
use App\Models\ElectricityContract;
use App\Models\Municipality;
use App\Models\Postcode;
use App\Models\PriceComponent;
use App\Services\CompanyListCacheService;
use App\Services\ContractListCacheService;
use App\Support\DefaultSupplyAreas;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Default-supply card on /sahkosopimus/paikkakunnat/{slug} page 1 (VOL-77, U5) on fixture data. */
class DefaultSupplyCityCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Company::create([
            'name' => 'Test Energia Oy',
            'name_slug' => 'test-energia-oy',
            'company_url' => 'https://testenergia.fi',
            'logo_url' => 'https://storage.example.com/logos/test-energia.png',
        ]);

        foreach ([
            ['905', 'vaasa', 'Vaasa', 'Vaasassa', 'Vaasan', '65100'],
            ['853', 'turku', 'Turku', 'Turussa', 'Turun', '20100'],
            ['049', 'espoo', 'Espoo', 'Espoossa', 'Espoon', '02100'],
            ['091', 'helsinki', 'Helsinki', 'Helsingissä', 'Helsingin', '00100'],
        ] as [$code, $slug, $name, $locative, $genitive, $postcode]) {
            Municipality::create([
                'code' => $code, 'slug' => $slug, 'name' => $name,
                'name_locative' => $locative, 'name_genitive' => $genitive,
            ]);
            Postcode::create([
                'postcode' => $postcode, 'postcode_fi_name' => $name,
                'municipal_code' => $code, 'municipal_name_fi' => $name,
            ]);
        }

        $this->createContract('national-1', 5.0);
    }

    private function createContract(string $id, float $price): void
    {
        ElectricityContract::create([
            'id' => $id,
            'company_name' => 'Test Energia Oy',
            'name' => "Perussähkö {$id}",
            'name_slug' => ElectricityContract::generateSlug("Perussähkö {$id}"),
            'contract_type' => 'OpenEnded',
            'metering' => 'General',
            'pricing_model' => 'FixedPrice',
            'target_group' => 'Household',
            'availability_is_national' => true,
        ]);
        foreach ([['General', $price, 'c/kWh'], ['Monthly', 3.0, 'EUR/month']] as [$type, $value, $unit]) {
            PriceComponent::create([
                'id' => "pc-{$type}-{$id}",
                'electricity_contract_id' => $id,
                'price_component_type' => $type,
                'price_date' => now()->format('Y-m-d'),
                'price' => $value,
                'payment_unit' => $unit,
            ]);
        }
        ActiveContract::create(['id' => $id]);
    }

    private function warmPrices(): void
    {
        app()->forgetScopedInstances();
        app(ContractListCacheService::class)->refresh(app(CompanyListCacheService::class));
    }

    /**
     * Alfa: whole Vaasa (905); 12.67 c until 2026-12-31, then 18.50 c + 4.90 €/kk until
     * 2027-03-31 (held after), so 5,000 kWh = 925.00 + 58.80 = 983.80 € → 984 €.
     * Beta and Gamma: both claim Turku (853) whole → split. Delta: part of Espoo (049) only.
     * Epsilon: no municipalities published, so it matches no city. Helsinki (091): no area.
     *
     * @param  float|null  $comparator5000  comparator total at 5,000 kWh; null = pending
     */
    private function bindFixture(?float $comparator5000): void
    {
        $area = fn (string $network, array $whole, array $partial, array $tariffs) => [
            'network_company' => $network,
            'seller' => "{$network} Myynti Oy",
            'product' => 'Toimitusvelvollinen yleissähkö',
            'note' => null,
            'contract_id' => null,
            'municipality_codes' => $whole,
            'partial_municipality_codes' => $partial,
            'municipalities_source_url' => $whole === [] && $partial === [] ? null : 'https://example.fi/kunnat',
            'municipalities_checked_on' => $whole === [] && $partial === [] ? null : '2026-12-10',
            'tariffs' => $tariffs,
            'source_url' => 'https://example.fi/hinnat',
            'checked_on' => '2026-12-11',
        ];
        $open = [['cents_per_kwh' => 10.0, 'eur_per_month' => 3.0, 'valid_from' => '2027-01-01', 'valid_to' => null]];

        $presets = [];
        foreach ([2000 => 300.0, 5000 => $comparator5000, 18000 => 2600.0] as $kwh => $total) {
            $presets[$kwh] = $comparator5000 === null
                ? ['contract_id' => null, 'contract_name' => null, 'seller' => null, 'total_eur' => null, 'source' => null]
                : ['contract_id' => null, 'contract_name' => "Halpa {$kwh}", 'seller' => 'Halpa Oy', 'total_eur' => $total, 'source' => 'https://example.fi/ehdot'];
        }

        $this->app->instance(DefaultSupplyAreas::class, new DefaultSupplyAreas([
            'reference_date' => '2027-01-01',
            'comparator' => ['checked_on' => $comparator5000 === null ? null : '2026-12-14', 'presets' => $presets],
            'areas' => [
                $area('Alfa Verkko Oy', ['905'], [], [
                    ['cents_per_kwh' => 12.67, 'eur_per_month' => 4.90, 'valid_from' => '2026-10-01', 'valid_to' => '2026-12-31'],
                    ['cents_per_kwh' => 18.50, 'eur_per_month' => 4.90, 'valid_from' => '2027-01-01', 'valid_to' => '2027-03-31'],
                ]),
                $area('Beta Verkko Oy', ['853'], [], $open),
                $area('Gamma Verkko Oy', ['853'], [], $open),
                $area('Delta Verkko Oy', [], ['049'], $open),
                $area('Epsilon Verkko Oy', [], [], $open),
            ],
        ]));
    }

    private function city(string $slug, string $query = ''): TestResponse
    {
        $this->warmPrices();

        return $this->get('/sahkosopimus/paikkakunnat/'.$slug.$query)->assertOk();
    }

    /** Text of the card section, whitespace and non-breaking spaces collapsed; null when absent. */
    private static function card(TestResponse $response): ?string
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $nodes = (new DOMXPath($document))->query('//section[@data-default-supply-card]');
        if ($nodes->length === 0) {
            return null;
        }
        self::assertSame(1, $nodes->length);

        return $nodes->item(0)->getAttribute('data-default-supply-card').' | '
            .trim(preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $nodes->item(0)->textContent)));
    }

    public function test_whole_area_city_shows_contract_annual_cost_and_torkkumaksu(): void
    {
        $this->bindFixture(comparator5000: 600.0);

        $response = $this->city('vaasa');
        $card = self::card($response);

        $this->assertNotNull($card);
        $this->assertStringStartsWith('whole | ', $card);
        foreach ([
            'Toimitusvelvollinen sähkö Vaasassa',
            'Sopimus, jonka saat tällä alueella, jos et ole valinnut sopimusta.',
            'Verkkoalue on Alfa Verkko Oy. Toimitusvelvollinen myyjä on Alfa Verkko Oy Myynti Oy ja sopimus Toimitusvelvollinen yleissähkö.',
            'Vuodessa 5 000 kWh:n kulutuksella 984 €',
            // 983.80 − 600 = 383.80 → 384 €.
            'Torkkumaksu, vertailu 14.12.2026 384 €',
            'Torkkumaksu on summa, jonka maksat vuodessa enemmän kuin halvimmalla vähintään 12 kuukauden määräaikaisella sopimuksella.',
            'Energia 18,50 c/kWh ja perusmaksu 4,90 €/kk, voimassa 1.1.2027.',
            'Vuosikustannus: hinta tiedossa 31.3.2027 asti; sen jälkeen sama hinta oletettu.',
        ] as $text) {
            $this->assertStringContainsString($text, $card);
        }
        $response->assertSee('href="/postinumerolotto"', false);
        // The fixture has no local companies: the card does not depend on that section.
        $response->assertDontSeeLivewire('local-contracts-section');
    }

    public function test_default_cheaper_than_comparator_shows_words_not_a_torkkumaksu(): void
    {
        $this->bindFixture(comparator5000: 1000.0);

        $card = self::card($this->city('vaasa'));

        $this->assertStringContainsString('5 000 kWh:n kulutuksella sopimus on halvempi kuin halvin määräaikainen sopimus (vertailu 14.12.2026).', $card);
        $this->assertStringNotContainsString('Torkkumaksu', $card);
    }

    public function test_pending_comparator_shows_no_torkkumaksu(): void
    {
        $this->bindFixture(comparator5000: null);

        $card = self::card($this->city('vaasa'));

        $this->assertStringContainsString('Vuodessa 5 000 kWh:n kulutuksella 984 €', $card);
        $this->assertStringNotContainsString('orkkumaksu', $card);
        $this->assertStringNotContainsString('vertailu', $card);
        $this->assertDoesNotMatchRegularExpression('/(?<![\d,])0 €/u', $card);
    }

    public function test_split_city_lists_candidates_and_links_to_the_lookup(): void
    {
        $this->bindFixture(comparator5000: 600.0);

        $response = $this->city('turku');
        $card = self::card($response);

        $this->assertStringStartsWith('split | ', $card);
        $this->assertStringContainsString('Turussa on useampi verkkoalue, joten toimitusvelvollinen sopimuksesi riippuu osoitteesta.', $card);
        $this->assertStringContainsString('Beta Verkko Oy: Beta Verkko Oy Myynti Oy, Toimitusvelvollinen yleissähkö', $card);
        $this->assertStringContainsString('Gamma Verkko Oy: Gamma Verkko Oy Myynti Oy, Toimitusvelvollinen yleissähkö', $card);
        $this->assertStringNotContainsString('Alfa', $card);
        $this->assertStringNotContainsString('€', $card);
        $response->assertSee('href="/postinumerolotto#hae"', false);
    }

    public function test_partly_covered_city_says_it_depends_on_the_address(): void
    {
        $this->bindFixture(comparator5000: 600.0);

        $card = self::card($this->city('espoo'));

        $this->assertStringStartsWith('split | ', $card);
        $this->assertStringContainsString('Tämä verkkoalue kattaa vain osan kunnasta, joten toimitusvelvollinen sopimuksesi riippuu osoitteesta.', $card);
        $this->assertStringContainsString('Delta Verkko Oy', $card);
    }

    public function test_city_without_a_verified_area_has_no_card(): void
    {
        $this->bindFixture(comparator5000: 600.0);

        $response = $this->city('helsinki');

        $this->assertNull(self::card($response));
        $response->assertDontSee('Toimitusvelvollinen sähkö Helsingissä');
        $response->assertDontSee('Epsilon Verkko Oy');
    }

    public function test_page_two_has_no_card(): void
    {
        $this->bindFixture(comparator5000: 600.0);
        for ($i = 1; $i <= 30; $i++) {
            $this->createContract("page-{$i}", 5.0 + $i / 100);
        }

        $this->assertNotNull(self::card($this->city('vaasa')));
        $this->assertNull(self::card($this->city('vaasa', '?page=2')));
    }

    public function test_price_without_a_reference_date_tariff_shows_its_check_date_and_note(): void
    {
        // 14.20 c + 5.50 €/kk ending 2026-12-31, held: 5,000 kWh = 710.00 + 66.00 = 776 €.
        $this->app->instance(DefaultSupplyAreas::class, new DefaultSupplyAreas([
            'reference_date' => '2027-01-01',
            'comparator' => ['checked_on' => null, 'presets' => array_fill_keys(DefaultSupplyAreas::PRESETS, [
                'contract_id' => null, 'contract_name' => null, 'seller' => null, 'total_eur' => null, 'source' => null,
            ])],
            'areas' => [[
                'network_company' => 'Gamma Verkko Oy',
                'seller' => 'Gamma Myynti Oy',
                'product' => 'Toimitusvelvollinen yleissähkö',
                'note' => 'Kulutusvaikutus ei ole mukana.',
                'contract_id' => null,
                'municipality_codes' => ['905'],
                'partial_municipality_codes' => [],
                'municipalities_source_url' => 'https://example.fi/kunnat',
                'municipalities_checked_on' => '2026-12-10',
                'tariffs' => [['cents_per_kwh' => 14.20, 'eur_per_month' => 5.50, 'valid_from' => '2026-07-01', 'valid_to' => '2026-12-31']],
                'source_url' => 'https://example.fi/hinnat',
                'checked_on' => '2026-12-11',
            ]],
        ]));

        $card = self::card($this->city('vaasa'));

        $this->assertStringContainsString('Vuodessa 5 000 kWh:n kulutuksella 776 €', $card);
        $this->assertStringContainsString('Energia 14,20 c/kWh ja perusmaksu 5,50 €/kk, hinta 11.12.2026.', $card);
        $this->assertStringContainsString('Kulutusvaikutus ei ole mukana.', $card);
        $this->assertStringNotContainsString('voimassa 1.1.2027', $card);
    }

    public function test_card_follows_the_requested_city(): void
    {
        $this->bindFixture(comparator5000: 600.0);

        $vaasa = self::card($this->city('vaasa'));
        $turku = self::card($this->city('turku'));
        $vaasaAgain = self::card($this->city('vaasa'));

        $this->assertStringContainsString('Alfa Verkko Oy', $vaasa);
        $this->assertStringNotContainsString('Beta', $vaasa);
        $this->assertStringNotContainsString('Alfa', $turku);
        $this->assertSame($vaasa, $vaasaAgain);
    }
}
