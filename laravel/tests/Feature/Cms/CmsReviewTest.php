<?php

namespace Tests\Feature\Cms;

use App\Models\Cms\CmsReviewBundle;
use App\Services\Cms\CmsException;
use App\Services\Cms\Reviews\BundleValidator;
use App\Services\SitemapService;
use App\Support\MarketReviews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsReviewBundles;
use Tests\Concerns\RunsCmsCommands;
use Tests\TestCase;

/** Monthly market reviews from the CMS: the import, the frozen page, corrections, and the older editions beside them. */
class CmsReviewTest extends TestCase
{
    use BuildsReviewBundles;
    use RefreshDatabase;
    use RunsCmsCommands;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-23 10:00:00');
        config(['market_reviews.show_drafts' => false]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * The rehearsal of the plan: November 2026 through the commands alone, with the edition that
     * ships with the code switched off here only, then a later month and a correction.
     */
    public function test_a_month_is_made_with_the_commands_alone(): void
    {
        $this->withoutTheNovemberOfTheCode();
        $this->visit('/markkinakatsaus')->assertOk()->assertSee('Sähkömarkkinakatsaus lokakuu 2026');
        $this->visit('/markkinakatsaus/2026-11')->assertNotFound();

        $files = $this->reviewFiles('2026-11');
        $imported = $this->cms('cms:review-import', $this->bundleRequest('2026-11', $files));
        $this->assertSame(hash('sha256', $files['luvut.csv']), $imported['files']['luvut.csv']['sha256']);
        $id = $this->create('review', $this->reviewDocument('2026-11', ['bundle_id' => $imported['id']]));

        // Private until it is published: only the preview shows it, and the preview has the CSV itself.
        $html = $this->cms('cms:preview', ['id' => $id])['html'];
        $this->assertStringContainsString('Leuto harjoituskuu, tasainen talvi', $html);
        $this->assertStringContainsString('data:text/csv;charset=utf-8;base64,'.base64_encode($files['luvut.csv']), $html);
        $this->visit('/markkinakatsaus/2026-11')->assertNotFound();
        $this->visit('/markkinakatsaus/2026-11.csv')->assertNotFound();
        $this->visit('/markkinakatsaus')->assertDontSee('Leuto harjoituskuu');
        $this->assertNotContains('2026-11', array_keys(MarketReviews::published()));

        $this->assertSame('/markkinakatsaus/2026-11', $this->publish($id)['path']);
        $november = $this->visit('/markkinakatsaus/2026-11');
        $this->assertReviewPage($november, '2026-11', $files);
        $this->visit('/markkinakatsaus')->assertOk()->assertSee('Leuto harjoituskuu, tasainen talvi')
            ->assertSee('<link rel="canonical" href="'.config('app.url').'/markkinakatsaus">', false);
        $this->visit('/')->assertSee('Uusin sähkömarkkinakatsaus · Marraskuu 2026')->assertSee('Harjoituskuu oli leuto, ja talvi on tasainen.');
        $this->visit('/markkinakatsaus/2026-10')->assertOk()->assertSee('Uusin katsaus: Marraskuu 2026 →')->assertSee('Halpa lokakuu, kallis talvi');

        // The next month: November stays as it was, except for the pointers to the newer review.
        $december = $this->create('review', $this->reviewDocument('2026-12', [
            'bundle_id' => $this->importBundle('2026-12', 9.99), 'title' => 'Keksitty joulukuu', 'published_on' => '2027-01-08', 'next_on' => null,
        ]));
        $this->publish($december);
        $this->visit('/markkinakatsaus')->assertSee('Keksitty joulukuu')->assertDontSee('Seuraava katsaus ilmestyy');
        $later = $this->visit('/markkinakatsaus/2026-11')->assertSee('Uusin katsaus: Joulukuu 2026 →');
        $this->assertReviewPage($later, '2026-11', $files);
        $this->assertSame($this->articleHtml($november), $this->articleHtml($later));
        $this->assertSame(['2026-12', '2026-11', '2026-10'], array_keys(MarketReviews::published()));
        $urls = array_column(app(SitemapService::class)->getMarketReviewUrls(), 'lastmod', 'loc');
        $this->assertSame('2027-01-08', $urls[config('app.url').'/markkinakatsaus']);
        $this->assertSame('2026-12-05', $urls[config('app.url').'/markkinakatsaus/2026-11']);

        // A correction of December: refused without a note, shown with it, and only December changes.
        $corrected = $this->importBundle('2026-12', 8.88);
        $this->save($december, ['bundle_id' => $corrected]);
        $this->assertBlocked($december, 'correction_missing', 'corrections');
        $this->save($december, ['corrections' => [['date' => '2027-01-09', 'text' => 'Keskihinta oli **väärin**: 9,99 → 8,88 c/kWh.']]]);
        $this->publish($december);
        $page = $this->visit('/markkinakatsaus/2026-12')->assertSee('Korjaukset')->assertSee('9.1.2027')
            ->assertSee('Keskihinta oli <strong>väärin</strong>: 9,99 → 8,88 c/kWh.', false);
        $article = array_find((new LoadedPage($page->getContent()))->schemas(), fn (array $schema) => $schema['@type'] === 'Article');
        $this->assertSame(['2027-01-08', '2027-01-09'], [$article['datePublished'], $article['dateModified']]);
        $this->assertSame($this->reviewFiles('2026-12', 8.88)['luvut.csv'], $this->visit('/markkinakatsaus/2026-12.csv')->getContent());
        $this->assertSame($files['luvut.csv'], $this->visit('/markkinakatsaus/2026-11.csv')->getContent());
        $this->assertSame($this->articleHtml($november), $this->articleHtml($this->visit('/markkinakatsaus/2026-11')));
        $october = $this->visit('/markkinakatsaus/2026-10.csv')->assertOk();
        $this->assertSame(file_get_contents(resource_path('market-reviews/2026-10/luvut.csv')), $october->streamedContent());
    }

    /** @param  array<string, string>  $files */
    private function assertReviewPage(TestResponse $response, string $month, array $files): void
    {
        $response->assertOk()->assertSee('<link rel="canonical" href="'.config('app.url')."/markkinakatsaus/{$month}\">", false);
        $page = new LoadedPage($response->getContent());
        $this->assertSame(['Sähkömarkkinakatsaus marraskuu 2026'], $page->texts('//h1'));

        // The charts get the imported numbers, and each has them in a table as well.
        $this->assertSame(
            array_map(fn (int $i) => json_decode($files["kuva-{$i}.json"], true), [1, 2, 3]),
            array_map(fn (string $json) => json_decode($json, true), $page->values('//main//script[@type="application/json"]')),
        );
        $this->assertCount(3, $page->all('//figure//details//table'));

        // One link to the CSV, and the exact file behind it.
        $this->assertSame(["/markkinakatsaus/{$month}.csv"], $page->values('//main//a[contains(@href, ".csv")]/@href'));
        $csv = $this->visit("/markkinakatsaus/{$month}.csv")->assertOk();
        $this->assertSame($files['luvut.csv'], $csv->getContent());
        $csv->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('Content-Disposition', "attachment; filename=voltikka-markkinakatsaus-{$month}.csv");
    }

    public function test_the_real_editions_pass_every_rule_and_no_other_month(): void
    {
        foreach (['2026-10', '2026-11'] as $month) {
            $files = [];
            foreach (BundleValidator::FILES as $name) {
                $files[$name] = file_get_contents(resource_path("market-reviews/{$month}/{$name}"));
            }
            app(BundleValidator::class)->validate($month, $files);
            $error = $this->cmsError('cms:review-import', $this->bundleRequest('2026-12', $files));
            $this->assertSame('validation_failed', $error['code']);
            foreach (['kuva-1.json.months', 'kuva-2.json.days', 'kuva-3.json.x', 'luvut.csv.#', 'luvut.csv.spot_change_from_november'] as $path) {
                $this->assertArrayHasKey("files.{$path}", $error['fields']);
            }
        }
        $this->assertSame(0, CmsReviewBundle::query()->count());
    }

    public function test_each_broken_file_names_its_place(): void
    {
        $json = fn (callable $change) => function (string $text) use ($change) {
            $data = json_decode($text, true);
            $change($data);

            return json_encode($data);
        };
        $replace = fn (string $from, string $to) => fn (string $text) => str_replace($from, $to, $text);
        $cases = [
            ['kuva-1.json', fn () => '{', 'kuva-1.json'],
            ['kuva-1.json', $json(function (&$d) {
                $d['extra'] = 1;
            }), 'kuva-1.json'],
            ['kuva-1.json', $json(function (&$d) {
                $d['months'][0] = '2026-11';
            }), 'kuva-1.json.months'],
            ['kuva-1.json', $json(function (&$d) {
                array_pop($d['homes'][1]['fixed']);
            }), 'kuva-1.json.homes[1].fixed'],
            ['kuva-1.json', $json(function (&$d) {
                $d['homes'][0]['spot'][2] = null;
            }), 'kuva-1.json.homes[0].spot[2]'],
            ['kuva-1.json', $json(function (&$d) {
                $d['homes'][0]['spot'][2] = 999;
            }), 'kuva-1.json.homes[0].spot[2]'],
            ['kuva-2.json', $json(function (&$d) {
                array_pop($d['days']);
            }), 'kuva-2.json.days'],
            ['kuva-2.json', $json(function (&$d) {
                $d['price'][3] = null;
            }), 'kuva-2.json.price[3]'],
            ['kuva-2.json', $json(function (&$d) {
                $d['wind'][3] = '5';
            }), 'kuva-2.json.wind[3]'],
            ['kuva-2.json', $replace('"price_mean":7.77', '"price_mean":1e999'), 'kuva-2.json.price_mean'],
            ['kuva-3.json', $json(function (&$d) {
                $d['x'][5] += 3600;
            }), 'kuva-3.json.x'],
            ['kuva-3.json', $json(function (&$d) {
                $d['series'][1]['label'] = 'Muu';
            }), 'kuva-3.json.series[1].label'],
            ['luvut.csv', $replace('tunnus,kuvaus', 'tunnus,nimi'), 'luvut.csv[3]'],
            ...array_map(fn (string $source) => ['luvut.csv', $replace('https://voltikka.fi/markkinakatsaus/2026-11', $source), 'luvut.csv.#'], [
                'https://voltikka.fi/markkinakatsaus/2026-10',
                'https://voltikka.fi/markkinakatsaus/2026-11-old',
                'https://voltikka.fi/markkinakatsaus/2026-111',
                'https://voltikka.fi/markkinakatsaus/2026-11/x',
                'https://voltikka.fi/markkinakatsaus/2026-11.csv',
                'https://voltikka.fi/markkinakatsaus/2026-11?x=1',
                'https://voltikka.fi/markkinakatsaus',
                'https://voltikka.fi/x/markkinakatsaus/2026-11',
                'https://voltikka.fi.evil.example/markkinakatsaus/2026-11',
                'http://voltikka.fi/markkinakatsaus/2026-11',
                'voltikka.fi/markkinakatsaus/2026-11',
                'https://voltikka.fi/markkinakatsaus/2026-11 ja https://voltikka.fi/markkinakatsaus/2026-11/x',
                'Voltikka',
            ]),
            ['luvut.csv', $replace('7.77', '7.78'), 'luvut.csv.spot_mean'],
            ['luvut.csv', $replace('-12', '-12,5'), 'luvut.csv[5]'],
            ['luvut.csv', $replace('change_from_october', 'change_from_september'), 'luvut.csv.spot_change_from_october'],
            ['luvut.csv', fn (string $text) => $text."winter,Talven EEX-futuuri,9.1,c/kWh,\n", 'luvut.csv[8]'],
            ['luvut.csv', fn (string $text) => $text."flow,Siirto,9.1,MW,JAO\n", 'luvut.csv[8]'],
            ['luvut.csv', fn () => "\xFF\xFE", 'luvut.csv'],
            // The mean of the month against its days.
            ['kuva-2.json', $json(function (&$d) {
                $d['price'][3] += 1;
            }), 'kuva-2.json.price_mean'],
            ['kuva-2.json', $replace('"price_mean":7.77', '"price_mean":9.77'), 'kuva-2.json.price_mean'],
            // The change of the index against its line: 17.25 to 17.75 is 2.8986 %.
            ['luvut.csv', $replace(',2.9,', ',0.9,'), 'luvut.csv.seller_set_price_index_change_november'],
            ['luvut.csv', $replace(',2.9,', ',-2.9,'), 'luvut.csv.seller_set_price_index_change_november'],
            ['luvut.csv', $replace(',2.9,', ',2.95,'), 'luvut.csv.seller_set_price_index_change_november'],
            ['kuva-3.json', $json(function (&$d) {
                $d['series'][0]['values'][0] = 17.0;
            }), 'luvut.csv.seller_set_price_index_change_november'],
            ['luvut.csv', fn (string $text) => $text."seller_set_price_index,Hintaindeksi,17.25,c/kWh,\n", 'luvut.csv.seller_set_price_index'],
            ['kuva-3.json', $json(function (&$d) {
                $d['series'][0]['values'] = array_fill(0, 31, null);
            }), 'kuva-3.json.series[0].values'],
            // Only the last day of the previous month has a value.
            ['kuva-3.json', $json(function (&$d) {
                $d['series'][0]['values'] = [17.25, ...array_fill(0, 30, null)];
            }), 'kuva-3.json.series[0].values'],
            // A zero is not a gap, and no index is below zero.
            ['kuva-3.json', $json(function (&$d) {
                $d['series'][0]['values'][0] = 0;
            }), 'kuva-3.json.series[0].values[0]'],
            ['kuva-3.json', $json(function (&$d) {
                $d['series'][0]['values'][30] = 0.0;
            }), 'kuva-3.json.series[0].values[30]'],
            ['kuva-3.json', $json(function (&$d) {
                $d['series'][2]['values'][5] = -21.5;
            }), 'kuva-3.json.series[2].values[5]'],
            // Restricted data in the places that hold free text.
            ['luvut.csv', $replace('# Lähde:', '# Lähde: EEX,'), 'luvut.csv[2]'],
            ['luvut.csv', $replace('# Voltikka — keksitty', '# Voltikka, sähköfutuurit ja keksitty'), 'luvut.csv[1]'],
            ['luvut.csv', fn (string $text) => $text."# JAO: siirto 9.1\n", 'luvut.csv[8]'],
            ['kuva-1.json', $replace('Keksitty koti BE02', 'Keksitty koti, EEX_futures'), 'kuva-1.json.homes[1].title'],
        ];

        foreach ($cases as $i => [$name, $change, $path]) {
            $files = $this->reviewFiles('2026-11');
            $files[$name] = $change($files[$name]);
            try {
                app(BundleValidator::class)->validate('2026-11', $files);
                $this->fail("Case {$i} ({$path}) passed.");
            } catch (CmsException $exception) {
                $this->assertArrayHasKey("files.{$path}", $exception->fields, "Case {$i}: ".json_encode($exception->fields));
            }
        }
    }

    public function test_the_mean_of_a_month_counts_the_hours_of_a_clock_change(): void
    {
        foreach (['2026-10' => [24, 25, 745], '2027-03' => [27, 23, 743]] as $month => [$day, $hours, $all]) {
            // One expensive day, so that the plain mean of the days is another number.
            $files = fn (float $mean) => ['kuva-2.json' => json_encode(['price' => array_replace(array_fill(0, 31, 5), [$day => 105]), 'price_mean' => $mean]
                + json_decode($this->reviewFiles($month)['kuva-2.json'], true))] + $this->reviewFiles($month, $mean);
            app(BundleValidator::class)->validate($month, $files(round(5 + 100 * $hours / $all, 2)));
            try {
                app(BundleValidator::class)->validate($month, $files(round(5 + 100 / 31, 2)));
                $this->fail("The mean of the days passed for {$month}.");
            } catch (CmsException $exception) {
                $this->assertSame(['files.kuva-2.json.price_mean'], array_keys($exception->fields));
            }
        }
    }

    public function test_the_index_figures_follow_the_line_and_a_missing_day_stops_nothing(): void
    {
        $validate = function (string $change, string $rows = '', array $gaps = []): void {
            $files = $this->reviewFiles('2026-11');
            $files['luvut.csv'] = str_replace(',2.9,', ",{$change},", $files['luvut.csv']).$rows;
            $chart = json_decode($files['kuva-3.json'], true);
            $chart['series'][0]['values'] = array_replace($chart['series'][0]['values'], array_fill_keys($gaps, null));
            app(BundleValidator::class)->validate('2026-11', ['kuva-3.json' => json_encode($chart)] + $files);
        };

        // The number of decimals of the row decides.
        foreach (['3', '2.9', '2.90', '2.899'] as $change) {
            $validate($change);
        }
        $end = fn (string $value) => "seller_set_price_index,Hintaindeksi,{$value},c/kWh,\n";
        $validate('2.9', $end('17.75'));
        $validate('2.9', $end('17.8'));
        // Without the first or the last day there is nothing to compare with.
        $validate('1.5', gaps: [0]);
        $validate('1.5', $end('17.60'), gaps: [30]);
        $this->expectNotToPerformAssertions();
    }

    public function test_an_index_figure_is_the_rounded_value_of_the_line(): void
    {
        $accepts = function (float $start, float $end, string $change, string $index): bool {
            $files = $this->reviewFiles('2026-11');
            $files['luvut.csv'] = str_replace(',2.9,', ",{$change},", $files['luvut.csv'])."seller_set_price_index,Hintaindeksi,{$index},c/kWh,\n";
            $chart = json_decode($files['kuva-3.json'], true);
            $chart['series'][0]['values'] = array_replace($chart['series'][0]['values'], [0 => $start, 30 => $end]);
            try {
                app(BundleValidator::class)->validate('2026-11', ['kuva-3.json' => json_encode($chart)] + $files);
            } catch (CmsException) {
                return false;
            }

            return true;
        };

        // 0.7494 % and 13.0954: close to an edge, but not on it.
        $this->assertTrue($accepts(12.9980, 13.0954, '0.7', '13.10'));
        $this->assertFalse($accepts(12.9980, 13.0954, '0.8', '13.10'));
        $this->assertFalse($accepts(12.9980, 13.0954, '0.7', '13.09'));
        $this->assertTrue($accepts(13.0000, 13.0194, '0.1', '13.02'));
        $this->assertFalse($accepts(13.0000, 13.0194, '0.2', '13.02'));
        // Exactly on an edge both are right.
        $this->assertTrue($accepts(13.0000, 13.0250, '0.2', '13.02'));
        $this->assertTrue($accepts(13.0000, 13.0250, '0.2', '13.03'));
    }

    public function test_an_import_needs_the_four_files_and_changes_no_page(): void
    {
        $request = $this->bundleRequest('2026-12', $this->reviewFiles('2026-12'));
        $missing = $request;
        unset($missing['files']['kuva-3.json']);
        $this->assertSame(['files.kuva-3.json'], array_keys($this->cmsError('cms:review-import', $missing)['fields']));
        $broken = $request;
        $broken['files']['luvut.csv'] = 'AAAAA';
        $this->assertSame(['files.luvut.csv'], array_keys($this->cmsError('cms:review-import', $broken)['fields']));
        $this->assertSame('environment_mismatch', $this->cmsError('cms:review-import', ['environment' => 'production'] + $request)['code']);

        $files = array_fill_keys(array_keys($request['files']), str_repeat('////', 100_000));
        // The largest files with every slash escaped are read; what is wrong with them is said for each.
        $this->assertSame('validation_failed', $this->cmsError('cms:review-import', json_encode(['files' => $files] + $request))['code']);

        $first = $this->cms('cms:review-import', $request);
        $again = $this->cms('cms:review-import', $request);
        $this->assertSame([false, true, $first['id']], [$first['repeated'], $again['repeated'], $again['id']]);
        $this->assertSame([1, 0, 0], [CmsReviewBundle::query()->count(), DB::table('cms_contents')->count(), DB::table('cms_events')->count()]);
        $this->visit('/markkinakatsaus/2026-12.csv')->assertNotFound();
    }

    public function test_the_imported_data_is_listed_the_newest_first_without_the_files(): void
    {
        $this->assertSame(['total' => 0, 'items' => []], $this->cms('cms:review-list'));
        $december = $this->cms('cms:review-import', $this->bundleRequest('2026-12', $this->reviewFiles('2026-12')));
        Carbon::setTestNow('2026-12-23 11:00:00');
        $corrected = $this->importBundle('2026-12', 6.66);
        $january = $this->importBundle('2027-01');

        $list = $this->cms('cms:review-list');
        $this->assertSame(3, $list['total']);
        $this->assertSame([$january, $corrected, $december['id']], array_column($list['items'], 'id'));
        $this->assertSame([$corrected, $december['id']], array_column($this->cms('cms:review-list', ['month' => '2026-12'])['items'], 'id'));
        $item = end($list['items']);
        $this->assertSame(['id', 'month', 'sha256', 'actor', 'created_at'], array_keys($item));
        $this->assertSame(
            ['2026-12', $december['sha256'], 'Claude', '2026-12-23T10:00:00Z'],
            [$item['month'], $item['sha256'], $item['actor']['name'], $item['created_at']],
        );
        $this->assertSame(['month'], array_keys($this->cmsError('cms:review-list', ['month' => 'joulukuu'])['fields']));
    }

    public function test_a_review_needs_the_data_of_its_own_month(): void
    {
        $id = $this->create('review', $this->reviewDocument('2026-12'));
        $this->assertBlocked($id, 'bundle_missing', 'bundle_id');

        // A save refuses other data, so neither a draft nor its preview can show another month.
        $january = $this->importBundle('2027-01');
        $shown = $this->cms('cms:show', ['id' => $id]);
        $request = $this->asAgent(['id' => $id, 'expected_version' => $shown['version']]);
        foreach ([['bundle_id' => $january], ['month' => '2027-01', 'bundle_id' => $this->importBundle('2026-12')]] as $change) {
            $error = $this->cmsError('cms:save', $request + ['document' => $change + $shown['document']]);
            $this->assertSame(['validation_failed', ['bundle_id']], [$error['code'], array_keys($error['fields'])]);
        }
        $error = $this->cmsError('cms:save', $this->asAgent(['type' => 'review', 'document' => $this->reviewDocument('2026-12', ['bundle_id' => $january])]));
        $this->assertSame(['bundle_id'], array_keys($error['fields']));

        // The publication has the last word on a revision that is stored all the same.
        DB::table('cms_revisions')->update(['document' => json_encode(['bundle_id' => $january] + $shown['document'])]);
        $this->app->forgetScopedInstances();
        $this->assertBlocked($id, 'invalid_document', 'bundle_id');

        // A month of the code stays with the code.
        $november = $this->create('review', $this->reviewDocument('2026-11', ['bundle_id' => $this->importBundle('2026-11')]));
        $this->assertBlocked($november, 'path_taken', 'month');
        $this->visit('/markkinakatsaus/2026-11')->assertSee('10,33')->assertDontSee('Leuto harjoituskuu');
    }

    public function test_a_published_review_keeps_its_month(): void
    {
        $id = $this->create('review', $this->reviewDocument('2026-12', ['bundle_id' => $this->importBundle('2026-12')]));
        // A draft can still change it.
        $this->save($id, ['month' => '2027-01', 'bundle_id' => $this->importBundle('2027-01')]);
        $this->publish($id);

        $this->save($id, ['month' => '2027-02', 'bundle_id' => $this->importBundle('2027-02')]);
        $this->assertBlocked($id, 'month_fixed', 'month');
        $this->cms('cms:unpublish', $this->publishRequest($id, 'unpublish'));
        $this->assertBlocked($id, 'month_fixed', 'month');
    }

    public function test_other_data_needs_a_note_also_after_an_unpublish(): void
    {
        $first = $this->importBundle('2026-12');
        $id = $this->create('review', $this->reviewDocument('2026-12', ['bundle_id' => $first]));
        $this->publish($id);
        // Other text with the same data needs no note.
        $this->save($id, ['lead' => 'Selvempi tiivistys.']);
        $this->publish($id);

        $this->cms('cms:unpublish', $this->publishRequest($id, 'unpublish'));
        $this->visit('/markkinakatsaus/2026-12')->assertNotFound();
        $this->visit('/markkinakatsaus/2026-12.csv')->assertNotFound();
        $this->save($id, ['bundle_id' => $this->importBundle('2026-12', 6.66)]);
        $this->assertBlocked($id, 'correction_missing', 'corrections');
        $note = ['date' => '2027-01-10', 'text' => 'Keskihinta korjattu.'];
        $this->save($id, ['corrections' => [$note]]);
        $this->publish($id);

        // An old note does not cover the next change.
        $this->save($id, ['bundle_id' => $first]);
        $this->assertBlocked($id, 'correction_missing', 'corrections');
    }

    public function test_published_notes_stay_and_only_a_new_note_explains_new_data(): void
    {
        $note = fn (int $day, string $text) => ['date' => "2027-01-{$day}", 'text' => $text];
        [$a, $b, $c] = [$note(10, 'Keskihinta oli **7,77**.'), $note(11, 'Indeksi korjattu.'), $note(12, 'Kolmas korjaus.')];
        $first = $this->importBundle('2026-12');
        $second = $this->importBundle('2026-12', 6.66);
        $third = $this->importBundle('2026-12', 5.55);
        $id = $this->create('review', $this->reviewDocument('2026-12', ['bundle_id' => $first]));
        $this->publish($id);
        $this->save($id, ['bundle_id' => $second, 'corrections' => [$a]]);
        $this->publish($id);
        $public = $this->articleHtml($this->visit('/markkinakatsaus/2026-12')->assertSee('Keskihinta oli <strong>7,77</strong>.', false));

        $refused = function () use ($id, $first, $second, $third, $a, $b, $c): void {
            foreach ([
                [$second, [], 'correction_removed'],
                [$second, [$b], 'correction_removed'],
                [$second, [$b, $a], 'correction_removed'],
                [$second, [['text' => 'Keskihinta oli 7,77.'] + $a], 'correction_removed'],
                [$third, [$b, $c], 'correction_removed'],
                [$third, [$a], 'correction_missing'],
                [$third, [$a, $a], 'correction_missing'],
                // Back to the first data is a change as well.
                [$first, [$a], 'correction_missing'],
            ] as [$bundle, $notes, $code]) {
                $this->save($id, ['bundle_id' => $bundle, 'corrections' => $notes]);
                $this->assertBlocked($id, $code, 'corrections');
            }
            // The first revision comes from before the note.
            $this->cms('cms:restore', $this->asAgent(['id' => $id, 'revision' => 1, 'expected_version' => $this->version($id)]));
            $this->assertBlocked($id, 'correction_removed', 'corrections');
        };
        $refused();
        $this->assertSame($public, $this->articleHtml($this->visit('/markkinakatsaus/2026-12')));
        $this->cms('cms:unpublish', $this->publishRequest($id, 'unpublish'));
        $refused();

        // The same data takes another note, and other data takes a new one after the old ones.
        $this->save($id, ['bundle_id' => $second, 'corrections' => [$a, $b]]);
        $this->publish($id);
        $this->save($id, ['bundle_id' => $third, 'corrections' => [$a, $b, $c]]);
        $this->publish($id);
        $page = new LoadedPage($this->visit('/markkinakatsaus/2026-12')->getContent());
        $this->assertStringContainsString('Kolmas korjaus.', $page->section('mr-corrections-title'));
    }

    public function test_a_private_correction_shows_only_in_its_preview(): void
    {
        $old = $this->reviewFiles('2026-12', 9.99);
        $new = $this->reviewFiles('2026-12', 8.88);
        $id = $this->create('review', $this->reviewDocument('2026-12', ['bundle_id' => $this->importBundle('2026-12', 9.99)]));
        $this->publish($id);
        $urls = ['/markkinakatsaus', '/markkinakatsaus/2026-12', '/', '/markkinakatsaus/2026-12.csv'];
        $charts = fn (array $files) => array_map(fn (int $i) => json_decode($files["kuva-{$i}.json"], true), [1, 2, 3]);
        $shown = fn (string $html) => array_map(
            fn (string $json) => json_decode($json, true),
            (new LoadedPage($html))->values('//main//script[@type="application/json"]'),
        );

        $blocks = $this->reviewDocument('2026-12')['blocks'];
        $blocks[0]['items'][0]['value'] = '8,88 c';
        $this->save($id, [
            'bundle_id' => $this->importBundle('2026-12', 8.88),
            'lead' => 'Korjattu tiivistelmä.',
            'teaser' => 'Korjattu rivi etusivulle.',
            'blocks' => [...$blocks, ['id' => 'new', 'type' => 'prose', 'markdown' => 'Korjattu kappale.']],
            'corrections' => [['date' => '2027-01-09', 'text' => 'Keskihinta oli väärin.']],
        ]);
        $corrected = ['8,88 c', 'Korjattu tiivistelmä.', 'Korjattu kappale.', 'Keskihinta oli väärin.'];

        $html = $this->cms('cms:preview', ['id' => $id])['html'];
        foreach ($corrected as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertSame($charts($new), $shown($html));
        $csv = (new LoadedPage($html))->values('//main//a[starts-with(@href, "data:text/csv")]/@href');
        $this->assertSame(['data:text/csv;charset=utf-8;base64,'.base64_encode($new['luvut.csv'])], $csv);

        // Every public place keeps the published edition.
        foreach ($urls as $url) {
            $page = $this->visit($url)->assertOk();
            foreach ([...$corrected, 'Korjattu rivi etusivulle.', '8.88'] as $text) {
                $page->assertDontSee($text);
            }
        }
        $this->visit('/')->assertSee('Harjoituskuu oli leuto, ja talvi on tasainen.');
        $this->assertSame($old['luvut.csv'], $this->visit($urls[3])->getContent());
        foreach ([$urls[0], $urls[1]] as $url) {
            $this->assertSame($charts($old), $shown($this->visit($url)->getContent()));
        }

        $this->publish($id);
        foreach ([$urls[0], $urls[1]] as $url) {
            $page = $this->visit($url);
            array_map($page->assertSee(...), $corrected);
            $this->assertSame($charts($new), $shown($page->getContent()));
        }
        $this->visit('/')->assertSee('Korjattu rivi etusivulle.');
        $this->assertSame($new['luvut.csv'], $this->visit($urls[3])->getContent());
    }

    public function test_the_video_of_a_review_shows_on_the_page_and_on_the_home_page(): void
    {
        $video = $this->videoBlock();
        $document = $this->reviewDocument('2026-12', ['bundle_id' => $this->importBundle('2026-12')]);
        $id = $this->create('review', ['blocks' => [$video, ...$document['blocks']]] + $document);

        // The preview shows the poster itself and no player.
        $page = new LoadedPage($this->cms('cms:preview', ['id' => $id])['html']);
        $this->assertCount(1, $page->all('//section[@id="video"]'));
        $this->assertStringStartsWith('data:image/', $page->values('//section[@id="video"]//img/@src')[0]);
        $this->assertStringNotContainsString('abcdefghijk', $page->html);
        $this->assertCount(0, $page->all('//section[@id="video"]//a | //iframe'));

        $this->publish($id);
        $page = new LoadedPage($this->visit('/markkinakatsaus/2026-12')->assertOk()->getContent());
        // Above the text, once: the body does not repeat it.
        $this->assertCount(1, $page->all('//section[contains(@class, "mr-video")]'));
        $this->assertSame(['https://www.youtube.com/watch?v=abcdefghijk'], $page->values('//section[@id="video"]//a/@href'));
        $this->assertSame(['6:12'], $page->texts('//section[@id="video"]//*[@class="mr-video-time"]'));
        $address = parse_url($page->values('//section[@id="video"]//img/@src')[0], PHP_URL_PATH);
        $this->assertNotSame('', $this->visit($address)->assertOk()->assertHeader('Content-Type', 'image/webp')->getContent());
        $schema = array_find($page->schemas(), fn (array $schema) => $schema['@type'] === 'VideoObject');
        $this->assertSame(['Keksitty katsaus videona', 'PT6M12S'], [$schema['name'], $schema['duration']]);
        $this->assertStringContainsString('abcdefghijk', $schema['embedUrl']);

        $home = new LoadedPage($this->visit('/')->getContent());
        $this->assertSame(['Katso video, 6:12'], $home->texts('//a[@href="/markkinakatsaus#video"]'));

        // Without the review nobody gets the poster, and the previous edition is the latest again.
        $this->cms('cms:unpublish', $this->publishRequest($id, 'unpublish'));
        $this->visit($address)->assertNotFound();
        $this->visit('/')->assertDontSee('6:12')->assertSee('Uusin sähkömarkkinakatsaus · Marraskuu 2026');
    }

    public function test_the_ids_and_times_of_a_video_and_the_picture_of_a_home_are_checked_together(): void
    {
        $block = $this->videoBlock();
        $video = fn (string $id, string $duration = 'PT5M33S', string $label = '5:33') => ['id' => $id, 'duration' => $duration, 'duration_label' => $label] + $block;
        $heading = fn (string $anchor, array $more = []) => $more + ['id' => 'h', 'type' => 'heading', 'level' => 2, 'text' => 'Otsikko', 'anchor' => $anchor];
        $home = ['home' => ['art' => 'home-house', 'kwh' => 11100]];
        $save = fn (array $blocks) => $this->asAgent(['type' => 'review', 'document' => $this->reviewDocument('2026-12', ['blocks' => $blocks])]);

        foreach ([
            [[$heading('video')], 'blocks[0].anchor'],
            [[$heading('mr-video-title')], 'blocks[0].anchor'],
            // The heading can stand before the video that has the id.
            [[$heading('video-b'), $video('a'), $video('b')], 'blocks[0].anchor'],
            [[$video('a'), $video('b'), $heading('mr-video-title-b')], 'blocks[2].anchor'],
            [[$video('a', 'PT5M33S', '5:34')], 'blocks[0].duration_label'],
            [[$video('a', 'PT6M', '5:60')], 'blocks[0].duration_label'],
            [[$video('a', 'PT2H', '1:60:00')], 'blocks[0].duration_label'],
            [[$video('a', 'PT5H33M', '5:33')], 'blocks[0].duration_label'],
            [[$heading('koti', ['level' => 3] + $home)], 'blocks[0].home'],
        ] as [$blocks, $path]) {
            $this->assertSame([$path], array_keys($this->cmsError('cms:save', $save($blocks))['fields']), $path);
        }
        foreach (['PT5M33S' => '5:33', 'PT1H2M3S' => '1:02:03', 'PT62M3S' => '62:03', 'PT45S' => '0:45'] as $duration => $label) {
            $this->cms('cms:save', $save([$video('a', $duration, $label), $heading('koti', $home)]));
        }
    }

    public function test_a_page_reads_the_reviews_once(): void
    {
        $id = $this->create('review', $this->reviewDocument('2026-12', ['bundle_id' => $this->importBundle('2026-12')]));
        $this->publish($id);
        $reads = 0;
        DB::listen(function ($query) use (&$reads) {
            $reads += (int) (str_contains($query->sql, 'cms_contents') && in_array('review', $query->bindings, true));
        });

        foreach (['/markkinakatsaus', '/', '/markkinakatsaus/2026-12.csv'] as $url) {
            $reads = 0;
            $this->visit($url)->assertOk();
            $this->assertSame(1, $reads, $url);
        }
    }

    public function test_a_review_without_parts_that_need_data_still_offers_its_csv(): void
    {
        $id = $this->create('review', $this->reviewDocument('2026-12', [
            'bundle_id' => $this->importBundle('2026-12'),
            'blocks' => [['id' => 'text', 'type' => 'prose', 'markdown' => 'Lyhyt katsaus.']],
        ]));
        $this->publish($id);

        $page = new LoadedPage($this->visit('/markkinakatsaus/2026-12')->assertOk()->getContent());
        $this->assertCount(1, $page->all('//main//a[@href="/markkinakatsaus/2026-12.csv"]'));
        $this->assertCount(0, $page->all('//canvas'));
    }

    /**
     * The text and figures of the editions in code, as they were before the figures became shared
     * partials. A deliberate change of a component that they use needs new hashes; a published
     * figure never changes without a dated note.
     */
    public function test_the_october_and_november_reviews_are_unchanged(): void
    {
        foreach ([
            '2026-10' => 'cff107773223bcfc0ccdd43a5a86fa27dc32dd05d8bfa5049e79f1b6c5255379',
            '2026-11' => 'fcea9257b9eba219362e7b2c697fbf1d10a07e11862111741338c2e2fc1ec012',
        ] as $month => $sha256) {
            $html = $this->visit("/markkinakatsaus/{$month}")->assertOk()->getContent();
            preg_match('~<section class="mr-score".*?</section>~s', $html, $score);
            preg_match('~<article class="vk-lr-article.*</article>~s', $html, $article);
            // The art files have the host in their address.
            $this->assertSame($sha256, hash('sha256', str_replace(rtrim(asset(''), '/'), '', $score[0].$article[0])), $month);
        }
    }

    /** November 2026 as if it had never shipped: no config entry, so its view and files are never used. */
    private function withoutTheNovemberOfTheCode(): void
    {
        $editions = config('market_reviews.editions');
        unset($editions['2026-11']);
        config(['market_reviews.editions' => $editions]);
    }

    /** @return array<string, mixed> a video with an uploaded poster */
    private function videoBlock(): array
    {
        $poster = $this->cms('cms:media-upload', $this->asAgent([
            'file' => base64_encode(UploadedFile::fake()->image('kansi.png', 1280, 720)->getContent()),
            'title' => 'Keksitty kansi', 'alt' => 'Keksitty kansikuva.',
        ]));

        return [
            'id' => 'video', 'type' => 'video', 'youtube_id' => 'abcdefghijk', 'title' => 'Keksitty katsaus videona', 'uploaded_on' => '2027-01-08',
            'duration' => 'PT6M12S', 'duration_label' => '6:12', 'poster_asset_id' => $poster['id'], 'caption' => 'Keksitty video.',
        ];
    }

    /** A page as its own request: the reviews are read once for each request. */
    private function visit(string $url): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->get($url);
    }

    /** The frozen part of a review page, without the list of the other reviews. */
    private function articleHtml(TestResponse $response): string
    {
        preg_match('~<article class="vk-lr-article.*</article>~s', $response->getContent(), $match);

        return $match[0];
    }

    private function assertBlocked(string $id, string $code, string $field): void
    {
        $impact = $this->cms('cms:impact', ['id' => $id]);
        $this->assertContains($code, array_column($impact['blockers'], 'code'));
        $error = $this->cmsError('cms:publish', $this->publishRequest($id));
        $this->assertArrayHasKey($field, $error['fields']);
    }
}
