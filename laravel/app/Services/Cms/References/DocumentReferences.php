<?php

namespace App\Services\Cms\References;

use App\Services\Cms\Documents\DocumentSchema;
use App\Services\Cms\Documents\FieldValidator;
use App\Services\Cms\Markdown\Markdown;

/**
 * The contents that a document refers to. It walks the document with the same FieldValidator as a
 * save, with a checker that accepts and records every id, so no place for a link can be missed.
 */
final class DocumentReferences
{
    public function __construct(private readonly Markdown $markdown) {}

    /**
     * @param  array<string, mixed>  $document
     * @return array{links: list<string>, all: list<string>} the targets of cms: links; these with
     *                                                       the categories and featured articles
     */
    public function of(string $type, array $document): array
    {
        $recorder = new class implements ReferenceChecker
        {
            /** @var array<string, list<string>> */
            public array $ids = ['content' => [], 'article' => [], 'category' => []];

            public function kinds(): array
            {
                return array_keys($this->ids);
            }

            public function problem(string $kind, string $id): ?string
            {
                $this->ids[$kind][] = $id;

                return null;
            }
        };
        (new FieldValidator($this->markdown, new ReferenceCheckers([$recorder])))
            ->validate(DocumentSchema::fields($type), $document);

        return [
            'links' => array_values(array_unique($recorder->ids['content'])),
            'all' => array_values(array_unique(array_merge(...array_values($recorder->ids)))),
        ];
    }
}
