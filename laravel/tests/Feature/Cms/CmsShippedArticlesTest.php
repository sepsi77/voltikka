<?php

namespace Tests\Feature\Cms;

use App\Services\Cms\BundledContent;
use App\Services\Cms\Documents\DocumentValidator;
use App\Services\Cms\NavigationLinks;
use DOMElement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RunsCmsCommands;
use Tests\TestCase;

/**
 * The articles in resources/cms/bundled: the song page and the two contract guides, which were
 * Livewire pages before. Their addresses, headings, anchors and search facts stay as they were.
 */
class CmsShippedArticlesTest extends TestCase
{
    use RefreshDatabase;
    use RunsCmsCommands;

    private const SONG = '/artikkeli/vartti-kerrallaan';

    private const SPOT = '/sahkosopimus/kannattaako-porssisahko';

    private const FIXED = '/sahkosopimus/kannattaako-maaraaikainen';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-23 10:00:00');
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_each_shipped_document_is_valid_and_in_its_stored_form(): void
    {
        $bundled = app(BundledContent::class);
        $this->assertSame(
            [NavigationLinks::FIXED_TERM_GUIDE, NavigationLinks::SPOT_GUIDE, NavigationLinks::SONG],
            array_keys($bundled->types()),
        );
        foreach ($bundled->types() as $id => $type) {
            $document = $bundled->find($id)->publishedRevision->document;
            $this->assertSame($document, app(DocumentValidator::class)->validate($type, $document), $id);
        }
    }

    /** @return array<string, array<string, mixed>> what each page had before it became a document */
    public static function articles(): array
    {
        return [
            'song' => [[
                'path' => self::SONG,
                'title' => 'Vartti kerrallaan – laulu pörssisähköstä: video ja sanat | Voltikka',
                'description' => 'Vartti kerrallaan on Voltikan rakkauslaulu pörssisähkölle. Katso musiikkivideo, lue sanat ja mistä laulun hintapiikit, nollahinnat ja Estlink 2 kertovat.',
                'crumbs' => ['Etusivu', 'Artikkelit', 'Vartti kerrallaan'],
                'h1' => 'Vartti kerrallaan',
                'toc' => ['#sanat' => 'Sanat', '#mista-laulu-kertoo' => 'Mistä laulu kertoo', '#tekijat' => 'Tekijät'],
                'headings' => ['Sanat', 'Mistä laulu kertoo', 'Tekijät', 'Lue lisää'],
                'links' => ['/spot-price', '/sahkosopimus/porssisahko', self::SPOT, '/markkinakatsaus'],
            ]],
            'spot guide' => [[
                'path' => self::SPOT,
                'title' => 'Kannattaako pörssisähkö? Markkinavertailu 2026 | Voltikka',
                'description' => 'Kannattaako pörssisähkö? Katso pörssisähkön ja kiinteiden 12 kuukauden sopimusten mediaanivuosikustannukset 5 000 kWh kulutuksella sekä hintavaihtelun riskit.',
                'crumbs' => ['Etusivu', 'Sähkösopimukset', 'Kannattaako pörssisähkö'],
                'h1' => 'Kannattaako pörssisähkö?',
                'toc' => [
                    '#mika-on' => 'Mikä on pörssisähkö?',
                    '#sopimushinnat' => 'Miten pörssisähkö vertautuu muihin sopimuksiin?',
                    '#hintavaihtelu' => 'Tuntihintojen vaihtelu ja riskit',
                    '#kenelle' => 'Kenelle pörssisähkö sopii',
                    '#yhteenveto' => 'Yhteenveto',
                ],
                'headings' => ['Mikä on pörssisähkö?', 'Miten pörssisähkö vertautuu muihin sopimuksiin?', 'Kenelle pörssisähkö sopii?', 'Milloin kiinteä hinta on parempi?', 'Yhteenveto', 'Lue lisää'],
                'links' => ['/sahkosopimus/porssisahko', '/sahkosopimus/yleissahko', self::FIXED, '/spot-price'],
            ]],
            'fixed-term guide' => [[
                'path' => self::FIXED,
                'title' => 'Kannattaako määräaikainen sähkösopimus? | Voltikka',
                'description' => 'Vertaa 12 kuukauden kiinteähintaista sähkösopimusta pörssisähköön, vaihtuviin hintoihin ja kulutusvaikutukseen. Katso hinnat, erot ja riskit.',
                'crumbs' => ['Etusivu', 'Sähkösopimukset', 'Määräaikainen sähkösopimus'],
                'h1' => 'Kannattaako määräaikainen sähkösopimus?',
                'toc' => [
                    '#benchmark-heading' => 'Mitä luvuissa verrataan?',
                    '#annual-heading' => 'Mitä eri sopimustyypit maksavat vuodessa?',
                    '#type-comparisons-heading' => 'Miten määräaikainen vertautuu muihin sopimustyyppeihin?',
                    '#current-heading' => 'Mikä on kiinteän sähkön hinta nyt?',
                    '#duration-heading' => 'Mitä sopimusajan pituus merkitsee?',
                    '#history-heading' => 'Miten määräaikaisten sopimusten hinnat ovat muuttuneet?',
                    '#forecast-heading' => 'Mitä ennuste kertoo hinnoista?',
                    '#checklist-heading' => 'Tarkista nämä ennen tilaamista',
                    '#offers-heading' => 'Vertaa määräaikaisia tarjouksia',
                ],
                'headings' => ['Mitä luvuissa verrataan?', 'Miten määräaikainen vertautuu muihin sopimustyyppeihin?', 'Tarkista nämä ennen tilaamista', 'Vertaa määräaikaisia tarjouksia'],
                'links' => ['/sahkosopimus/maaraaikainen', '/sahkosopimus/maaraaikainen-6-kk', '/sahkosopimus/maaraaikainen-12-kk', '/sahkosopimus/maaraaikainen-24-kk'],
            ]],
        ];
    }

    /** @param  array<string, mixed>  $expected */
    #[DataProvider('articles')]
    public function test_each_article_keeps_its_address_headings_and_search_facts(array $expected): void
    {
        $page = $this->load($expected['path']);

        $this->assertSame([$expected['title']], $page->texts('//title'));
        $this->assertSame([$expected['description']], $page->values("//meta[@name='description']/@content"));
        $this->assertSame([config('app.url').$expected['path']], $page->values("//link[@rel='canonical']/@href"));
        $this->assertSame([$expected['h1']], $page->texts('//h1'));
        $this->assertSame($expected['crumbs'], $page->texts("//nav[@aria-label='Breadcrumb']//li[not(@aria-hidden)]"));
        $toc = [];
        foreach ($page->all("//main//nav[contains(@aria-label, ' sisältö')]//a") as $link) {
            $this->assertInstanceOf(DOMElement::class, $link);
            $toc[$link->getAttribute('href')] = preg_replace('~^\d+ ~', '', $page->text($link));
            $this->assertCount(1, $page->all("//*[@id='".substr($link->getAttribute('href'), 1)."']"), $link->getAttribute('href'));
        }
        $this->assertSame($expected['toc'], $toc);
        // The headings of the document itself, in order; those of the live widgets are between them.
        $this->assertSame($expected['headings'], array_values(array_intersect($page->texts('//article//h2'), $expected['headings'])));
        foreach ($expected['links'] as $href) {
            $this->assertNotSame([], $page->all("//article//a[@href='{$href}']"), $href);
        }
        $this->assertCount(1, $page->all('//*[@data-page-feedback]'));
        $this->assertSame([], $page->values("//meta[@name='robots' and contains(@content, 'noindex')]/@content"));
    }

    public function test_the_guides_say_how_fresh_their_figures_are(): void
    {
        [$spot] = $this->load(self::SPOT)->schemas();
        $this->assertSame(['Article', '2026-01-31', '2026-12-23'], [$spot['@type'], $spot['datePublished'], $spot['dateModified']]);

        $page = $this->load(self::FIXED);
        $this->assertSame(['2026-01-31', '2026-12-23'], [$page->schemas()[0]['datePublished'], $page->schemas()[0]['dateModified']], 'Without market data.');

        DB::table('contract_price_daily_statistics')->insert([
            'stat_date' => '2026-12-21', 'segment_key' => 'fixed_term_12', 'metric_key' => 'energy_price', 'method_version' => 'unit_statistics_v1',
            'pricing_basis' => config('canonical_pricing.enabled') ? 'canonical_calculation' : 'observed_seller_data', 'contract_count' => 20,
            ...array_fill_keys(['min_value', 'p20_value', 'avg_value', 'median_value', 'p80_value', 'max_value'], 8.0), 'created_at' => now(), 'updated_at' => now(),
        ]);
        Cache::flush();
        $page = $this->load(self::FIXED);
        $this->assertSame(['2026-08-31', '2026-12-21'], [$page->schemas()[0]['dateModified'], $page->schemas()[0]['temporalCoverage']]);
        $this->assertSame(['21.12.2026', '31.8.2026'], $page->texts("//dl[@class='vk-lr-dates']//dd"));
    }

    public function test_the_first_address_of_the_song_is_one_redirect_and_the_sitemap_lists_each_page_once(): void
    {
        $this->get('/vartti-kerrallaan?utm_source=youtube')->assertStatus(301)->assertRedirect(self::SONG.'?utm_source=youtube');

        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        foreach ([self::SONG => '2026-12-07', self::SPOT => '2026-05-29', self::FIXED => '2026-08-31'] as $path => $lastmod) {
            $this->assertSame(1, substr_count($sitemap, $path.'</loc>'), $path);
            $this->assertMatchesRegularExpression('~<loc>[^<]*'.$path.'</loc>\s*<lastmod>'.$lastmod.'~', $sitemap);
        }
        $this->assertStringNotContainsString(config('app.url').'/vartti-kerrallaan</loc>', $sitemap);
    }

    public function test_navigation_follows_an_article_and_drops_it_when_it_is_not_public(): void
    {
        $links = fn (string $path) => count($this->load('/')->all("//a[@href='{$path}']"));
        // The desktop and the mobile menu, the footer and the home page; the song is only in the footer.
        $this->assertSame([4, 4, 1], [$links(self::SPOT), $links(self::FIXED), $links(self::SONG)]);
        $this->assertCount(2, $this->load(self::SPOT)->all("//header//a[@href='".self::SPOT."' and @aria-current='page']"));

        $category = $this->create('category', ['title' => 'Musiikki', 'slug' => 'musiikki', 'seo_title' => 'Musiikki', 'seo_description' => 'Laulut.', 'blocks' => []]);
        $this->publish($category);
        $this->save(NavigationLinks::SONG, ['primary_category_id' => $category]);
        $this->publish(NavigationLinks::SONG);
        $this->assertSame([1, 0], [$links('/artikkeli/musiikki/vartti-kerrallaan'), $links(self::SONG)]);
        foreach (['/vartti-kerrallaan', self::SONG] as $former) {
            $this->get($former)->assertStatus(301)->assertRedirect('/artikkeli/musiikki/vartti-kerrallaan');
        }

        foreach ([NavigationLinks::SONG, NavigationLinks::SPOT_GUIDE, NavigationLinks::FIXED_TERM_GUIDE] as $id) {
            $this->cms('cms:unpublish', $this->publishRequest($id, 'unpublish'));
        }
        foreach (['/vartti-kerrallaan', self::SONG, '/artikkeli/musiikki/vartti-kerrallaan', self::SPOT, self::FIXED] as $path) {
            $this->app->forgetScopedInstances();
            $this->get($path)->assertNotFound();
            $this->assertSame(0, $links($path), $path);
        }
        $this->assertStringNotContainsString('kannattaako', $this->get('/sitemap.xml')->getContent());
    }

    private function load(string $path): LoadedPage
    {
        $this->app->forgetScopedInstances();

        return new LoadedPage($this->get($path)->assertOk()->getContent());
    }
}
