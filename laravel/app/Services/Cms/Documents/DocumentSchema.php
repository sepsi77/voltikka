<?php

namespace App\Services\Cms\Documents;

use App\Models\Cms\CmsContent;
use App\Services\ContractCard\Enums\PricingBucket;

/**
 * The one definition of every document type and block type. DocumentValidator checks documents
 * against it and cms:schema prints it.
 */
final class DocumentSchema
{
    /** Limit of one encoded document. The column holds more; a longer document is refused, never cut. */
    public const MAX_BYTES = 512 * 1024;

    public const MAX_BLOCKS = 300;

    /** Seasonal art names (App\Support\Season::art()). */
    public const HOME_ART = ['home-house', 'home-rowhouse', 'home-apartment', 'home-studio'];

    public const INTERLUDE_ART = ['interlude-walk', 'interlude-kyykka', 'interlude-icefishing', 'interlude-seaswim', 'interlude-skitrip'];

    /** Rules between fields. DocumentValidator enforces them; cms:schema prints them. */
    public const RULES = [
        'A document is a complete snapshot: a save replaces every field. Unknown fields are refused.',
        'null and a missing key mean the same for an optional field. A missing optional list is stored as [].',
        'Block ids are unique in the document. Keep the id of a block when you move or edit it: compare and errors use it.',
        'Error paths count from 0: blocks[3].rows[1] is the second row of the fourth block.',
        'Heading anchors are unique in the document. Every video block and widget reserves the ids of its own section and headings; "video" is always reserved.',
        'The home picture of a heading needs level 2.',
        'duration and duration_label of a video are the same length of time.',
        'Each widget and each review figure number appears at most once in a document.',
        'Every table row has as many cells as there are headers.',
        'A links block has a title, except with style "actions", which takes none.',
        'A step has a title and a text, or only a live id. Live steps are for articles only.',
        'Secondary categories are unique and do not contain the primary category.',
    ];

    /** @return array<string, Field> */
    public static function fields(string $type): array
    {
        return match ($type) {
            CmsContent::TYPE_ARTICLE => self::article(),
            CmsContent::TYPE_CATEGORY => self::category(),
            CmsContent::TYPE_REVIEW => self::review(),
        };
    }

    /** @return array<string, Field> */
    private static function article(): array
    {
        return [
            'title' => Field::text(160),
            'lead' => Field::text(800),
            'lead_widget' => Field::enum(array_keys(Widgets::LEAD))->optional(),
            'kicker' => Field::text(80)->optional(),
            'breadcrumb' => Field::text(80)->optional()->note('Shorter title for the breadcrumb.'),
            'slug' => Field::slug(),
            'seo_title' => Field::text(120)->note('The whole <title>, exactly as written.'),
            'seo_description' => Field::text(320),
            'social_image' => Field::object([
                'asset_id' => Field::reference('social_asset')->note('An asset with a "social" variant.'),
                'alt' => Field::text(300),
            ])->optional(),
            'published_on' => Field::date()->optional(),
            'reviewed_on' => Field::date()->optional(),
            'primary_category_id' => Field::reference('category')->optional()
                ->note('Decides the URL, or /artikkeli/{slug} without it. An article with a fixed_path (see cms:show) keeps that URL and is only listed in the category.'),
            'secondary_category_ids' => Field::list(Field::reference('category'), 20)->optional(),
            'blocks' => Field::blocks(self::blockTypes(except: ['review_figure']), self::MAX_BLOCKS),
        ];
    }

    /** @return array<string, Field> */
    private static function category(): array
    {
        return [
            'title' => Field::text(160),
            'slug' => Field::slug(),
            'parent_id' => Field::reference('category')->optional(),
            'seo_title' => Field::text(120)->note('The whole <title>, exactly as written.'),
            'seo_description' => Field::text(320)->note('Also the text under the category in listings.'),
            'featured_article_ids' => Field::list(Field::reference('article'), 20)->optional(),
            'blocks' => Field::blocks(self::blockTypes(except: ['widget', 'review_figure']), self::MAX_BLOCKS)
                ->note('The introduction. A first prose block gives its first paragraph to the hero.'),
        ];
    }

    /** @return array<string, Field> */
    private static function review(): array
    {
        return [
            'month' => Field::month(),
            'title' => Field::text(160),
            'lead' => Field::text(800),
            'seo_description' => Field::text(320),
            'teaser' => Field::text(200),
            'published_on' => Field::date(),
            'next_on' => Field::date()->optional(),
            'bundle_id' => Field::reference('review_bundle')->optional()
                ->note('The data of the figures and the CSV, from cms:review-import. Must be of the month of the review. A draft can be saved without it, a publication needs it.'),
            'corrections' => Field::list(Field::object([
                'date' => Field::date(),
                'text' => Field::inline(1000),
            ]), 50)->optional()
                ->note('Dated notes that the page shows. Append only: the list starts with the notes of the last publication, unchanged. '
                    .'Other data than the last published data needs at least one new note.'),
            // A published edition is frozen, so it takes no live widget.
            'blocks' => Field::blocks(self::blockTypes(except: ['widget']), self::MAX_BLOCKS)
                ->note('The first video stands above the text and on the home page. A key_figures block that comes first, or first after that video, '
                    .'is the scoreboard. The next key_figures block with a title gets the CSV link.'),
        ];
    }

    /** @return array<string, Field> every field of one block type */
    public static function block(string $type): array
    {
        return ['id' => Field::id(), 'type' => Field::enum([$type]), ...self::blocks()[$type]];
    }

    /**
     * The fields of each block type besides `id` and `type`.
     *
     * @return array<string, array<string, Field>>
     */
    public static function blocks(): array
    {
        $anchor = Field::pattern(Field::SLUG_PATTERN, 80, 'lowercase a-z, 0-9 and single dashes');
        $duration = Field::pattern('PT(?=\d)(?:\d{1,2}H)?(?:\d{1,2}M)?(?:\d{1,2}S)?', 12, 'ISO 8601, such as PT5M33S');

        return [
            'prose' => ['markdown' => Field::markdown()],
            'heading' => [
                'level' => Field::integer(2, 3),
                'text' => Field::text(200),
                'anchor' => $anchor,
                'toc_label' => Field::text(120)->optional()->note('Shorter text for the section list.'),
                'home' => Field::object([
                    'art' => Field::enum(self::HOME_ART),
                    'kwh' => Field::integer(1, 1_000_000),
                ])->optional()->note('Home picture and yearly consumption above the heading. Only with level 2.'),
            ],
            'table' => [
                'caption' => Field::text(300)->optional(),
                'headers' => Field::list(Field::text(200, allowBlank: true), max: 12, min: 1),
                'rows' => Field::list(Field::list(Field::inline(2000, allowBlank: true), max: 12, min: 1), max: 200, min: 1),
                'style' => Field::enum(['plain', 'compare', 'factors'])->note(implode(' ', [
                    'The look follows the text.',
                    'compare: the first column names the rows; a later column whose header starts with "Pörssisähkö" or "Kiinteä" holds large figures in the colour of that contract type; on a phone only those columns keep their heading, so a cell of another column must say what it is;',
                    'a cell can end in *text*, its small second line; "kalliimpi" is red and "halvempi" green; a row whose first cell is all **bold** is the total.',
                    'factors: factor, effect, explanation; an effect that starts with ↓ is a lower price and ↑ a higher one.',
                    'plain: columns of figures align right.',
                ])),
            ],
            'image' => [
                'asset_id' => Field::reference('asset'),
                'alt' => Field::text(300)->optional()->note('Without it, the save stores the default alt text of the asset here, unless the image is decorative.'),
                'caption' => Field::inline(500)->optional(),
                'decorative' => Field::boolean()->optional(),
            ],
            'video' => [
                'youtube_id' => Field::pattern('[A-Za-z0-9_-]{11}', 11, 'the 11-character YouTube id'),
                'title' => Field::text(200),
                'uploaded_on' => Field::date(),
                'duration' => $duration,
                'duration_label' => Field::pattern('\d{1,2}(?::\d{2}){1,2}', 8, 'such as 5:33'),
                'poster_asset_id' => Field::reference('asset'),
                'caption' => Field::text(500),
                'player_label' => Field::text(120)->optional(),
            ],
            'lyrics' => [
                'stanzas' => Field::list(Field::object([
                    'label' => Field::text(80),
                    'lines' => Field::list(Field::text(300), max: 60, min: 1),
                ]), max: 60, min: 1),
                'recording' => Field::object([
                    'name' => Field::text(200),
                    'duration' => $duration,
                    'published_on' => Field::date(),
                ])->optional()->note('The song as a recording. With it and a video block, the page is a MusicRecording for search engines.'),
            ],
            'callout' => [
                'style' => Field::enum(['note', 'advice', 'warning', 'stance'])
                    ->note('stance: the title is one large sentence with the main message of the section.'),
                'title' => Field::text(300),
                'markdown' => Field::markdown(5000)->optional(),
            ],
            'definitions' => [
                'items' => Field::list(Field::object([
                    'term' => Field::text(300),
                    'markdown' => Field::markdown(5000),
                ]), max: 60, min: 1),
                'style' => Field::enum(['notes', 'rows'])->optional()
                    ->note('notes (default): the term above its text. rows: term and text side by side between lines, for a checklist.'),
            ],
            'key_figures' => [
                'title' => Field::text(200)->optional(),
                'items' => Field::list(Field::object([
                    'label' => Field::text(200),
                    'value' => Field::text(80),
                    'note' => Field::inline(500)->optional(),
                    'tone' => Field::enum(['high', 'saving', 'spot', 'fixed'])->optional(),
                ]), max: 30, min: 1),
            ],
            'comparison' => [
                'columns' => Field::list(Field::object([
                    'bucket' => Field::enum(array_column(PricingBucket::cases(), 'value'))->note('Pricing category: its picture and colour.'),
                    'title' => Field::text(120),
                    'text' => Field::inline(1000),
                    'items' => Field::list(Field::inline(500), max: 12, min: 1),
                ]), max: 2, min: 2),
                'anchor' => $anchor->optional()->note('Address of the block. With it, the section list shows the block.'),
                'toc_label' => Field::text(120)->optional()->note('Text for the section list. Without it, the title of the first column.'),
            ],
            'steps' => [
                'title' => Field::text(200)->optional(),
                'items' => Field::list(Field::object([
                    'title' => Field::text(200)->optional(),
                    'text' => Field::inline(1000)->optional(),
                    'live' => Field::enum(array_keys(Widgets::STEP))->optional()->note('The step reads its title and text from live data.'),
                ]), max: 12, min: 1),
            ],
            'links' => [
                'title' => Field::text(200)->optional(),
                'items' => Field::list(Field::object([
                    'label' => Field::text(200),
                    'href' => Field::link(),
                ]), max: 30, min: 1),
                'style' => Field::enum(['row', 'actions'])->optional()
                    ->note('row (default): a titled link row between lines, for further reading. actions: large links with an arrow, inside the section.'),
            ],
            'interlude' => ['art' => Field::enum(self::INTERLUDE_ART)],
            'widget' => ['widget' => Field::enum(array_keys(Widgets::BLOCK))],
            'review_figure' => [
                'number' => Field::integer(1, 3),
                'caption' => Field::text(500)->optional(),
                'alt' => Field::text(500)->optional()->note('What the chart shows, for a reader who does not see it.'),
            ],
        ];
    }

    /**
     * @param  list<string>  $except
     * @return list<string>
     */
    private static function blockTypes(array $except): array
    {
        return array_values(array_diff(array_keys(self::blocks()), $except));
    }
}
