<?php

namespace App\Services\Cms\References;

/** Answers whether a document can refer to an id of its kinds. */
interface ReferenceChecker
{
    /** @return list<string> the `to` values of Field::reference() that it answers for */
    public function kinds(): array;

    /** @return string|null the reason why the id is refused */
    public function problem(string $kind, string $id): ?string;
}
