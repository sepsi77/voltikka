<?php

namespace App\Services\Cms\Media;

use App\Services\Cms\CmsException;
use App\Services\Cms\Documents\Field;
use App\Services\Cms\Documents\FieldValidator;

/** The editable facts of an asset. The commands and the actions use the same fields. */
final class AssetMetadata
{
    public function __construct(private readonly FieldValidator $fields) {}

    /** @return array<string, Field> */
    public static function fields(): array
    {
        return [
            'title' => Field::text(160)->note('Name in the library; not public.'),
            'alt' => Field::text(300)->note('Default alt text. A save copies it into an image block that has none.'),
            'caption' => Field::text(500)->optional()
                ->note('Suggested caption or credit. Never shown by itself: write the caption in the block.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{title: string, alt: string, caption: string|null}
     *
     * @throws CmsException validation_failed
     */
    public function validate(array $metadata): array
    {
        [$valid, $errors] = $this->fields->validate(self::fields(), $metadata);
        if ($errors !== []) {
            throw CmsException::invalid($errors, 'The image metadata is not valid.');
        }

        return $valid + ['caption' => null];
    }
}
