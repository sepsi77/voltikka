<?php

namespace App\Services\Cms\Documents;

use App\Models\Cms\CmsContent;
use App\Models\Cms\CmsReviewBundle;
use App\Services\Cms\CmsException;
use App\Services\Cms\Media\AssetRepository;
use App\Services\Cms\Rendering\TableCells;
use DateInterval;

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
        $errors = $errors ?: $this->crossFieldErrors($type, $valid);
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
    private function crossFieldErrors(string $type, array $document): array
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

        if ($type === CmsContent::TYPE_REVIEW && isset($document['bundle_id'])) {
            $month = CmsReviewBundle::query()->whereKey($document['bundle_id'])->value('month');
            if ($month !== $document['month']) {
                $errors['bundle_id'] = "Holds the data of {$month}, not of {$document['month']}.";
            }
        }

        $seen['anchor'] = array_fill_keys([...$this->videoAnchors($document['blocks']), ...Widgets::anchors($document['blocks'])], true);
        foreach ($document['blocks'] as $i => $block) {
            $path = "blocks[{$i}]";
            $once('id', $block['id'], "{$path}.id", 'Repeats the id of another block.');
            if (isset($block['anchor'])) {
                $once('anchor', $block['anchor'], "{$path}.anchor", 'Repeats another anchor, or is reserved for the video or a widget.');
            }
            match ($block['type']) {
                'widget' => $once('widget', $block['widget'], "{$path}.widget", 'A widget appears at most once in a document.'),
                'review_figure' => $once('figure', $block['number'], "{$path}.number", 'A review figure appears at most once in a document.'),
                'heading' => $errors += isset($block['home']) && $block['level'] !== 2
                    ? ["{$path}.home" => 'The picture of a home needs level 2.'] : [],
                'video' => $errors += $this->durationErrors($block, $path),
                'table' => $errors += $this->rowErrors($block, $path),
                'links' => $errors += $this->linkTitleErrors($block, $path),
                'steps' => $errors += $this->stepErrors($block, $path, live: $type === CmsContent::TYPE_ARTICLE),
                default => null,
            };
        }

        return $errors;
    }

    /**
     * The ids that cms/blocks/video.blade.php and the page of a review write.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return list<string>
     */
    private function videoAnchors(array $blocks): array
    {
        $anchors = ['video', 'mr-video-title'];
        foreach ($blocks as $block) {
            if ($block['type'] === 'video') {
                array_push($anchors, "video-{$block['id']}", "mr-video-title-{$block['id']}");
            }
        }

        return $anchors;
    }

    /**
     * Readers see the label and search engines get the duration.
     *
     * @param  array<string, mixed>  $video
     * @return array<string, string>
     */
    private function durationErrors(array $video, string $path): array
    {
        $parts = array_map(intval(...), explode(':', $video['duration_label']));
        $duration = new DateInterval($video['duration']);
        $seconds = array_reduce($parts, fn (int $sum, int $part) => $sum * 60 + $part, 0);

        return match (true) {
            max(array_slice($parts, 1)) > 59 => ["{$path}.duration_label" => 'Is not a time: minutes and seconds after a colon end at 59.'],
            $seconds !== ($duration->h * 60 + $duration->i) * 60 + $duration->s => ["{$path}.duration_label" => "Is not the same time as duration {$video['duration']}."],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $links
     * @return array<string, string>
     */
    private function linkTitleErrors(array $links, string $path): array
    {
        return match ([($links['style'] ?? 'row') === 'actions', isset($links['title'])]) {
            [false, false] => ["{$path}.title" => 'Is required.'],
            [true, true] => ["{$path}.title" => 'Style "actions" takes no title; use a heading block.'],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $steps
     * @return array<string, string>
     */
    private function stepErrors(array $steps, string $path, bool $live): array
    {
        $errors = [];
        foreach ($steps['items'] as $i => $step) {
            if (isset($step['live']) && ! $live) {
                $errors["{$path}.items[{$i}].live"] = 'Only an article takes live content.';
            }
            foreach (['title', 'text'] as $field) {
                if (isset($step['live']) === isset($step[$field])) {
                    $errors["{$path}.items[{$i}].{$field}"] = isset($step['live']) ? 'A live step takes no text of its own.' : 'Is required.';
                }
            }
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
        // The first column names the rows, so the page has no price cell for it.
        if ($table['style'] === 'compare' && TableCells::contractColumn($table['headers'][0]) !== null) {
            $errors["{$path}.headers[0]"] = 'The first column of a comparison names the rows: it cannot start with "Pörssisähkö" or "Kiinteä".';
        }
        foreach ($table['rows'] as $i => $row) {
            if (count($row) !== $columns) {
                $errors["{$path}.rows[{$i}]"] = 'Has '.count($row)." cells; the table has {$columns} headers.";
            }
        }

        return $errors;
    }
}
