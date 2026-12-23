<?php

namespace App\Services\Cms;

use RuntimeException;

/** The one expected failure of a CMS action. Its texts and details reach the caller. */
final class CmsException extends RuntimeException
{
    /**
     * @param  array<string, string>  $fields  field path => message
     * @param  array<string, mixed>  $details  machine-readable facts, such as current_version
     */
    public function __construct(
        public readonly CmsError $error,
        string $message,
        public readonly array $fields = [],
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    /** @param  array<string, string>  $fields */
    public static function invalid(array $fields, string $message = 'The document is not valid.'): self
    {
        return new self(CmsError::ValidationFailed, $message, $fields);
    }

    public static function notFound(string $what): self
    {
        return new self(CmsError::NotFound, $what.' does not exist.');
    }

    public static function versionConflict(int $expected, int $current): self
    {
        return new self(
            CmsError::VersionConflict,
            "The content changed: expected version {$expected}, current version {$current}. Read it again.",
            details: ['current_version' => $current],
        );
    }
}
