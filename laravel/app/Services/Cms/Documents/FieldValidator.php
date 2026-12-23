<?php

namespace App\Services\Cms\Documents;

use App\Services\Cms\Markdown\LinkPolicy;
use App\Services\Cms\Markdown\Markdown;
use App\Services\Cms\References\ReferenceCheckers;

/**
 * Walks a value against its Field definitions. It converts no type: a wrong type is an error. It
 * returns the value with the keys in schema order, without optional nulls, and with \n as the line
 * feed of Markdown, because a browser and some editors send \r\n.
 */
final class FieldValidator
{
    /** @var array<string, string> */
    private array $errors = [];

    public function __construct(
        private readonly Markdown $markdown,
        private readonly ReferenceCheckers $references,
    ) {}

    /**
     * @param  array<string, Field>  $fields
     * @return array{array<string, mixed>, array<string, string>} the value, and field path => message
     */
    public function validate(array $fields, mixed $value): array
    {
        $this->errors = [];
        $valid = $this->object($fields, $value, '');

        return [$valid ?? [], $this->errors];
    }

    /**
     * @param  array<string, Field>  $fields
     * @return array<string, mixed>|null
     */
    private function object(array $fields, mixed $value, string $path): ?array
    {
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            return $this->fail($path, 'Must be an object.');
        }
        foreach (array_keys(array_diff_key($value, $fields)) as $unknown) {
            $this->fail(self::join($path, (string) $unknown), 'Unknown field.');
        }

        $valid = [];
        foreach ($fields as $name => $field) {
            $item = $value[$name] ?? null;
            if ($item !== null) {
                $valid[$name] = $this->value($field, $item, self::join($path, $name));
            } elseif ($field->required) {
                $this->fail(self::join($path, $name), 'Is required.');
            } elseif (in_array($field->type, ['list', 'blocks'], true)) {
                $valid[$name] = [];
            }
        }

        return $valid;
    }

    private function value(Field $field, mixed $value, string $path): mixed
    {
        return match ($field->type) {
            'text' => $this->line($field, $value, $path),
            'inline_markdown' => $this->markdownText($field, $this->line($field, $value, $path), $path, inline: true),
            'markdown' => $this->markdownText(
                $field, $this->string($field, is_string($value) ? str_replace("\r\n", "\n", $value) : $value, $path), $path, inline: false,
            ),
            'string' => $this->patternText($field, $value, $path),
            'date' => is_string($value)
                && preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $part) === 1
                && checkdate((int) $part[2], (int) $part[3], (int) $part[1])
                    ? $value : $this->fail($path, 'Must be a date, YYYY-MM-DD.'),
            'enum' => in_array($value, $field->rules['values'], true) ? $value : $this->fail($path, $field->rules['values'] === []
                ? 'No value is supported yet.'
                : 'Must be one of: '.implode(', ', $field->rules['values']).'.'),
            'integer' => is_int($value) && $value >= $field->rules['min'] && $value <= $field->rules['max']
                ? $value : $this->fail($path, "Must be an integer from {$field->rules['min']} to {$field->rules['max']}."),
            'boolean' => is_bool($value) ? $value : $this->fail($path, 'Must be true or false.'),
            'revision' => (is_int($value) && $value > 0) || in_array($value, ['working', 'published'], true)
                ? $value : $this->fail($path, 'Must be '.$field->rules['format'].'.'),
            'reference' => $this->reference($field, $value, $path),
            'link' => $this->link($field, $value, $path),
            'object' => $this->object($field->rules['fields'], $value, $path),
            'list' => $this->list($field, $value, $path),
            'blocks' => $this->blocks($field, $value, $path),
            'document' => is_array($value) && ($value === [] || ! array_is_list($value))
                ? $value : $this->fail($path, 'Must be an object.'),
        };
    }

    private function string(Field $field, mixed $value, string $path): ?string
    {
        if (! is_string($value)) {
            return $this->fail($path, 'Must be a string.');
        }
        if (preg_match('/[\x00-\x08\x0B-\x1F\x7F]/', $value) !== 0) {
            return $this->fail($path, 'Contains a control character.');
        }
        if (preg_match('/[^\s\p{Z}]/u', $value) !== 1 && ! ($field->rules['allow_blank'] ?? false)) {
            return $this->fail($path, 'Must not be blank.');
        }
        if (($length = mb_strlen($value)) > $field->rules['max']) {
            return $this->fail($path, "Is {$length} characters; the limit is {$field->rules['max']}.");
        }

        return $value;
    }

    private function line(Field $field, mixed $value, string $path): ?string
    {
        $value = $this->string($field, $value, $path);

        return $value !== null && str_contains($value, "\n") ? $this->fail($path, 'Must be one line.') : $value;
    }

    private function patternText(Field $field, mixed $value, string $path): ?string
    {
        return is_string($value)
            && strlen($value) <= $field->rules['max']
            && preg_match('/\A'.$field->rules['pattern'].'\z/', $value) === 1
                ? $value
                : $this->fail($path, "Must be {$field->rules['format']}, at most {$field->rules['max']} characters.");
    }

    private function markdownText(Field $field, ?string $value, string $path, bool $inline): ?string
    {
        if ($value === null) {
            return null;
        }
        $inspection = $this->markdown->inspect($value, $inline);
        foreach ($inspection['managed_ids'] as $id) {
            if (($problem = $this->references->problem('content', $id)) !== null) {
                $inspection['problems'][] = "Link cms:{$id}: {$problem}";
            }
        }

        return $inspection['problems'] === [] ? $value : $this->fail($path, implode(' ', $inspection['problems']));
    }

    private function reference(Field $field, mixed $value, string $path): ?string
    {
        if (! is_string($value) || preg_match('/\A'.Field::ID_PATTERN.'\z/', $value) !== 1) {
            return $this->fail($path, 'Must be an id.');
        }
        $problem = $this->references->problem($field->rules['to'], $value);

        return $problem === null ? $value : $this->fail($path, $problem);
    }

    private function link(Field $field, mixed $value, string $path): ?string
    {
        if (($value = $this->line($field, $value, $path)) === null) {
            return null;
        }
        $id = LinkPolicy::managedId($value);
        $problem = LinkPolicy::problem($value) ?? ($id === null ? null : $this->references->problem('content', $id));

        return $problem === null ? $value : $this->fail($path, $problem);
    }

    /** @return list<mixed>|null */
    private function list(Field $field, mixed $value, string $path): ?array
    {
        if (! $this->listShape($field, $value, $path)) {
            return null;
        }

        return array_map(
            fn (int $index, mixed $item) => $this->value($field->rules['items'], $item, "{$path}[{$index}]"),
            array_keys($value),
            $value,
        );
    }

    /** @return list<mixed>|null */
    private function blocks(Field $field, mixed $value, string $path): ?array
    {
        if (! $this->listShape($field, $value, $path)) {
            return null;
        }

        $valid = [];
        foreach ($value as $index => $block) {
            $blockPath = "{$path}[{$index}]";
            $type = is_array($block) ? ($block['type'] ?? null) : null;
            if (! is_string($type) || ! in_array($type, $field->rules['allowed'], true)) {
                $this->fail("{$blockPath}.type", 'Must be one of: '.implode(', ', $field->rules['allowed']).'.');

                continue;
            }
            $valid[$index] = $this->object(DocumentSchema::block($type), $block, $blockPath);
        }

        return $valid;
    }

    private function listShape(Field $field, mixed $value, string $path): bool
    {
        $min = $field->rules['min_items'] ?? 0;
        $max = $field->rules['max_items'];
        if (! is_array($value) || ! array_is_list($value)) {
            $this->fail($path, 'Must be a list.');

            return false;
        }
        if (count($value) < $min || count($value) > $max) {
            $this->fail($path, "Must have {$min} to {$max} items.");

            return false;
        }

        return true;
    }

    private function fail(string $path, string $message): null
    {
        $this->errors[$path] ??= $message;

        return null;
    }

    private static function join(string $path, string $name): string
    {
        return $path === '' ? $name : "{$path}.{$name}";
    }
}
