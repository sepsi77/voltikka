<?php

namespace App\Services\Cms\Rendering;

use App\Models\Cms\CmsContent;
use Illuminate\Support\HtmlString;

/**
 * How the flat block list of a document becomes a long-read page:
 *
 * opening   the leading video and scoreboard, full width above the reading column; in a review, a
 *           key_figures block that comes first is the scoreboard
 * lead      the first paragraph (or the short answer widget), when no heading comes before it
 * parts     the article: a section from each level 2 heading; widgets, comparisons, interludes and
 *           link rows stand alone between sections; other blocks after one of these form a group
 * closing   a link row that ends the document; the feedback question goes before it
 * toc       the section list: level 2 headings, comparisons with an anchor and the widgets that are sections
 */
final readonly class ComposedBody
{
    private const STANDALONE = ['widget', 'comparison', 'interlude', 'links'];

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
        // The first video of a review is in the page shell (ReviewPage).
        if ($video !== null && $type !== CmsContent::TYPE_REVIEW) {
            $blocks[$video]['first'] = true;
        }

        $opening = [];
        while ($blocks !== [] && self::isOpening($type, $blocks[0], $opening === [])) {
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

        $closing = $blocks !== [] && end($blocks)['type'] === 'links' && ! self::isInSection(end($blocks)) ? array_pop($blocks) : null;

        $parts = [];
        $toc = [];
        $open = false;
        foreach ($blocks as $block) {
            if ($block['type'] === 'heading' && $block['level'] === 2) {
                $toc[] = [$block['anchor'], $block['toc_label'] ?? $block['text']];
                $parts[] = ['anchor' => $block['anchor'], 'blocks' => [$block]];
                $open = true;
            } elseif (in_array($block['type'], self::STANDALONE, true) && ! self::isInSection($block)) {
                if ($block['type'] === 'widget' && ($entry = $widgets->tocEntry($block['widget'])) !== null) {
                    $toc[] = $entry;
                } elseif ($block['type'] === 'comparison' && isset($block['anchor'])) {
                    $toc[] = [$block['anchor'], $block['toc_label'] ?? $block['columns'][0]['title']];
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

    /** @param  array<string, mixed>  $block */
    private static function isOpening(string $type, array $block, bool $isFirst): bool
    {
        return $type === CmsContent::TYPE_REVIEW
            ? $isFirst && $block['type'] === 'key_figures'
            : $block['type'] === 'video' || ($block['widget'] ?? null) === 'spot-market-scoreboard';
    }

    /** Large action links belong to the text before them. @param  array<string, mixed>  $block */
    private static function isInSection(array $block): bool
    {
        return ($block['style'] ?? null) === 'actions';
    }

    /** @return array{?HtmlString, string} the text of a first paragraph, and the HTML after it */
    private static function firstParagraph(HtmlString $html): array
    {
        return preg_match('~\A<p[^>]*>(.*?)</p>\s*(.*)\z~s', (string) $html, $match) === 1
            ? [new HtmlString($match[1]), $match[2]]
            : [null, (string) $html];
    }
}
