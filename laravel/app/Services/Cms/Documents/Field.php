<?php

namespace App\Services\Cms\Documents;

/**
 * One typed field of a document or a CLI request. The same definition is walked by FieldValidator
 * and printed by cms:schema, so the two cannot differ.
 */
final readonly class Field
{
    public const ID_PATTERN = '[a-z0-9][a-z0-9-]{0,39}';

    public const SLUG_PATTERN = '[a-z0-9]+(?:-[a-z0-9]+)*';

    /** @param  array<string, mixed>  $rules */
    private function __construct(
        public string $type,
        public array $rules = [],
        public bool $required = true,
        public ?string $note = null,
    ) {}

    /** Plain text on one line. */
    public static function text(int $max, bool $allowBlank = false): self
    {
        return new self('text', ['max' => $max] + ($allowBlank ? ['allow_blank' => true] : []));
    }

    /** Markdown on one line: bold, emphasis and links. */
    public static function inline(int $max, bool $allowBlank = false): self
    {
        return new self('inline_markdown', ['max' => $max] + ($allowBlank ? ['allow_blank' => true] : []));
    }

    /** Markdown with paragraphs, lists and quotes. */
    public static function markdown(int $max = 50_000): self
    {
        return new self('markdown', ['max' => $max]);
    }

    /** @param  string  $hint  the format in words, used in the error message */
    public static function pattern(string $pattern, int $max, string $hint): self
    {
        return new self('string', ['max' => $max, 'pattern' => $pattern, 'format' => $hint]);
    }

    public static function slug(): self
    {
        return self::pattern(self::SLUG_PATTERN, 80, 'lowercase a-z, 0-9 and single dashes');
    }

    public static function id(): self
    {
        return self::pattern(self::ID_PATTERN, 40, 'lowercase a-z, 0-9 and dashes');
    }

    public static function month(): self
    {
        return self::pattern('\d{4}-(?:0[1-9]|1[0-2])', 7, 'YYYY-MM');
    }

    public static function date(): self
    {
        return new self('date', ['format' => 'YYYY-MM-DD']);
    }

    /** @param  list<string>  $values */
    public static function enum(array $values): self
    {
        return new self('enum', ['values' => $values]);
    }

    public static function integer(int $min, int $max): self
    {
        return new self('integer', ['min' => $min, 'max' => $max]);
    }

    public static function boolean(): self
    {
        return new self('boolean');
    }

    /** The id of another row; a ReferenceChecker for the kind must accept it. */
    public static function reference(string $kind): self
    {
        return new self('reference', ['to' => $kind]);
    }

    /** One link destination, under the same policy as Markdown links. */
    public static function link(): self
    {
        return new self('link', ['max' => 2000]);
    }

    /** @param  array<string, Field>  $fields */
    public static function object(array $fields): self
    {
        return new self('object', ['fields' => $fields]);
    }

    public static function list(Field $item, int $max, int $min = 0): self
    {
        return new self('list', ['items' => $item, 'min_items' => $min, 'max_items' => $max]);
    }

    /** @param  list<string>  $allowed  block types, see DocumentSchema::blocks() */
    public static function blocks(array $allowed, int $max): self
    {
        return new self('blocks', ['allowed' => $allowed, 'max_items' => $max], required: false);
    }

    /** A revision number, or the word "working" or "published". */
    public static function revision(): self
    {
        return new self('revision', ['format' => 'a revision number, "working" or "published"']);
    }

    /** A document: DocumentValidator checks it against the schema of its content type. */
    public static function document(): self
    {
        return new self('document');
    }

    public function optional(): self
    {
        return new self($this->type, $this->rules, false, $this->note);
    }

    public function note(string $note): self
    {
        return new self($this->type, $this->rules, $this->required, $note);
    }

    /** @return array<string, mixed> */
    public function describe(): array
    {
        $rules = $this->rules;
        if (isset($rules['fields'])) {
            $rules['fields'] = self::describeAll($rules['fields']);
        }
        if (isset($rules['items'])) {
            $rules['items'] = $rules['items']->describe();
        }

        return ['type' => $this->type, 'required' => $this->required, ...$rules]
            + ($this->note === null ? [] : ['note' => $this->note]);
    }

    /**
     * @param  array<string, Field>  $fields
     * @return array<string, array<string, mixed>>
     */
    public static function describeAll(array $fields): array
    {
        return array_map(fn (Field $field) => $field->describe(), $fields);
    }
}
