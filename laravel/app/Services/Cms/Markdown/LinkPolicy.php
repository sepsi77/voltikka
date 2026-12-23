<?php

namespace App\Services\Cms\Markdown;

use App\Services\Cms\Documents\Field;

/**
 * Which link destinations a document can hold. It is an allow-list: a destination that matches no
 * form is refused, so javascript:, data: and protocol-relative links need no rule of their own.
 */
final class LinkPolicy
{
    public const FORMS = [
        'https://host/… or http://host/…',
        'mailto:name@host',
        '/path on this site',
        '#anchor on this page',
        'cms:<content-id> or cms:<content-id>#anchor (follows the current URL of that content)',
    ];

    private const MANAGED = '/\Acms:('.Field::ID_PATTERN.')(#[a-z0-9-]+)?\z/';

    /** @return string|null the reason why the destination is refused */
    public static function problem(string $href): ?string
    {
        $allowed = preg_match('/[\x00-\x20\x7F\\\\]/', $href) === 0 && (
            preg_match(self::MANAGED, $href) === 1
            // One leading slash: browsers read // as another host.
            || preg_match('~\A/(?!/)~', $href) === 1
            || preg_match('~\A#[^#]+\z~', $href) === 1
            // No user name before the host: https://voltikka.fi@example.com opens example.com.
            || preg_match('~\Ahttps?://[^/?#@:]+(?::\d+)?(?:[/?#]|\z)~i', $href) === 1
            || preg_match('~\Amailto:[^@?]+@[^@]+\z~i', $href) === 1
        );

        return $allowed ? null : 'This link destination is not allowed. Use '.implode(', ', self::FORMS).'.';
    }

    public static function managedId(string $href): ?string
    {
        return preg_match(self::MANAGED, $href, $match) === 1 ? $match[1] : null;
    }

    /** The fragment of a managed link with its "#", or an empty string. */
    public static function managedFragment(string $href): string
    {
        return preg_match(self::MANAGED, $href, $match) === 1 ? ($match[2] ?? '') : '';
    }
}
