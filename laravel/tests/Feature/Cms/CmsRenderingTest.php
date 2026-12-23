<?php

namespace Tests\Feature\Cms;

use App\Services\Cms\Documents\Widgets;
use App\Services\Cms\Rendering\RenderContext;
use App\Services\Cms\Rendering\WidgetViews;
use DOMElement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RunsCmsCommands;
use Tests\TestCase;

/** The public article, category and index pages: blocks, widgets, search metadata and safety. */
class CmsRenderingTest extends TestCase
{
    use RefreshDatabase;
    use RunsCmsCommands;

    private const PATH = '/artikkeli/lammitys-talvella';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-23 10:00:00');
        Cache::flush();
        config(['cms.bundled_path' => base_path('tests/Fixtures/none'), 'canonical_pricing.enabled' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_each_block_has_its_markup_and_the_page_its_section_list(): void
    {
        $draft = $this->create('article', $this->article(['slug' => 'luonnos', 'title' => 'Luonnos']));
        $page = $this->publishedArticle([
            ['type' => 'prose', 'markdown' => "Ensin **vastaus**, sitten [hinta](/spot-price) ja [luonnos](cms:{$draft}).\n\nToinen kappale."],
            ['type' => 'heading', 'level' => 2, 'text' => 'Mistä hinta syntyy', 'anchor' => 'hinta', 'toc_label' => 'Hinta'],
            ['type' => 'prose', 'markdown' => "- Tuuli\n- Pakkanen\n\n> Kylmä viikko maksaa."],
            ['type' => 'table', 'style' => 'factors', 'headers' => ['Tekijä', 'Vaikutus', 'Miksi'], 'rows' => [['Tuuli', '↓ laski', 'Tuuli.'], ['Pakkanen', '↑ nosti', 'Kylmä.']]],
            ['type' => 'heading', 'level' => 3, 'text' => 'Alaotsikko', 'anchor' => 'ala'],
            ['type' => 'table', 'style' => 'compare', 'caption' => 'Vertailu', 'headers' => ['Kuukausi', 'Pörssisähkö', 'Kiinteä 12 kk', 'Ero'], 'rows' => [
                ['Tammikuu', '412 € *15,1 c/kWh*', '268 €', '144 € kalliimpi'], ['**Vuosi**', '**1 690 €**', '**1 764 €**', '**74 € halvempi**'],
            ]],
            ['type' => 'heading', 'level' => 2, 'text' => 'Omakotitalo', 'anchor' => 'talo', 'home' => ['art' => 'home-house', 'kwh' => 18000]],
            ['type' => 'table', 'style' => 'plain', 'headers' => ['Kuukausi', 'c/kWh'], 'rows' => [['Tammikuu', '15,1'], ['Helmikuu', '–']]],
            ['type' => 'key_figures', 'title' => 'Luvut', 'items' => [['label' => 'Keskihinta', 'value' => '15,1 c/kWh', 'tone' => 'high', 'note' => 'Kylmä *kuukausi*']]],
            ['type' => 'definitions', 'items' => [['term' => 'Lasku', 'markdown' => 'Kerro kulutus.']]],
            ['type' => 'callout', 'style' => 'advice', 'title' => 'Valitse kiinteä.', 'markdown' => 'Perustelu.'],
            ['type' => 'callout', 'style' => 'warning', 'title' => 'Älä vaihda nyt.'],
            ['type' => 'interlude', 'art' => 'interlude-walk'],
            ['type' => 'links', 'title' => 'Lue myös', 'items' => [['label' => 'Sopimukset', 'href' => '/sahkosopimus'], ['label' => 'Luonnos', 'href' => "cms:{$draft}"]]],
        ]);

        $this->assertSame(['Lämmitys talvella'], $page->texts('//h1'));
        $this->assertSame(['Ensin vastaus, sitten hinta ja luonnos.'], $page->texts("//p[@class='vk-lr-dropcap vk-lr-lead']"));
        $this->assertSame([['#hinta', '1 Hinta'], ['#talo', '2 Omakotitalo']], array_map(
            fn (DOMElement $link) => [$link->getAttribute('href'), $page->text($link)],
            $page->all("//nav[@aria-label='Artikkelin sisältö']//a"),
        ));
        $this->assertSame(['Mistä hinta syntyy', 'Omakotitalo'], $page->texts("//article//section[contains(@class, 'vk-lr-section')]//h2"));
        $this->assertCount(1, $page->all("//article//h3[@id='ala']"));
        $this->assertSame(['Kylmä viikko maksaa.'], $page->texts('//article//blockquote//p'));
        $this->assertSame(['↓ laski'], $page->texts("//td[contains(@class, 'mr-effect--low')]"));
        $this->assertSame(['↑ nosti'], $page->texts("//td[contains(@class, 'mr-effect--high')]"));
        $this->assertSame(['412 €', '268 €', '1 690 €', '1 764 €'], $page->texts("//table[@class='mr-compare']//span[@class='mr-num']"));
        $this->assertSame(['144 € kalliimpi'], $page->texts("//td[contains(@class, 'mr-diff--high')]"));
        $this->assertSame(['Vuosi'], $page->texts("//tr[@class='mr-compare-total']/th"));
        $this->assertSame(['15,1', '–'], $page->texts("//table[@class='vk-lr-table']//td[@class='is-num']"));
        $this->assertSame(['15,1 c/kWh'], $page->texts("//span[contains(@class, 'mr-big text-price-high')]"));
        $this->assertSame(['Valitse kiinteä.'], $page->texts("//p[@class='mr-stance']"));
        $this->assertSame(['! Älä vaihda nyt.'], $page->texts("//h3[contains(@class, 'mr-case-title--warn')]"));
        // A link to a private content is only its text, in Markdown and in a link row.
        $this->assertSame([], $page->all("//a[contains(., 'uonnos')]"));
        $this->assertStringNotContainsString($draft, $page->html);
        // The last links come after the feedback question.
        $this->assertSame(['Lue myös'], $page->texts("//*[@data-page-feedback]/following::h2[@class='vk-lr-more-title']"));
        $this->assertCount(1, $page->all('//*[@data-page-action-strip]'));
    }

    public function test_comparison_steps_checklist_and_action_links(): void
    {
        $this->seedMarket();
        $column = fn (string $bucket, string $title) => ['bucket' => $bucket, 'title' => $title, 'text' => 'Kun **voit**.', 'items' => ['**Yöllä**: lataa', 'Kesällä']];
        $page = $this->publishedArticle([
            ['type' => 'heading', 'level' => 2, 'text' => 'Alku', 'anchor' => 'alku'],
            ['type' => 'comparison', 'anchor' => 'kenelle', 'toc_label' => 'Kenelle sopii', 'columns' => [$column('porssisahko', 'Kenelle pörssi?'), $column('kiintea', 'Kenelle kiinteä?')]],
            ['type' => 'heading', 'level' => 2, 'text' => 'Loppu', 'anchor' => 'loppu'],
            ['type' => 'steps', 'title' => 'Tiivistettynä', 'items' => [['live' => 'spot-market-summary'], ['title' => 'Vertaa.', 'text' => 'Katso [hinta](/spot-price).']]],
            ['type' => 'definitions', 'style' => 'rows', 'items' => [['term' => 'Kesto', 'markdown' => 'Valitse aika.']]],
            ['type' => 'links', 'style' => 'actions', 'items' => [['label' => 'Vertaa', 'href' => '/sahkosopimus']]],
        ]);

        $this->assertSame(['#alku', '#kenelle', '#loppu'], $page->values("//nav[@aria-label='Artikkelin sisältö']//a/@href"));
        $this->assertSame('Kenelle pörssi?', $page->text($page->all("//h2[@id='kenelle']")[0]));
        $this->assertSame(['Yöllä: lataa', 'Kesällä', 'Yöllä: lataa', 'Kesällä'], $page->texts("//*[@class='vk-lr-duo']//li"));
        // Their blocks stay in the section of the heading before them; a comparison is on its own.
        $last = "//section[@aria-labelledby='loppu']";
        $this->assertSame([], $page->all("//section[@aria-labelledby]//*[@class='vk-lr-duo']"));
        $summary = app(WidgetViews::class)->step('spot-market-summary');
        $this->assertStringContainsString('pienempi kuin kiinteiden', $summary['text']);
        $this->assertSame(["1 {$summary['title']} {$summary['text']}", '2 Vertaa. Katso hinta.'], $page->texts("{$last}//ol[@class='vk-lr-steps']/li"));
        $this->assertSame(['Kesto Valitse aika.'], $page->texts("{$last}//dl/div"));
        $this->assertSame(['Vertaa →'], $page->texts("{$last}//a[contains(@class, 'vk-action')]"));
        $this->assertSame('2026-12-23', $page->schemas()[0]['dateModified']);
    }

    public function test_the_page_states_itself_to_search_engines(): void
    {
        $parent = $this->category('sopimukset', 'Sopimukset');
        $child = $this->category('porssisahko', 'Pörssisähkö', $parent);
        $social = $this->cms('cms:media-upload', $this->asAgent(['file' => $this->png(1300, 700), 'title' => 'Jako', 'alt' => 'Kettu']))['id'];
        $page = $this->publishedArticle([['type' => 'prose', 'markdown' => 'Teksti.']], [
            'seo_title' => 'Lämmitys | Voltikka', 'seo_description' => 'Opas "talveen".', 'primary_category_id' => $child,
            'published_on' => '2026-12-01', 'reviewed_on' => '2026-12-20', 'social_image' => ['asset_id' => $social, 'alt' => 'Kettu ja mittari'],
        ], $path = '/artikkeli/sopimukset/porssisahko/lammitys-talvella');

        $url = config('app.url').$path;
        $this->assertSame(['Lämmitys | Voltikka'], $page->texts('//title'));
        $this->assertSame([$url], $page->values("//link[@rel='canonical']/@href"));
        $this->assertSame(['Opas "talveen".'], $page->values("//meta[@name='description']/@content"));
        $this->assertSame([], $page->values("//meta[@name='robots' and contains(@content, 'noindex')]/@content"));
        $this->assertSame([url("/media/{$social}/social.jpg")], $page->values("//meta[@property='og:image']/@content"));
        $this->assertSame(['Kettu ja mittari'], $page->values("//meta[@property='og:image:alt']/@content"));
        $this->assertSame(
            ['/', '/artikkeli', '/artikkeli/sopimukset', '/artikkeli/sopimukset/porssisahko'],
            $page->values("//nav[@aria-label='Breadcrumb']//a/@href"),
        );
        [$article] = $page->schemas();
        $this->assertSame(
            ['Article', 'Lämmitys talvella', '2026-12-01', '2026-12-20', $url, url("/media/{$social}/social.jpg")],
            [$article['@type'], $article['headline'], $article['datePublished'], $article['dateModified'], $article['mainEntityOfPage']['@id'], $article['image']],
        );
        $this->assertSame(['1.12.2026'], $page->texts("//dl[@class='vk-lr-dates']//dd"));
    }

    public function test_moving_a_chart_keeps_its_data_and_look(): void
    {
        $this->seedMarket();
        $widgets = ['contract-price-comparison', 'spot-seasonality', 'spot-win-rate', 'spot-volatility'];
        $blocks = fn (array $order) => [
            ['id' => 'alku', 'type' => 'prose', 'markdown' => 'Teksti.'],
            ...array_map(fn (string $widget) => ['id' => $widget, 'type' => 'widget', 'widget' => $widget], $order),
        ];
        $before = $this->publishedArticle($blocks($widgets));
        $id = DB::table('cms_contents')->value('id');
        $this->save($id, ['blocks' => $blocks(array_reverse($widgets))]);
        $this->publish($id);
        $after = $this->load(self::PATH);

        $headings = ['contract-price-comparison-heading', 'seasonality-heading', 'winrate-heading', 'volatility-heading'];
        $order = fn (LoadedPage $page) => array_values(array_intersect($page->values('//h2/@id'), $headings));
        $this->assertSame($headings, $order($before));
        $this->assertSame(array_reverse($headings), $order($after));
        foreach ($headings as $heading) {
            $chart = $before->section($heading);
            $this->assertStringContainsString('<tbody>', $chart, "{$heading} has data.");
            $this->assertSame($chart, $after->section($heading));
        }
        $this->assertNotSame([], $before->chartScripts());
        $this->assertSame($before->chartScripts(), $after->chartScripts());
    }

    public function test_every_widget_renders_with_the_heading_ids_that_the_schema_reserves(): void
    {
        $this->seedMarket();
        foreach (array_keys(Widgets::BLOCK) as $widget) {
            $page = new LoadedPage('<main>'.app(WidgetViews::class)->render($widget).'</main>');
            $reserved = Widgets::anchors([['widget' => $widget]]);
            foreach ($page->values('//h2/@id | //h3/@id | //section/@id') as $id) {
                $this->assertContains($id, $reserved, "The widget {$widget} uses the id {$id}.");
            }
            $entry = app(WidgetViews::class)->tocEntry($widget);
            if ($entry !== null) {
                $this->assertCount(1, $page->all("//*[@id='{$entry[0]}']"), "The section list entry of {$widget}.");
            }
        }
        foreach (array_keys(Widgets::LEAD) as $widget) {
            $this->assertNotSame('', app(WidgetViews::class)->lead($widget));
        }
        foreach (array_keys(Widgets::STEP) as $widget) {
            $this->assertNotContains('', app(WidgetViews::class)->step($widget));
        }
    }

    public function test_many_widgets_of_one_guide_read_the_market_data_once(): void
    {
        $this->seedMarket();
        $fixedTerm = array_values(array_filter(array_keys(Widgets::BLOCK), fn (string $widget) => str_starts_with($widget, 'fixed-term-')));
        $queries = function (array $widgets, string $slug): int {
            $id = $this->create('article', $this->article(['slug' => $slug, 'blocks' => array_map(
                fn (string $widget) => ['id' => $widget, 'type' => 'widget', 'widget' => $widget],
                $widgets,
            )]));
            $this->publish($id);
            Cache::flush();
            $this->app->forgetScopedInstances();
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->get("/artikkeli/{$slug}")->assertOk();

            return count(array_filter(DB::getQueryLog(), fn (array $query) => str_contains($query['query'], 'contract_price_daily_statistics')));
        };

        $one = $queries([$fixedTerm[0]], 'yksi');
        $this->assertGreaterThan(0, $one);
        $this->assertSame($one, $queries($fixedTerm, 'kaikki'));
    }

    /** Another widget of the same guide can have newer data, which this page does not show. */
    public function test_the_market_date_is_the_date_of_the_figures_on_the_page(): void
    {
        $this->seedMarket();
        DB::table('contract_price_daily_statistics')->where(['stat_date' => '2026-12-21', 'metric_key' => 'annual_cost'])->delete();
        $row = (array) DB::table('contract_price_daily_statistics')->where(['stat_date' => '2026-12-21', 'segment_key' => 'fixed_term_12', 'metric_key' => 'energy_price'])->first();
        DB::table('contract_price_daily_statistics')->insert(['id' => null, 'segment_key' => 'fixed_term_6'] + $row);
        $dates = function (string ...$widgets): array {
            $page = $this->publishedArticle(
                array_map(fn (string $widget) => ['type' => 'widget', 'widget' => $widget], $widgets),
                ['slug' => $slug = implode('-', $widgets)],
                "/artikkeli/{$slug}",
            );

            return [$page->schemas()[0]['temporalCoverage'] ?? null, $page->texts("//dl[@class='vk-lr-dates']//dd")[0] ?? null];
        };

        foreach (['verdict', 'annual', 'risk', 'vs-spot', 'vs-open-ended', 'vs-reset', 'vs-quarterly', 'vs-hybrid'] as $widget) {
            $this->assertSame(['2026-12-14', '14.12.2026'], $dates("fixed-term-{$widget}"), $widget);
        }
        $this->assertSame(['2026-12-21', '21.12.2026'], $dates('fixed-term-current'));
        $this->assertSame(['2026-12-21', '21.12.2026'], $dates('fixed-term-history'));
        $this->assertSame(['2026-12-21', '21.12.2026'], $dates('fixed-term-annual', 'fixed-term-current'));
        // There is no stored forecast, so the page has no date to state.
        $this->assertSame([null, null], $dates('fixed-term-forecast'));
    }

    public function test_the_poster_of_a_video_has_the_size_and_the_addresses_of_its_files(): void
    {
        foreach ([[700, 394, ['700']], [1280, 720, ['1280', '960']]] as [$width, $height, $variants]) {
            $asset = $this->cms('cms:media-upload', $this->asAgent(['file' => $this->png($width, $height), 'title' => "Kansi {$width}", 'alt' => 'Kettu']))['id'];
            $page = $this->publishedArticle([
                ['type' => 'video', 'youtube_id' => 'IGBJ1NcPGkI', 'title' => 'Video', 'uploaded_on' => '2026-12-07', 'duration' => 'PT3M', 'duration_label' => '3:00', 'poster_asset_id' => $asset, 'caption' => 'Video.'],
            ], ['slug' => "video-{$width}"], "/artikkeli/video-{$width}");

            $poster = '//a[contains(@class, "mr-video-poster")]//img';
            $this->assertSame([(string) $width, (string) $height], [...$page->values("{$poster}/@width"), ...$page->values("{$poster}/@height")]);
            $srcset = implode(', ', array_map(fn (string $size) => "/media/{$asset}/{$size}.webp {$size}w", $variants));
            $this->assertSame(count($variants) > 1 ? [$srcset] : [], array_map(
                fn (string $value) => str_replace(url('/'), '', $value), $page->values("{$poster}/@srcset"),
            ));

            // The home page shows the same facts for a review.
            $video = RenderContext::forPublic()->video(['poster_asset_id' => $asset, 'youtube_id' => 'IGBJ1NcPGkI', 'title' => 'Video', 'duration_label' => '3:00']);
            $home = new LoadedPage((string) $this->blade('<x-market-review.home-feature :review="$review" />', ['review' => ['label' => 'joulukuu 2026', 'title' => 'Joulukuu', 'teaser' => 'Hinta.', 'video' => $video]]));
            $this->assertSame([[(string) $width], [(string) $height]], [$home->values('//img/@width'), $home->values('//img/@height')]);
            $this->assertSame($page->values("{$poster}/@srcset"), $home->values('//img/@srcset'));
        }
    }

    public function test_unsafe_content_is_refused_and_stored_unsafe_content_is_escaped(): void
    {
        $unsafe = '<script>alert(1)</script> <img src=x onerror=alert(2)> [linkki](javascript:alert(3))';
        $error = $this->cmsError('cms:save', $this->asAgent(['type' => 'article', 'document' => $this->article(
            ['blocks' => [['id' => 'a', 'type' => 'prose', 'markdown' => $unsafe]]],
        )]));
        $this->assertSame(['blocks[0].markdown'], array_keys($error['fields']));

        // A plain text field takes any character and shows it literally.
        $page = $this->publishedArticle([
            ['type' => 'prose', 'markdown' => 'Alku.'],
            ['type' => 'heading', 'level' => 2, 'text' => 'Otsikko <script>alert(4)</script>', 'anchor' => 'a'],
            ['type' => 'callout', 'style' => 'note', 'title' => '" onmouseover="alert(5)'],
        ], ['title' => '</title><script>alert(6)</script>']);
        $this->assertNoScript($page);
        $this->assertSame(['</title><script>alert(6)</script>'], $page->texts('//h1'));

        // A document that a check of today refuses can be in the database from before that check.
        $row = DB::table('cms_revisions')->first();
        $document = json_decode($row->document, true);
        $document['blocks'][0]['markdown'] = $unsafe;
        $document['blocks'][] = ['id' => 'l', 'type' => 'links', 'title' => 'Linkit', 'items' => [['label' => 'Paha', 'href' => 'javascript:alert(7)']]];
        DB::table('cms_revisions')->where('id', $row->id)->update(['document' => json_encode($document)]);
        $page = $this->load(self::PATH);
        $this->assertStringContainsString('Paha', $page->html);
        $this->assertNoScript($page);
    }

    public function test_listings_show_text_date_and_picture_and_an_empty_topic_says_so(): void
    {
        $topic = $this->category('talvi', 'Talvi');
        $this->category('tyhja', 'Tyhjä');
        $image = $this->cms('cms:media-upload', $this->asAgent(['file' => $this->png(1300, 700), 'title' => 'Kuva', 'alt' => 'Kettu']))['id'];
        $this->publishedArticle([['type' => 'image', 'asset_id' => $image]], [
            'primary_category_id' => $topic, 'published_on' => '2026-12-01', 'social_image' => ['asset_id' => $image, 'alt' => 'Kettu'],
        ], '/artikkeli/talvi/lammitys-talvella');

        $page = $this->load('/artikkeli/talvi');
        $row = $page->text($page->all("//ul[@data-list='articles']/li")[0]);
        $this->assertStringContainsString('Lämmitys talvella Miten lämmität halvalla. Julkaistu 1.12.2026', $row);
        $this->assertCount(1, $page->all("//ul[@data-list='articles']//img"));
        $this->assertStringContainsString('Tässä aiheessa ei ole vielä artikkeleita.', $page->text($this->load('/artikkeli/tyhja')->all('//main')[0]));
        $this->assertSame(['Artikkelit'], $this->load('/artikkeli')->texts('//h1'));
    }

    private function assertNoScript(LoadedPage $page): void
    {
        $this->assertStringNotContainsString('<script>alert', $page->html);
        $this->assertStringNotContainsString('</title><script', $page->html);
        $this->assertSame([], $page->all('//@onerror | //@onmouseover | //a[starts-with(@href, "javascript:")]'));
        $this->assertSame([], array_filter($page->texts('//script'), fn (string $script) => str_starts_with($script, 'alert(')));
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  array<string, mixed>  $document
     */
    private function publishedArticle(array $blocks, array $document = [], string $path = self::PATH): LoadedPage
    {
        foreach ($blocks as $index => $block) {
            $blocks[$index] += ['id' => "b{$index}"];
        }
        $this->publish($this->create('article', $this->article(['blocks' => $blocks] + $document)));

        return $this->load($path);
    }

    private function category(string $slug, string $title, ?string $parent = null): string
    {
        $id = $this->create('category', array_filter(['title' => $title, 'slug' => $slug, 'parent_id' => $parent, 'seo_title' => $title, 'seo_description' => $title]) + ['blocks' => []]);
        $this->publish($id);

        return $id;
    }

    private function load(string $path): LoadedPage
    {
        $this->app->forgetScopedInstances();

        return new LoadedPage($this->get($path)->assertOk()->getContent());
    }

    private function png(int $width, int $height): string
    {
        ob_start();
        imagepng(imagecreatetruecolor($width, $height));

        return base64_encode((string) ob_get_clean());
    }

    private function seedMarket(): void
    {
        foreach (['2026-12-14', '2026-12-21'] as $week => $date) {
            foreach (['spot' => 700, 'fixed_term_12' => 800, 'fixed_term_24' => 850, 'open_ended' => 900, 'hybrid' => 950] as $segment => $value) {
                $row = ['stat_date' => $date, 'segment_key' => $segment, 'pricing_basis' => 'canonical_calculation', 'contract_count' => 20, 'created_at' => now(), 'updated_at' => now()];
                $all = fn (float $level) => array_fill_keys(['min_value', 'p20_value', 'avg_value', 'median_value', 'p80_value', 'max_value'], $level);
                DB::table('contract_price_daily_statistics')->insert([
                    $row + ['metric_key' => 'annual_cost', 'method_version' => 'annual_cost_legacy_v1', 'consumption_kwh' => 5000] + $all($value + $week * 10),
                    $row + ['metric_key' => 'energy_price', 'method_version' => 'unit_statistics_v1', 'consumption_kwh' => null] + $all($value / 100),
                ]);
            }
        }
        foreach (['2026-11-01' => 4.5, '2026-12-01' => 9.5] as $start => $price) {
            DB::table('spot_price_averages')->insert([
                'region' => 'FI', 'period_type' => 'monthly', 'period_start' => $start, 'period_end' => Carbon::parse($start)->endOfMonth()->toDateString(), 'hours_count' => 720,
                ...array_fill_keys(['avg_price_without_tax', 'day_avg_without_tax', 'night_avg_without_tax'], $price / 1.255),
                ...array_fill_keys(['avg_price_with_tax', 'day_avg_with_tax', 'night_avg_with_tax'], $price),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        foreach (['2026-12-14 00:00:00' => -2.0, '2026-12-14 01:00:00' => 5.0, '2026-12-21 00:00:00' => 20.0] as $time => $price) {
            DB::table('spot_prices_hour')->insert([
                'region' => 'FI', 'timestamp' => Carbon::parse($time, 'UTC')->timestamp, 'utc_datetime' => $time, 'price_without_tax' => $price, 'vat_rate' => 0.255,
            ]);
        }
    }
}
