<?php

namespace Tests\Feature\Cms;

use App\Models\User;
use App\Services\Cms\Documents\Widgets;
use App\Services\Cms\Rendering\PreviewRenderer;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsReviewBundles;
use Tests\Concerns\RunsCmsCommands;
use Tests\TestCase;

/** The private preview: who can open it, and that its one HTML string needs no other file or site. */
class CmsPreviewTest extends TestCase
{
    use BuildsReviewBundles;
    use RefreshDatabase;
    use RunsCmsCommands;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-23 10:00:00');
        config(['cms.bundled_path' => base_path('tests/Fixtures/none')]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_only_an_administrator_opens_a_preview(): void
    {
        $id = $this->create('article', $this->article(['title' => 'Salainen luonnos']));
        $url = "/admin/cms-preview/{$id}";

        $this->get($url)->assertRedirect('/admin/login')->assertDontSee('Salainen luonnos');
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden()->assertDontSee('Salainen luonnos');
        $this->get('/artikkeli/lammitys-talvella')->assertNotFound();

        $response = $this->asAdmin($url)->assertOk()->assertSee('Salainen luonnos')->assertSee('Yksityinen esikatselu');
        $this->assertEqualsCanonicalizing(['private', 'no-store'], explode(', ', $response->headers->get('Cache-Control')));
        $this->assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString('<meta name="robots" content="noindex,nofollow">', $response->getContent());
        $this->assertSame([0, 0], [DB::table('cms_paths')->count(), DB::table('cms_events')->where('event', 'published')->count()]);
        $this->asAdmin('/admin/cms-preview/ei-ole')->assertNotFound();
        $this->asAdmin("{$url}/7")->assertNotFound();
    }

    public function test_a_preview_shows_the_exact_revision(): void
    {
        $id = $this->create('article', $this->article(['title' => 'Ensimmäinen']));
        $this->publish($id);
        $this->save($id, ['title' => 'Toinen']);

        $this->asAdmin("/admin/cms-preview/{$id}")->assertSee('Toinen')->assertSee('versio 2, ei julkaistu')->assertDontSee('Ensimmäinen<', false);
        $this->asAdmin("/admin/cms-preview/{$id}/published")->assertSee('Ensimmäinen')->assertSee('versio 1, julkaistu');
        $this->assertStringContainsString('Ensimmäinen', $this->cms('cms:preview', ['id' => $id, 'revision' => 1])['html']);
        $this->assertSame(2, $this->cms('cms:preview', ['id' => $id])['revision']);
        $this->assertSame('not_found', $this->cmsError('cms:preview', ['id' => $id, 'revision' => 9])['code']);
    }

    public function test_the_preview_is_one_file_that_loads_nothing(): void
    {
        $draft = $this->create('article', $this->article(['slug' => 'toinen', 'title' => 'Toinen luonnos']));
        ob_start();
        imagepng(imagecreatetruecolor(1300, 700));
        $image = $this->cms('cms:media-upload', $this->asAgent(['file' => base64_encode((string) ob_get_clean()), 'title' => 'Kuva', 'alt' => 'Kettu']))['id'];
        $this->seedChartData();
        $widgets = array_keys(Widgets::BLOCK);
        $id = $this->create('article', $this->article(['social_image' => ['asset_id' => $image, 'alt' => 'Kettu'], 'lead_widget' => 'spot-market-conclusion', 'blocks' => [
            ['id' => 'v', 'type' => 'video', 'youtube_id' => 'IGBJ1NcPGkI', 'title' => 'Video', 'uploaded_on' => '2026-12-07', 'duration' => 'PT3M', 'duration_label' => '3:00', 'poster_asset_id' => $image, 'caption' => 'Video.'],
            ['id' => 'p', 'type' => 'prose', 'markdown' => "[Hinta](/spot-price), [luonnos](cms:{$draft}) ja [lähde](https://example.com/a)."],
            ['id' => 'h', 'type' => 'heading', 'level' => 2, 'text' => 'Talo', 'anchor' => 'talo', 'home' => ['art' => 'home-house', 'kwh' => 18000]],
            ['id' => 'i', 'type' => 'image', 'asset_id' => $image],
            ['id' => 's', 'type' => 'interlude', 'art' => 'interlude-walk'],
            ...array_map(fn (string $widget) => ['id' => $widget, 'type' => 'widget', 'widget' => $widget], $widgets),
        ]]));

        $result = $this->cms('cms:preview', ['id' => $id]);
        $this->assertEqualsCanonicalizing($widgets, array_keys($result['live']));
        $this->assertStringContainsString('Esikatselu on luotu ', $result['html']);
        $this->assertStringNotContainsString('laskettu '.now('Europe/Helsinki')->format('j.n.Y'), $result['html']);
        foreach ([$result['html'], $this->asAdmin("/admin/cms-preview/{$id}")->assertOk()->getContent()] as $html) {
            $this->assertLoadsNothing($html);
            $page = $this->parse($html);
            $this->assertCount(0, $page->query('//iframe | //*[@srcset]'));
            $this->assertGreaterThanOrEqual(4, $page->query('//img[starts-with(@src, "data:image/")]')->length);
            $this->assertStringNotContainsString('embed:', $html);
            // The poster and the image block, once each.
            $file = DB::table('cms_asset_variants')->where(['asset_id' => $image, 'name' => '1280'])->value('data');
            $this->assertSame(2, substr_count($html, $file));
            // The chart code is inside, once, and the charts of the page use it.
            $this->assertCount(1, $page->query('//script[@type="module" and contains(., "Chart.js v4")]'));
            $this->assertNotCount(0, $page->query('//canvas'));

            $links = [];
            foreach ($page->query('//main//a') as $link) {
                $links[trim($link->textContent)] = [$link->getAttribute('href'), $link->hasAttribute('data-private-preview')];
            }
            $this->assertSame([config('app.url').'/spot-price', false], $links['Hinta']);
            $this->assertSame([route('filament.admin.cms-preview', ['content' => $draft]), true], $links['luonnos']);
            $this->assertSame(['https://example.com/a', false], $links['lähde']);
        }
    }

    public function test_categories_and_reviews_have_a_preview(): void
    {
        $category = $this->create('category', ['title' => 'Talvi', 'slug' => 'talvi', 'seo_title' => 'Talvi', 'seo_description' => 'Talvi.', 'blocks' => []]);
        $review = $this->create('review', ['month' => '2026-12', 'title' => 'Kylmä joulukuu', 'lead' => 'Hinta nousi.', 'seo_description' => 'Joulukuu.', 'teaser' => 'Hinta nousi.', 'published_on' => '2026-12-31', 'blocks' => [
            ['id' => 'k', 'type' => 'review_figure', 'number' => 1],
        ]]);

        foreach ([$category => 'Talvi', $review => 'Sähkömarkkinakatsaus joulukuu 2026'] as $id => $title) {
            $html = $this->cms('cms:preview', ['id' => $id])['html'];
            $this->assertLoadsNothing($html);
            $this->assertSame($title, trim($this->parse($html)->query('//h1')->item(0)->textContent));
        }
        $this->assertStringContainsString('Kylmä joulukuu', $html);
        $this->assertStringContainsString('</strong>, kategoria, versio 1', $this->cms('cms:preview', ['id' => $category])['html']);

        $data = $this->importBundle('2026-12');
        $charts = $this->create('review', $this->reviewDocument('2026-12', ['bundle_id' => $data]));
        $html = $this->cms('cms:preview', ['id' => $charts])['html'];
        $this->assertLoadsNothing($html);
        $page = $this->parse($html);
        $this->assertSame(1, $page->query('//div[@data-line-chart="seller-set-index"]')->length);
        $this->assertSame(3, $page->query('//canvas[@data-review-chart="bill-outlook"] | //canvas[@data-review-chart="daily-drivers"]')->length);
        $this->assertSame(1, $page->query('//a[starts-with(@href, "data:text/csv") and @download="voltikka-markkinakatsaus-2026-12.csv"]')->length);
    }

    /** The size of the files is known before the first one is read: production has 128 MB of memory. */
    public function test_a_preview_with_too_many_picture_bytes_says_so_and_loads_none(): void
    {
        ob_start();
        imagepng(imagecreatetruecolor(1280, 720));
        $image = $this->cms('cms:media-upload', $this->asAgent(['file' => base64_encode((string) ob_get_clean()), 'title' => 'Kuva', 'alt' => 'Kettu']))['id'];
        $size = fn (int $bytes) => DB::table('cms_asset_variants')->where('asset_id', $image)->update(['bytes' => $bytes]);
        $limit = PreviewRenderer::MAX_PICTURE_BYTES;

        $article = $this->create('article', $this->article(['blocks' => [
            ['id' => 'v', 'type' => 'video', 'youtube_id' => 'IGBJ1NcPGkI', 'title' => 'Video', 'uploaded_on' => '2026-12-07', 'duration' => 'PT3M', 'duration_label' => '3:00', 'poster_asset_id' => $image, 'caption' => 'Video.'],
            ['id' => 'i', 'type' => 'image', 'asset_id' => $image],
        ]]));
        $size(intdiv($limit, 2) - 200_000);
        $this->cms('cms:preview', ['id' => $article]);

        // The same file twice: each use counts.
        $size(intdiv($limit, 2) + 1);
        DB::enableQueryLog();
        $error = $this->cmsError('cms:preview', ['id' => $article]);
        $response = $this->asAdmin("/admin/cms-preview/{$article}")->assertStatus(422);
        $this->assertSame(['validation_failed', $limit], [$error['code'], $error['details']['max_picture_bytes']]);
        $this->assertGreaterThan($limit, $error['details']['picture_bytes']);
        $this->assertStringContainsString('the limit is 10 MB', $error['message']);
        $this->assertSame($error['message'], $response->getContent());
        $this->assertStringStartsWith('text/plain', $response->headers->get('Content-Type'));
        $this->assertEqualsCanonicalizing(['private', 'no-store'], explode(', ', $response->headers->get('Cache-Control')));
        $this->assertSame([], array_filter(DB::getQueryLog(), fn (array $query) => str_contains($query['query'], 'cms_asset_variants') && preg_match('~\*|"data"~', $query['query'])));

        // The pictures of a listing count too.
        $category = $this->create('category', ['title' => 'Talvi', 'slug' => 'talvi', 'seo_title' => 'Talvi', 'seo_description' => 'Talvi.', 'blocks' => []]);
        $this->publish($category);
        foreach (['yksi', 'kaksi'] as $slug) {
            $this->publish($this->create('article', $this->article(['slug' => $slug, 'primary_category_id' => $category, 'blocks' => [['id' => 'i', 'type' => 'image', 'asset_id' => $image]]])));
        }
        $this->assertSame('validation_failed', $this->cmsError('cms:preview', ['id' => $category])['code']);
    }

    private function assertLoadsNothing(string $html): void
    {
        $page = $this->parse($html);
        foreach ($page->query('//@src | //link/@href | //@poster | //object/@data | //*[local-name()="use" or local-name()="image"]/@href') as $address) {
            $this->assertStringStartsWith('data:', $address->nodeValue, $address->parentNode->nodeName);
        }
        foreach ($page->query('//style | //@style') as $style) {
            $this->assertDoesNotMatchRegularExpression('~url\(\s*+["\']?+(?!data:)~', $style->textContent);
            $this->assertStringNotContainsString('@import', $style->textContent);
        }
        $this->assertStringContainsString("default-src 'none'", $page->query('//meta[@http-equiv="Content-Security-Policy"]/@content')->item(0)->nodeValue);
        foreach (['googletagmanager', 'google.com', 'googleapis', 'gstatic', 'youtube', 'ytimg', 'jsdelivr', 'plausible', 'livewire.js', 'data-page-feedback', 'data-page-action-strip', 'consent-banner'] as $absent) {
            $this->assertStringNotContainsStringIgnoringCase($absent, $html);
        }
    }

    private function parse(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR | LIBXML_PARSEHUGE);

        return new DOMXPath($document);
    }

    private function asAdmin(string $url): TestResponse
    {
        $this->app->forgetScopedInstances();

        return $this->actingAs(User::factory()->create(['is_admin' => true]))->get($url);
    }

    private function seedChartData(): void
    {
        foreach (['2026-11-01', '2026-12-01'] as $start) {
            DB::table('spot_price_averages')->insert([
                'region' => 'FI', 'period_type' => 'monthly', 'period_start' => $start, 'period_end' => $start, 'hours_count' => 720,
                ...array_fill_keys(['avg_price_without_tax', 'day_avg_without_tax', 'night_avg_without_tax', 'avg_price_with_tax', 'day_avg_with_tax', 'night_avg_with_tax'], 8),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
