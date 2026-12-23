<?php

namespace App\Services\Cms\Documents;

use App\Services\Cms\CmsException;
use App\Services\Cms\Media\AssetRepository;

/** Checks one complete document of a content type and returns it in its stored form. */
final class DocumentValidator
{
    public function __construct(
        private readonly FieldValidator $fields,
        private readonly AssetRepository $assets,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @throws CmsException validation_failed, with a message for each field path
     */
    public function validate(string $type, mixed $document): array
    {
        [$valid, $errors] = $this->fields->validate(DocumentSchema::fields($type), $document);
        // The rules between fields need fields that are valid on their own.
        $errors = $errors ?: $this->crossFieldErrors($valid);
        if ($errors !== []) {
            throw CmsException::invalid($errors);
        }

        $valid['blocks'] = array_map($this->withAltText(...), $valid['blocks']);
        $bytes = strlen(json_encode($valid, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        if ($bytes > DocumentSchema::MAX_BYTES) {
            throw CmsException::invalid([], "The document is {$bytes} bytes; the limit is ".DocumentSchema::MAX_BYTES.'.');
        }

        return $valid;
    }

    /**
     * Copies the default alt text of the asset into an image block that has none. So a revision
     * holds its complete text, and a later edit in the library cannot change a published page.
     *
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function withAltText(array $block): array
    {
        if ($block['type'] !== 'image' || isset($block['alt']) || ($block['decorative'] ?? false)) {
            return $block;
        }

        // Before the other optional fields, as the schema orders them.
        return array_slice($block, 0, 3) + ['alt' => $this->assets->findOrFail($block['asset_id'])->alt] + $block;
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, string>
     */
    private function crossFieldErrors(array $document): array
    {
        $errors = [];
        $seen = [];
        $once = function (string $kind, string|int $value, string $path, string $message) use (&$errors, &$seen): void {
            if (isset($seen[$kind][$value])) {
                $errors[$path] = $message;
            }
            $seen[$kind][$value] = true;
        };

        if (isset($document['primary_category_id'])) {
            $seen['category'][$document['primary_category_id']] = true;
        }
        foreach ($document['secondary_category_ids'] ?? [] as $i => $id) {
            $once('category', $id, "secondary_category_ids[{$i}]", 'Repeats the primary or another secondary category.');
        }
        foreach ($document['featured_article_ids'] ?? [] as $i => $id) {
            $once('featured', $id, "featured_article_ids[{$i}]", 'Repeats another featured article.');
        }

        $seen['anchor'] = ['video' => true] + array_fill_keys(Widgets::anchors($document['blocks']), true);
        foreach ($document['blocks'] as $i => $block) {
            $path = "blocks[{$i}]";
            $once('id', $block['id'], "{$path}.id", 'Repeats the id of another block.');
            match ($block['type']) {
                'heading' => $once('anchor', $block['anchor'], "{$path}.anchor", 'Repeats another anchor, or is reserved for the video or a widget.'),
                'widget' => $once('widget', $block['widget'], "{$path}.widget", 'A widget appears at most once in a document.'),
                'review_figure' => $once('figure', $block['number'], "{$path}.number", 'A review figure appears at most once in a document.'),
                'table' => $errors += $this->rowErrors($block, $path),
                default => null,
            };
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $table
     * @return array<string, string>
     */
    private function rowErrors(array $table, string $path): array
    {
        $columns = count($table['headers']);
        $errors = [];
        foreach ($table['rows'] as $i => $row) {
            if (count($row) !== $columns) {
                $errors["{$path}.rows[{$i}]"] = 'Has '.count($row)." cells; the table has {$columns} headers.";
            }
        }

        return $errors;
    }
}
