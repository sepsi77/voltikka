<?php

namespace App\Services\Cms;

/** Who made a change. Stored as a snapshot, so it does not depend on a user row. */
final readonly class Actor
{
    private function __construct(
        public string $type,
        public string $name,
        public ?string $session = null,
        public ?string $assignment = null,
    ) {}

    /** What an agent says about itself: an auditable statement, not proof of identity. */
    public static function agent(string $name, string $session, string $assignment): self
    {
        return new self('agent', $name, $session, $assignment);
    }

    public static function admin(string $name): self
    {
        return new self('admin', $name);
    }

    public static function bundled(): self
    {
        return new self('bundled', 'bundled');
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return array_filter(get_object_vars($this), fn (?string $value) => $value !== null);
    }
}
