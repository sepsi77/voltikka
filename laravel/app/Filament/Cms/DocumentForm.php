<?php

namespace App\Filament\Cms;

use App\Services\Cms\Documents\DocumentSchema;
use App\Services\Cms\Documents\Field;
use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\Field as FormField;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

/**
 * Builds the form of a document from the definitions that the validator and cms:schema use, so a new
 * field or block type needs no change here. The components have no validation rules of their own: the
 * CMS action is the one validator.
 */
final class DocumentForm
{
    /**
     * Entries of the blocks in the form state, counted at every level. A page takes about 0.05 MB of
     * memory for each, and PHP has 128 MB in production.
     */
    public const MAX_ENTRIES = 1000;

    /** A text with a longer limit gets a text area. */
    private const LONG_TEXT = 200;

    /** An integer field with at most so many values is a select. */
    private const FEW_NUMBERS = 10;

    /**
     * @param  array<string, Field>  $fields
     * @param  string|null  $parent  the document type, block type or field that holds them, for the labels
     * @return list<Component>
     */
    public static function components(array $fields, ?string $parent = null): array
    {
        return array_map(
            fn (string $name, Field $field) => self::component($name, $field, $parent),
            array_keys($fields),
            array_values($fields),
        );
    }

    private static function component(string $name, Field $field, ?string $parent): Component
    {
        $label = CmsLabels::field($name, $parent);
        if ($field->type === 'object') {
            return Fieldset::make($label)
                ->statePath($name)
                ->schema(self::components($field->rules['fields'], $name))
                ->columnSpanFull();
        }

        $input = match (true) {
            $field->type === 'blocks' => self::blocks($name, $field),
            DocumentState::isLines($field) => Textarea::make($name)->rows(3)->autosize()->columnSpanFull(),
            DocumentState::isChoice($field) => self::reference($name, $field->rules['items'])->multiple()->reorderable(),
            $field->type === 'list' => self::repeater($name, $field, $label),
            default => self::input($name, $field),
        };

        return $input
            ->label($label)
            ->markAsRequired($field->required && $field->type !== 'boolean')
            ->helperText(CmsLabels::hint($name, $parent, $field->note));
    }

    private static function input(string $name, Field $field): FormField
    {
        return match ($field->type) {
            'markdown' => Textarea::make($name)->rows(5)->autosize()->columnSpanFull()
                ->hint('**lihavointi**, *korostus*, [linkki](/osoite), luettelot ja lainaukset'),
            'inline_markdown' => Textarea::make($name)->rows(2)->autosize()->columnSpanFull()
                ->hint('**lihavointi**, *korostus* ja [linkki](/osoite)'),
            'text' => $field->rules['max'] > self::LONG_TEXT
                ? Textarea::make($name)->rows(2)->autosize()->columnSpanFull()
                : TextInput::make($name),
            'enum' => Select::make($name)->options(array_combine(
                $field->rules['values'], array_map(CmsLabels::option(...), $field->rules['values']),
            )),
            'date' => TextInput::make($name)->type('date'),
            'boolean' => Toggle::make($name)->inline(false),
            'integer' => $field->rules['max'] - $field->rules['min'] < self::FEW_NUMBERS
                ? Select::make($name)->options(array_combine($numbers = range($field->rules['min'], $field->rules['max']), $numbers))
                : TextInput::make($name)->type('number')->minValue($field->rules['min'])->maxValue($field->rules['max']),
            'reference' => self::reference($name, $field),
            default => TextInput::make($name),
        };
    }

    private static function reference(string $name, Field $field): Select|TextInput
    {
        $kind = $field->rules['to'];
        if (ReferenceOptions::for($kind) === null) {
            return TextInput::make($name);
        }

        return Select::make($name)
            ->options(fn () => ReferenceOptions::for($kind))
            ->allowHtml(in_array($kind, ReferenceOptions::PICTURES, true))
            ->native(false)
            ->searchable();
    }

    private static function repeater(string $name, Field $field, string $label): Repeater
    {
        return Repeater::make($name)
            ->schema(self::components(DocumentState::itemFields($field), $name))
            ->columns(2)
            ->defaultItems($field->rules['min_items'])
            ->reorderableWithButtons()
            ->addActionLabel("Lisää: {$label}")
            ->columnSpanFull();
    }

    private static function blocks(string $name, Field $field): Builder
    {
        return Builder::make($name)
            ->blocks(array_map(fn (string $type) => Block::make($type)
                ->label(fn (?array $state) => self::blockLabel($type, $state))
                ->schema([
                    // Kept for the life of the block: compare and errors use it.
                    Hidden::make('id')->default(fn () => str_replace('_', '-', $type).'-'.Str::lower(Str::random(6))),
                    ...self::components(DocumentSchema::blocks()[$type], $type),
                ])
                ->columns(2), $field->rules['allowed']))
            ->blockPickerColumns(2)
            ->addActionLabel('Lisää lohko')
            ->addBetweenActionLabel('Lisää lohko tähän')
            ->reorderableWithButtons()
            ->collapsible()
            ->columnSpanFull();
    }

    /**
     * Shows the blocks of an existing document closed. Filament opens every block when one is added;
     * this keeps the filled ones closed and opens only the new, empty one.
     */
    public static function closed(Builder $blocks): Builder
    {
        $keepClosed = fn (Action $action) => $action->after(fn (Builder $component) => $component->collapsed(
            fn (Schema $item) => self::firstText(
                DocumentSchema::blocks()[$item->getParentComponent()->getName()],
                (array) $item->getRawState(),
            ) !== null,
        ));

        return $blocks->collapsed()->addAction($keepClosed)->addBetweenAction($keepClosed);
    }

    /** The type and the first text of a block, so that a collapsed block can be recognised. */
    private static function blockLabel(string $type, ?array $state): string
    {
        $text = $state === null ? null : self::firstText(DocumentSchema::blocks()[$type], $state);

        return CmsLabels::block($type).($text === null ? '' : ': '.Str::limit($text, 80));
    }

    /**
     * @param  array<string, Field>  $fields
     * @param  array<string, mixed>  $state
     */
    private static function firstText(array $fields, array $state): ?string
    {
        foreach ($fields as $name => $field) {
            $value = $state[$name] ?? null;
            $text = match (true) {
                in_array($field->type, ['text', 'inline_markdown', 'markdown'], true), DocumentState::isLines($field) => $value,
                $field->type === 'enum' && count($fields) === 1 => is_string($value) && $value !== '' ? CmsLabels::option($value) : null,
                $field->type === 'list' && ! DocumentState::isChoice($field) && is_array($value) && $value !== [] => self::firstText(DocumentState::itemFields($field), (array) reset($value)),
                default => null,
            };
            if (is_string($text) && trim($text) !== '') {
                return Str::squish($text);
            }
        }

        return null;
    }
}
