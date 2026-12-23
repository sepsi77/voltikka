<?php

namespace App\Services\Cms\Rendering;

use Illuminate\Support\HtmlString;

/**
 * Reads the look of a table from its text, because the document holds only text (the rules are in
 * the cms:schema note of `style`).
 */
final class TableCells
{
    /** The text word that decides the colour of a difference, by its column in a comparison. */
    private const DIFFERENCE = ['kalliimpi' => 'high', 'halvempi' => 'saving'];

    /**
     * Comparison: spot against fixed. A cell can end in *emphasis*, which is its small second line.
     *
     * @param  array<string, mixed>  $block
     * @return list<array{total: bool, cells: list<array{main: HtmlString, small: ?HtmlString, tone: ?string}>}>
     */
    public static function compare(array $block, RenderContext $context): array
    {
        return array_map(function (array $row) use ($context) {
            $total = preg_match('~\A\*\*[^*]+\*\*\z~', trim($row[0])) === 1;

            return ['total' => $total, 'cells' => array_map(function (string $cell) use ($context, $total) {
                $html = (string) $context->inline($cell);
                $html = $total ? str_replace(['<strong>', '</strong>'], '', $html) : $html;
                $split = preg_match('~\A(.+?)\s*<em>([^<]*)</em>\z~s', $html, $match) === 1;

                return [
                    'main' => new HtmlString($split ? $match[1] : $html),
                    'small' => $split ? new HtmlString($match[2]) : null,
                    'tone' => self::firstWord($cell, self::DIFFERENCE),
                ];
            }, $row)];
        }, $block['rows']);
    }

    /** "spot" or "fixed" for the column of that contract type, or null. */
    public static function contractColumn(string $header): ?string
    {
        return match (true) {
            preg_match('~\Apörssisähkö~iu', $header) === 1 => 'spot',
            preg_match('~\Akiinteä~iu', $header) === 1 => 'fixed',
            default => null,
        };
    }

    /** The effect of a price factor: ↓ lowered, ↑ raised. */
    public static function effect(string $cell): ?string
    {
        return ['↓' => 'low', '↑' => 'high'][mb_substr(trim($cell), 0, 1)] ?? null;
    }

    /**
     * For a plain table: numbers align right, and long text can wrap.
     *
     * @param  array<string, mixed>  $block
     * @return list<string> one class list for each column
     */
    public static function columnClasses(array $block): array
    {
        return array_map(function (int $column) use ($block) {
            $cells = array_filter(array_map(fn (array $row) => trim($row[$column], " *\u{A0}"), $block['rows']), fn (string $cell) => ! in_array($cell, ['', '–', '-'], true));

            return match (true) {
                $column > 0 && $cells !== [] && array_all($cells, fn (string $cell) => preg_match('~\A[−+-]?\d[\d\s.,]*\S{0,8}\z~u', $cell) === 1) => 'is-num',
                array_any($cells, fn (string $cell) => mb_strlen($cell) > 32) => '!whitespace-normal',
                default => '',
            };
        }, array_keys($block['headers']));
    }

    /** @param  array<string, string>  $words */
    private static function firstWord(string $text, array $words): ?string
    {
        return preg_match('~'.implode('|', array_keys($words)).'~u', $text, $match) === 1 ? $words[$match[0]] : null;
    }
}
