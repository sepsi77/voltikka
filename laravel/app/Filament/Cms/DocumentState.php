<?php

namespace App\Filament\Cms;

use App\Services\Cms\Documents\DocumentSchema;
use App\Services\Cms\Documents\Field;

/**
 * Converts a document to the state of the form that DocumentForm builds, and back. It checks
 * nothing: the CMS action validates the document, and place() finds the form field of each error.
 *
 * A list of one-line texts is one text area with an item on each line. Any other list is a repeater
 * (an item that is not an object sits in `value`), and a list of ids is a multiple select.
 */
final class DocumentState
{
    /**
     * @param  array<string, Field>  $fields
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public static function fromValues(array $fields, array $values): array
    {
        return array_combine(array_keys($fields), array_map(
            fn (string $name, Field $field) => self::state($field, $values[$name] ?? null),
            array_keys($fields),
            $fields,
        ));
    }

    /**
     * @param  array<string, Field>  $fields
     * @param  array<string, mixed>  $state
     * @return array<string, mixed> without the empty fields
     */
    public static function toValues(array $fields, array $state): array
    {
        $values = [];
        foreach ($fields as $name => $field) {
            $value = self::value($field, $state[$name] ?? null);
            if ($value !== null) {
                $values[$name] = $value;
            }
        }

        return $values;
    }

    /** True for a list that is one text area with an item on each line. */
    public static function isLines(Field $field): bool
    {
        return $field->type === 'list' && in_array($field->rules['items']->type, ['text', 'inline_markdown'], true);
    }

    /** True for a list that is a multiple select. */
    public static function isChoice(Field $field): bool
    {
        return $field->type === 'list' && $field->rules['items']->type === 'reference';
    }

    /**
     * The fields of one item of a repeater.
     *
     * @return array<string, Field>
     */
    public static function itemFields(Field $list): array
    {
        $item = $list->rules['items'];

        return $item->type === 'object' ? $item->rules['fields'] : ['value' => $item];
    }

    /**
     * Finds the form field of a validation error such as `blocks[3].rows[1][2]`.
     *
     * @param  array<string, Field>  $fields
     * @param  array<string, mixed>  $state
     * @return array{path: string, where: string, item: ?string} the state path of the nearest form
     *                                                           field, the place in words, and the part of the field when the field holds more than one item
     */
    public static function place(array $fields, array $state, string $errorPath, ?string $parent = null): array
    {
        preg_match_all('/[^.\[\]]+/', $errorPath, $matches);
        $tokens = $matches[0];
        $path = $where = [];
        $item = null;

        while ($tokens !== []) {
            $name = array_shift($tokens);
            $field = $fields[$name] ?? null;
            $where[] = CmsLabels::field($name, $parent);
            if ($field === null) {
                break;
            }
            $path[] = $name;
            $value = $state[$name] ?? null;
            $parent = $name;
            if ($field->type === 'object') {
                [$fields, $state] = [$field->rules['fields'], (array) $value];

                continue;
            }

            // Lists of lists keep their position in $tokens, so this walks every level.
            while ($tokens !== [] && in_array($field->type, ['list', 'blocks'], true)) {
                $index = (int) array_shift($tokens);
                $key = is_array($value) ? (array_keys($value)[$index] ?? null) : null;
                $where[] = $item = $field->type === 'blocks'
                    ? 'lohko '.($index + 1).' ('.CmsLabels::block((string) ($value[$key]['type'] ?? '')).')'
                    : 'kohta '.($index + 1);
                if ($key === null || self::isLines($field) || self::isChoice($field)) {
                    break 2;
                }
                if ($field->type === 'blocks') {
                    $type = $value[$key]['type'] ?? '';
                    $blockFields = DocumentSchema::blocks()[$type] ?? [];
                    // The id and the type of a block have no visible field.
                    if (! isset($blockFields[$tokens[0] ?? ''])) {
                        break 2;
                    }
                    array_push($path, (string) $key, 'data');
                    [$fields, $state, $parent, $item] = [$blockFields, (array) ($value[$key]['data'] ?? []), $type, null];

                    continue 2;
                }
                $path[] = (string) $key;
                $item = null;
                $itemField = $field->rules['items'];
                if ($itemField->type === 'object') {
                    [$fields, $state] = [$itemField->rules['fields'], (array) $value[$key]];

                    continue 2;
                }
                $path[] = 'value';
                $value = $value[$key]['value'] ?? null;
                $field = $itemField;
            }
        }

        return ['path' => implode('.', $path), 'where' => implode(' › ', $where), 'item' => $item];
    }

    private static function state(Field $field, mixed $value): mixed
    {
        return match (true) {
            $field->type === 'object' => self::fromValues($field->rules['fields'], $value ?? []),
            $field->type === 'blocks' => array_map(fn (array $block) => [
                'type' => $block['type'],
                'data' => ['id' => $block['id']] + self::fromValues(DocumentSchema::blocks()[$block['type']] ?? [], $block),
            ], $value ?? []),
            self::isLines($field) => $value === null ? null : implode("\n", $value),
            self::isChoice($field) => $value ?? [],
            $field->type === 'list' => array_map(
                fn (mixed $item) => self::fromValues(self::itemFields($field), $field->rules['items']->type === 'object' ? $item : ['value' => $item]),
                $value ?? [],
            ),
            default => $value,
        };
    }

    private static function value(Field $field, mixed $state): mixed
    {
        return match (true) {
            $field->type === 'object' => self::objectValue($field, (array) $state),
            $field->type === 'blocks' => array_map(fn (array $block) => [
                'id' => $block['data']['id'] ?? null,
                'type' => $block['type'] ?? null,
                ...self::toValues(DocumentSchema::blocks()[$block['type'] ?? ''] ?? [], $block['data'] ?? []),
            ], array_values((array) $state)),
            self::isLines($field) => self::lines($field, (string) $state),
            self::isChoice($field) => array_values((array) $state),
            $field->type === 'list' => array_map(
                fn (array $item) => $field->rules['items']->type === 'object'
                    ? self::toValues(self::itemFields($field), $item)
                    : self::value($field->rules['items'], $item['value'] ?? null),
                array_values((array) $state),
            ),
            // An unset switch and "false" mean the same in every document.
            $field->type === 'boolean' => $state === true ? true : null,
            $field->type === 'integer' => is_string($state) && preg_match('/\A\d{1,9}\z/', $state) === 1 ? (int) $state : self::filled($state),
            default => is_string($state) ? self::filled(str_replace("\r\n", "\n", $state)) : $state,
        };
    }

    /** An optional group without any content is absent. */
    private static function objectValue(Field $field, array $state): ?array
    {
        $values = self::toValues($field->rules['fields'], $state);

        return $field->required || array_filter($values, fn (mixed $value) => $value !== []) !== [] ? $values : null;
    }

    /** @return list<string> */
    private static function lines(Field $field, string $state): array
    {
        $lines = explode("\n", str_replace("\r\n", "\n", $state));

        // A blank line is an empty cell where the schema allows one, and only spacing elsewhere.
        return ($field->rules['items']->rules['allow_blank'] ?? false)
            ? $lines
            : array_values(array_filter($lines, fn (string $line) => trim($line) !== ''));
    }

    private static function filled(mixed $state): mixed
    {
        return $state === '' ? null : $state;
    }
}
