<?php

namespace App\Services\Cms\Publication;

use App\Services\Cms\CmsError;
use App\Services\Cms\CmsException;

/** Everything that one publish or unpublish changes in public. Its digest is what the caller acknowledges. */
final readonly class Impact
{
    public const PUBLISH = 'publish';

    public const UNPUBLISH = 'unpublish';

    public const OPERATIONS = [self::PUBLISH, self::UNPUBLISH];

    /**
     * @param  list<array{id: string, type: string, title: string, version: int, action: string, old_path: ?string, new_path: ?string, new_aliases: list<string>}>  $changes  the content itself first, then the contents that move with it
     * @param  list<Finding>  $blockers
     * @param  list<Finding>  $notices
     */
    public function __construct(
        public string $operation,
        public string $id,
        public int $version,
        public ?int $revision,
        public array $changes,
        public array $blockers,
        public array $notices,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $facts = [
            'operation' => $this->operation,
            'id' => $this->id,
            'version' => $this->version,
            'revision' => $this->revision,
            'changes' => $this->changes,
            'blockers' => array_map(fn (Finding $finding) => $finding->toArray(), $this->blockers),
            'notices' => array_map(fn (Finding $finding) => $finding->toArray(), $this->notices),
        ];

        return $facts + ['digest' => hash('sha256', json_encode($facts, JSON_THROW_ON_ERROR))];
    }

    /**
     * Call it inside the locked transaction on an impact that was computed there.
     *
     * @throws CmsException impact_changed, path_conflict, validation_failed
     */
    public function assertCanProceed(string $acknowledgedDigest): void
    {
        $current = $this->toArray();
        if (! hash_equals($current['digest'], $acknowledgedDigest)) {
            throw new CmsException(
                CmsError::ImpactChanged,
                'The impact is not the one that you acknowledged. Read it again with cms:impact.',
                details: ['impact' => $current],
            );
        }
        if ($this->blockers === []) {
            return;
        }

        $codes = array_map(fn (Finding $blocker) => $blocker->code, $this->blockers);
        $fields = [];
        foreach ($this->blockers as $blocker) {
            $blocker->field === null || $fields[$blocker->field] ??= $blocker->message;
        }
        throw new CmsException(
            array_intersect($codes, [Finding::PATH_TAKEN, Finding::PATH_RESERVED]) === []
                ? CmsError::ValidationFailed
                : CmsError::PathConflict,
            "The {$this->operation} is blocked: ".implode(' ', array_map(fn (Finding $blocker) => $blocker->message, $this->blockers)),
            $fields,
            ['blockers' => $current['blockers']],
        );
    }
}
