<?php

namespace Tests\Feature\Cms;

use App\Models\Cms\CmsContent;
use App\Services\Cms\CmsException;
use App\Services\Cms\ContentRepository;
use App\Services\Cms\Documents\DocumentSchema;
use App\Services\Cms\Documents\DocumentValidator;
use App\Services\Cms\Documents\Widgets;
use App\Services\Cms\References\ContentReferenceChecker;
use App\Services\Cms\References\ReferenceChecker;
use App\Services\Cms\References\ReferenceCheckers;
use App\Support\Season;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RunsCmsCommands;
use Tests\TestCase;

class CmsDocumentValidationTest extends TestCase
{
    use RefreshDatabase;
    use RunsCmsCommands;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cms.bundled_path' => base_path('tests/Fixtures/cms-bundled')]);
    }

    public function test_every_block_type_is_accepted_in_its_document_types_and_refused_elsewhere(): void
    {
        $this->acceptAssetsAndBundles();
        $blocks = self::validBlocks();
        $this->assertSame(array_keys(DocumentSchema::blocks()), array_keys($blocks), 'Each block type needs an example here.');
        $refused = [
            CmsContent::TYPE_ARTICLE => ['review_figure'],
            CmsContent::TYPE_CATEGORY => ['widget', 'review_figure'],
            CmsContent::TYPE_REVIEW => ['widget'],
        ];

        foreach ($refused as $type => $refusedTypes) {
            $allowed = array_values(array_diff_key($blocks, array_flip($refusedTypes)));
            $document = [...$this->documentOf($type), 'blocks' => $allowed];
            $this->assertEquals($allowed, app(DocumentValidator::class)->validate($type, $document)['blocks']);
            foreach ($refusedTypes as $refusedType) {
                $errors = $this->errors([...$document, 'blocks' => [$blocks[$refusedType]]], $type);
                $this->assertSame(['blocks[0].type'], array_keys($errors));
            }
        }
    }

    /** @return array<string, array{array<string, mixed>, string}> block overrides (with type), and the field path of the error */
    public static function invalidBlocks(): array
    {
        return [
            'unknown type' => [['type' => 'script'], 'blocks[1].type'],
            'unknown field' => [['type' => 'prose', 'class' => 'x'], 'blocks[1].class'],
            'missing field' => [['type' => 'prose', 'markdown' => null], 'blocks[1].markdown'],
            'blank text' => [['type' => 'prose', 'markdown' => " \u{00A0}\n"], 'blocks[1].markdown'],
            'wrong type of value' => [['type' => 'heading', 'level' => '2'], 'blocks[1].level'],
            'text with a line break' => [['type' => 'heading', 'text' => "a\nb"], 'blocks[1].text'],
            'control character' => [['type' => 'heading', 'text' => "a\x07b"], 'blocks[1].text'],
            'reserved anchor' => [['type' => 'heading', 'anchor' => 'video'], 'blocks[1].anchor'],
            'nested object' => [['type' => 'heading', 'home' => ['art' => 'x', 'kwh' => 5000]], 'blocks[1].home.art'],
            'short row' => [['type' => 'table', 'rows' => [['a', 'b'], ['a']]], 'blocks[1].rows[1]'],
            'price column in the place of the row names' => [['type' => 'table', 'style' => 'compare', 'headers' => ['Pörssisähkö', 'Kiinteä'], 'rows' => [['a', 'b']]], 'blocks[1].headers[0]'],
            'html in a cell' => [['type' => 'table', 'rows' => [['a', '<b>b</b>']]], 'blocks[1].rows[0][1]'],
            'unsafe link in prose' => [['type' => 'prose', 'markdown' => '[x](javascript:alert(1))'], 'blocks[1].markdown'],
            'unsafe link in a list' => [['type' => 'links', 'items' => [['label' => 'x', 'href' => 'data:x']]], 'blocks[1].items[0].href'],
            'unsafe link in a definition' => [['type' => 'definitions', 'items' => [['term' => 'x', 'markdown' => '[x](//evil.example)']]], 'blocks[1].items[0].markdown'],
            'managed link without target' => [['type' => 'prose', 'markdown' => '[x](cms:missing)'], 'blocks[1].markdown'],
            'youtube url instead of id' => [['type' => 'video', 'youtube_id' => 'https://youtu.be/x'], 'blocks[1].youtube_id'],
            'impossible date' => [['type' => 'video', 'uploaded_on' => '2026-02-30'], 'blocks[1].uploaded_on'],
            'input for a widget' => [['type' => 'widget', 'kwh' => 5000], 'blocks[1].kwh'],
            'recording with a clock time' => [['type' => 'lyrics', 'recording' => ['name' => 'x', 'duration' => '3:25', 'published_on' => '2026-12-07']], 'blocks[1].recording.duration'],
            'recording without a date' => [['type' => 'lyrics', 'recording' => ['name' => 'x', 'duration' => 'PT3M']], 'blocks[1].recording.published_on'],
            'comparison of one column' => [['type' => 'comparison', 'columns' => [self::column('kiintea')]], 'blocks[1].columns'],
            'comparison of an unknown pricing category' => [['type' => 'comparison', 'columns' => [self::column('kiintea'), self::column('muu')]], 'blocks[1].columns[1].bucket'],
            'step without a text' => [['type' => 'steps', 'items' => [['title' => 'Vertaa.']]], 'blocks[1].items[0].text'],
            'live step with its own title' => [['type' => 'steps', 'items' => [['live' => 'spot-market-summary', 'title' => 'x']]], 'blocks[1].items[0].title'],
            'unknown live step' => [['type' => 'steps', 'items' => [['live' => 'x']]], 'blocks[1].items[0].live'],
            'link row without a title' => [['type' => 'links', 'title' => null], 'blocks[1].title'],
            'action links with a title' => [['type' => 'links', 'style' => 'actions'], 'blocks[1].title'],
            'list as an object' => [['type' => 'lyrics', 'stanzas' => ['label' => 'x']], 'blocks[1].stanzas'],
        ];
    }

    /** @param  array<string, mixed>  $overrides */
    #[DataProvider('invalidBlocks')]
    public function test_an_invalid_block_is_refused_with_its_field_path(array $overrides, string $path): void
    {
        $this->acceptAssetsAndBundles();
        $block = $overrides + (self::validBlocks()[$overrides['type']] ?? ['id' => 'x']);
        $document = $this->article(['blocks' => [['id' => 'first', 'type' => 'prose', 'markdown' => 'x'], $block]]);

        $this->assertSame([$path], array_keys($this->errors($document)));
    }

    public function test_ids_anchors_widgets_and_figures_are_unique_in_a_document(): void
    {
        $blocks = self::validBlocks();
        $twice = fn (string $type) => [$blocks[$type], ['id' => 'other'] + $blocks[$type]];

        $this->assertSame(['blocks[1].id'], array_keys($this->errors($this->article(['blocks' => [$blocks['prose'], $blocks['prose']]]))));
        $this->assertSame(['blocks[1].anchor'], array_keys($this->errors($this->article(['blocks' => $twice('heading')]))));
        $comparison = ['anchor' => 'pientalo'] + $blocks['comparison'];
        $this->assertSame(['blocks[1].anchor'], array_keys($this->errors($this->article(['blocks' => [$blocks['heading'], $comparison]]))));
        $this->assertSame(['blocks[1].widget'], array_keys($this->errors($this->article(['blocks' => $twice('widget')]))));
        // A widget brings its own heading ids, also when it comes after the heading block.
        $taken = ['anchor' => 'seasonality-heading'] + $blocks['heading'];
        $this->assertSame(['blocks[0].anchor'], array_keys($this->errors($this->article(['blocks' => [$taken, $blocks['widget']]]))));
        $this->assertSame([], $this->errors($this->article(['blocks' => [$taken]])));
        $review = [...$this->documentOf(CmsContent::TYPE_REVIEW), 'blocks' => $twice('review_figure')];
        $this->assertSame(['blocks[1].number'], array_keys($this->errors($review, CmsContent::TYPE_REVIEW)));
    }

    public function test_only_an_article_takes_a_live_step(): void
    {
        $blocks = [['id' => 'a', 'type' => 'steps', 'items' => [['live' => 'spot-market-summary']]]];

        $this->assertSame([], $this->errors($this->article(['blocks' => $blocks])));
        foreach ([CmsContent::TYPE_CATEGORY, CmsContent::TYPE_REVIEW] as $type) {
            $this->assertSame(['blocks[0].items[0].live'], array_keys($this->errors([...$this->documentOf($type), 'blocks' => $blocks], $type)));
        }
    }

    public function test_references_must_exist_and_have_the_right_type(): void
    {
        $category = $this->cms('cms:save', $this->asAgent(['type' => 'category', 'document' => $this->documentOf(CmsContent::TYPE_CATEGORY)]))['id'];
        $linked = [['id' => 'a', 'type' => 'prose', 'markdown' => "[x](cms:{$category}) [y](cms:article-guide)"]];

        $this->assertSame([], $this->errors($this->article(['primary_category_id' => $category, 'blocks' => $linked])));
        $this->assertSame(
            ['primary_category_id', 'secondary_category_ids[0]'],
            array_keys($this->errors($this->article(['primary_category_id' => 'article-guide', 'secondary_category_ids' => ['missing']]))),
        );
        $this->assertSame(['secondary_category_ids[0]'], array_keys($this->errors(
            $this->article(['primary_category_id' => $category, 'secondary_category_ids' => [$category]]),
        )));
        $featured = fn (array $ids) => $this->errors(
            [...$this->documentOf(CmsContent::TYPE_CATEGORY), 'featured_article_ids' => $ids], CmsContent::TYPE_CATEGORY,
        );
        $this->assertSame([], $featured(['article-guide']));
        $this->assertSame(['featured_article_ids[0]', 'featured_article_ids[1]'], array_keys($featured([$category, 'missing'])));
        $this->assertSame(['featured_article_ids[1]'], array_keys($featured(['article-guide', 'article-guide'])));
    }

    public function test_an_unknown_reference_is_refused(): void
    {
        $image = self::validBlocks()['image'];
        $article = $this->article(['social_image' => ['asset_id' => 'asset-1', 'alt' => 'x'], 'blocks' => [$image]]);
        $review = [...$this->documentOf(CmsContent::TYPE_REVIEW), 'bundle_id' => 'bundle-1'];

        $this->assertSame(['social_image.asset_id', 'blocks[0].asset_id'], array_keys($this->errors($article)));
        $this->assertSame(['bundle_id'], array_keys($this->errors($review, CmsContent::TYPE_REVIEW)));
        // No lead widget has a component yet.
        $this->assertSame(['lead_widget'], array_keys($this->errors($this->article(['lead_widget' => 'market-conclusion']))));
    }

    public function test_a_document_over_the_size_limit_is_refused(): void
    {
        $blocks = array_map(
            fn (int $i) => ['id' => "b{$i}", 'type' => 'prose', 'markdown' => str_repeat('ä', 50_000)],
            range(1, 6),
        );

        $this->assertSame([], $this->errors($this->article(['blocks' => array_slice($blocks, 0, 5)])));
        $error = $this->cmsError('cms:save', $this->asAgent(['type' => 'article', 'document' => $this->article(['blocks' => $blocks])]));
        $this->assertSame('validation_failed', $error['code']);
        $this->assertStringContainsString((string) DocumentSchema::MAX_BYTES, $error['message']);
        $this->assertSame(0, CmsContent::query()->count());
    }

    public function test_the_stored_form_has_schema_order_and_no_optional_nulls(): void
    {
        $document = app(DocumentValidator::class)->validate(CmsContent::TYPE_ARTICLE, array_reverse($this->article(['kicker' => null]), true));

        $this->assertSame(
            ['title', 'lead', 'slug', 'seo_title', 'seo_description', 'secondary_category_ids', 'blocks'],
            array_keys($document),
        );
    }

    public function test_the_schema_command_prints_what_the_validator_uses(): void
    {
        $schema = $this->cms('cms:schema');

        $this->assertSame(array_keys(DocumentSchema::blocks()), array_keys($schema['blocks']));
        foreach ($schema['blocks'] as $type => $fields) {
            $this->assertSame(['id', 'type'], array_slice(array_keys($fields), 0, 2));
            $this->assertSame(['type' => 'enum', 'required' => true, 'values' => [$type]], $fields['type']);
        }
        foreach ($schema['commands'] as $name => $command) {
            $authority = $command['request']['authority'] ?? null;
            $this->assertSame($command['access'] === 'publish', $authority !== null, $name);
            $this->assertSame($command['access'] === 'write', str_starts_with($command['stores'], 'Only with the option --apply.'), $name);
            if ($authority !== null) {
                $this->assertSame(['enum', true, ['publish']], [$authority['type'], $authority['required'], $authority['values']], $name);
            }
        }
        $this->assertSame(CmsContent::TYPES, array_keys($schema['types']));
        $this->assertSame(array_keys(Widgets::BLOCK), array_keys($schema['widgets']));
        $this->assertSame(array_keys(Widgets::STEP), array_keys($schema['live_steps']));
        // These show annual costs, but not their consumption and date.
        foreach (['spot-market-conclusion', 'fixed-term-verdict', 'fixed-term-annual', 'fixed-term-risk', 'fixed-term-vs-spot'] as $widget) {
            $this->assertStringContainsString('must state the consumption (5,000 kWh a year) and the date', $schema['widgets'][$widget], $widget);
        }
        $this->assertSame(['type' => 'integer', 'required' => true, 'min' => 2, 'max' => 3], $schema['blocks']['heading']['level']);
        $this->assertSame('inline_markdown', $schema['blocks']['table']['rows']['items']['items']['type']);
        $this->assertSame(DocumentSchema::MAX_BYTES, $schema['limits']['document_bytes']);
        $this->assertContains('cms:restore', array_keys($schema['commands']));
    }

    public function test_every_offered_picture_exists(): void
    {
        foreach ([...DocumentSchema::HOME_ART, ...DocumentSchema::INTERLUDE_ART] as $art) {
            $this->assertFileExists(public_path(ltrim((string) parse_url(Season::art($art), PHP_URL_PATH), '/')));
        }
    }

    /** @return array<string, mixed> */
    private static function column(string $bucket): array
    {
        return ['bucket' => $bucket, 'title' => 'Kenelle?', 'text' => 'Kun **voit** siirtää.', 'items' => ['**Lämpöpumppu**: lämmitä yöllä']];
    }

    /** @return array<string, array<string, mixed>> one valid block of each type */
    private static function validBlocks(): array
    {
        $blocks = [
            'prose' => ['markdown' => "Kappale, **lihavointi** ja [linkki](/spot-price).\n\n- kohta"],
            'heading' => ['level' => 2, 'text' => 'Sähkölämmitteinen pientalo', 'anchor' => 'pientalo', 'toc_label' => 'Pientalo', 'home' => ['art' => 'home-house', 'kwh' => 11100]],
            'table' => ['caption' => 'Kulut', 'headers' => ['', 'Pörssisähkö'], 'rows' => [['**Talvi**', '991 €'], ['Kesä', '']], 'style' => 'compare'],
            'image' => ['asset_id' => 'asset-1', 'alt' => 'Kettu', 'caption' => 'Kuva: [Voltikka](/tietoa)', 'decorative' => false],
            'video' => ['youtube_id' => 'IGBJ1NcPGkI', 'title' => 'Vartti kerrallaan', 'uploaded_on' => '2026-12-07', 'duration' => 'PT3M30S', 'duration_label' => '3:30', 'poster_asset_id' => 'asset-1', 'caption' => 'Musiikkivideo.', 'player_label' => 'Vartti kerrallaan'],
            'lyrics' => ['stanzas' => [['label' => 'Säkeistö 1', 'lines' => ['Mä nään sun käyrässä piikin taas,']]], 'recording' => ['name' => 'Vartti kerrallaan', 'duration' => 'PT3M25S', 'published_on' => '2026-12-07']],
            'callout' => ['style' => 'stance', 'title' => 'Talvesta tulee kallis.', 'markdown' => 'Hintasi nousee.'],
            'definitions' => ['items' => [['term' => '”Futuurit kuiskaa jotain”', 'markdown' => 'Futuureilla käydään kauppaa.']]],
            'key_figures' => ['title' => 'Tärkeimmät luvut', 'items' => [['label' => 'Keskihinta', 'value' => '10,33 c/kWh', 'note' => '+117 %', 'tone' => 'high']]],
            'comparison' => ['columns' => [self::column('porssisahko'), self::column('kiintea')], 'anchor' => 'kenelle', 'toc_label' => 'Kenelle'],
            'steps' => ['title' => 'Tiivistettynä', 'items' => [['title' => 'Vertaa.', 'text' => 'Katso [hinta](/spot-price).']]],
            'links' => ['title' => 'Lue lisää', 'items' => [['label' => 'Opas', 'href' => 'cms:article-guide'], ['label' => 'Hinta', 'href' => '/spot-price']]],
            'interlude' => ['art' => 'interlude-walk'],
            'widget' => ['widget' => 'spot-seasonality'],
            'review_figure' => ['number' => 1, 'caption' => 'Arvioitu energia.', 'alt' => 'Talvi on kallein.'],
        ];

        return array_combine(array_keys($blocks), array_map(
            fn (string $type, array $fields) => ['id' => str_replace('_', '-', $type), 'type' => $type, ...$fields],
            array_keys($blocks),
            $blocks,
        ));
    }

    /** @return array<string, mixed> */
    private function documentOf(string $type): array
    {
        return match ($type) {
            CmsContent::TYPE_ARTICLE => $this->article(),
            CmsContent::TYPE_CATEGORY => ['title' => 'Asuminen', 'slug' => 'asuminen', 'seo_title' => 'Asuminen', 'seo_description' => 'Asumisen sähkö.'],
            CmsContent::TYPE_REVIEW => [
                'month' => '2026-12', 'title' => 'Joulukuu', 'lead' => 'Lyhyesti.', 'seo_description' => 'Katsaus.', 'teaser' => 'Miksi.',
                'published_on' => '2027-01-07', 'corrections' => [['date' => '2027-01-08', 'text' => 'Korjattu **luku**.']],
            ],
        };
    }

    /** @return array<string, string> */
    private function errors(mixed $document, string $type = CmsContent::TYPE_ARTICLE): array
    {
        try {
            app(DocumentValidator::class)->validate($type, $document);
        } catch (CmsException $exception) {
            return $exception->fields;
        }

        return [];
    }

    /** The media and review checkers have their own tests; here they accept every id. */
    private function acceptAssetsAndBundles(): void
    {
        $this->app->bind(ReferenceCheckers::class, fn ($app) => new ReferenceCheckers([
            new ContentReferenceChecker($app->make(ContentRepository::class)),
            new class implements ReferenceChecker
            {
                public function kinds(): array
                {
                    return ['asset', 'review_bundle'];
                }

                public function problem(string $kind, string $id): ?string
                {
                    return null;
                }
            },
        ]));
    }

    /** The panel sends the line breaks of a browser and an agent can send those of its editor. */
    public function test_windows_line_breaks_become_line_feeds_in_markdown_only(): void
    {
        $blocks = fn (string $text) => [['id' => 'a', 'type' => 'prose', 'markdown' => $text]];
        $stored = fn (string $text) => app(DocumentValidator::class)
            ->validate(CmsContent::TYPE_ARTICLE, $this->article(['blocks' => $blocks($text)]))['blocks'][0]['markdown'];

        $this->assertSame("Yksi.\n\n- kaksi\n- kolme\n", $stored("Yksi.\r\n\r\n- kaksi\r\n- kolme\r\n"));
        $this->assertSame(['blocks[0].markdown'], array_keys($this->errors($this->article(['blocks' => $blocks("Yksi.\rKaksi.")]))));
        $this->assertSame(['title'], array_keys($this->errors($this->article(['title' => "Yksi\r\nkaksi"]))));
    }
}
