<?php

namespace Tests\Feature\Cms;

use App\Models\Cms\CmsReviewBundle;
use App\Services\Cms\CmsException;
use App\Services\Cms\Reviews\BundleValidator;
use App\Services\SitemapService;
use App\Support\MarketReviews;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ['luvut.csv', $replace('markkinakatsaus/2026-11', 'markkinakatsaus/2026-10'), 'luvut.csv.#'],
            ['luvut.csv', $replace('7.77', '7.78'), 'luvut.csv.spot_mean'],
            ['luvut.csv', $replace('-12', '-12,5'), 'luvut.csv[5]'],
            ['luvut.csv', $replace('change_from_october', 'change_from_september'), 'luvut.csv.spot_change_from_october'],
            ['luvut.csv', fn (string $text) => $text."winter,Talven EEX-futuuri,9.1,c/kWh,\n", 'luvut.csv[8]'],
            ['luvut.csv', fn (string $text) => $text."flow,Siirto,9.1,MW,JAO\n", 'luvut.csv[8]'],
            ['luvut.csv', fn () => "\xFF\xFE", 'luvut.csv'],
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

        $first = $this->cms('cms:review-import', $request);
        $again = $this->cms('cms:review-import', $request);
        $this->assertSame([false, true, $first['id']], [$first['repeated'], $again['repeated'], $again['id']]);
        $this->assertSame([1, 0, 0], [CmsReviewBundle::query()->count(), DB::table('cms_contents')->count(), DB::table('cms_events')->count()]);
        $this->visit('/markkinakatsaus/2026-12.csv')->assertNotFound();
    }

    public function test_a_review_needs_the_data_of_its_own_month(): void
    {
        $id = $this->create('review', $this->reviewDocument('2026-12'));
        $this->assertBlocked($id, 'bundle_missing', 'bundle_id');
        $this->save($id, ['bundle_id' => $this->importBundle('2027-01')]);
        $this->assertBlocked($id, 'bundle_month', 'bundle_id');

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

        // An old note does not cover the next change, and it stays.
        $this->save($id, ['bundle_id' => $first]);
        $this->assertBlocked($id, 'correction_missing', 'corrections');
        $this->save($id, ['bundle_id' => $this->importBundle('2026-12', 6.66), 'corrections' => []]);
        $this->assertBlocked($id, 'correction_removed', 'corrections');
    }

    public function test_a_page_reads_the_reviews_once(): void
    {
        $id = $this->create('review', $this->reviewDocument('2026-12', ['bundle_id' => $this->importBundle('2026-12')]));
        $this->publish($id);
        $reads = 0;
        DB::listen(function ($query) use (&$reads) {
            $reads += (int) (str_contains($query->sql, '"cms_contents"') && in_array('review', $query->bindings, true));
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
