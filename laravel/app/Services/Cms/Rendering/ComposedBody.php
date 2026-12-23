<?php

namespace App\Services\Cms\Rendering;

use App\Models\Cms\CmsContent;
use Illuminate\Support\HtmlString;

/**
 * How the flat block list of a document becomes a long-read page:
 *
 * opening   the leading video and scoreboard, full width above the reading column
 * lead      the first paragraph (or the short answer widget), when no heading comes before it
 * parts     the article: a section from each level 2 heading; widgets, interludes and link rows
 *           stand alone between sections; other blocks after one of these form a group
 * closing   a link row that ends the document; the feedback question goes before it
 * toc       the section list: level 2 headings and the widgets that are sections
 */
final readonly class ComposedBody
{
    private const STANDALONE = ['widget', 'interlude', 'links'];

    /**
     * @param  list<array<string, mixed>>  $opening
     * @param  list<array{anchor: ?string, blocks: list<array<string, mixed>>}>  $parts
     * @param  array<string, mixed>|null  $closing
     * @param  list<array{string, string}>  $toc
     */
    private function __construct(
        public array $opening,
        public ?HtmlString $lead,
        public bool $leadIsWidget,
        public array $parts,
        public ?array $closing,
        public array $toc,
    ) {}

    /** @param  list<array<string, mixed>>  $blocks */
    public static function of(string $type, array $blocks, RenderContext $context, WidgetViews $widgets): self
    {
        $video = array_find_key($blocks, fn (array $block) => $block['type'] === 'video');
        if ($video !== null) {
            $blocks[$video]['first'] = true;
        }

        $opening = [];
        while ($blocks !== [] && ($blocks[0]['type'] === 'video' || ($blocks[0]['widget'] ?? null) === 'spot-market-scoreboard')) {
            $opening[] = array_shift($blocks);
        }

        $lead = null;
        $leadIsWidget = ($blocks[0]['widget'] ?? null) === 'spot-market-conclusion';
        if ($leadIsWidget) {
            array_shift($blocks);
        } elseif (($blocks[0]['type'] ?? null) === 'prose' && $type !== CmsContent::TYPE_REVIEW) {
            [$lead, $rest] = self::firstParagraph($context->prose($blocks[0]['markdown']));
            if ($lead !== null) {
                $rest === '' ? array_shift($blocks) : $blocks[0] = ['type' => 'html', 'html' => new HtmlString($rest)];
            }
        }

        $closing = $blocks !== [] && end($blocks)['type'] === 'links' ? array_pop($blocks) : null;

        $parts = [];
        $toc = [];
        $open = false;
        foreach ($blocks as $block) {
            if ($block['type'] === 'heading' && $block['level'] === 2) {
                $toc[] = [$block['anchor'], $block['toc_label'] ?? $block['text']];
                $parts[] = ['anchor' => $block['anchor'], 'blocks' => [$block]];
                $open = true;
            } elseif (in_array($block['type'], self::STANDALONE, true)) {
                if ($block['type'] === 'widget' && ($entry = $widgets->tocEntry($block['widget'])) !== null) {
                    $toc[] = $entry;
                }
                $parts[] = ['anchor' => null, 'blocks' => [$block]];
                $open = false;
            } elseif ($open) {
                $parts[array_key_last($parts)]['blocks'][] = $block;
            } else {
                $parts[] = ['anchor' => null, 'blocks' => [$block]];
                $open = true;
            }
        }

        return new self($opening, $lead, $leadIsWidget, $parts, $closing, $toc);
    }

    /** @return array{?HtmlString, string} the text of a first paragraph, and the HTML after it */
    private static function firstParagraph(HtmlString $html): array
    {
        return preg_match('~\A<p[^>]*>(.*?)</p>\s*(.*)\z~s', (string) $html, $match) === 1
            ? [new HtmlString($match[1]), $match[2]]
            : [null, (string) $html];
    }
}
