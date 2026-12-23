<?php

namespace App\Services\Cms\References;

/** The registered checkers (AppServiceProvider). A kind without a checker is refused. */
final class ReferenceCheckers
{
    /** @param  list<ReferenceChecker>  $checkers */
    public function __construct(private readonly array $checkers) {}

    public function problem(string $kind, string $id): ?string
    {
        foreach ($this->checkers as $checker) {
            if (in_array($kind, $checker->kinds(), true)) {
                return $checker->problem($kind, $id);
            }
        }

        return "References to {$kind} are not supported yet.";
    }
}
