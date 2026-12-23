<?php

namespace App\Services\Cms\Publication;

/** One reason why a publication is refused (blocker), or one public effect that the caller should know (notice). */
final readonly class Finding
{
    public const PATH_TAKEN = 'path_taken';

    public const PATH_RESERVED = 'path_reserved';

    /** @param  list<string>  $ids  the contents that it is about */
    public function __construct(
        public string $code,
        public string $message,
        public ?string $field = null,
        public array $ids = [],
    ) {}

    /** @return array{code: string, message: string, field: ?string, ids: list<string>} */
    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
