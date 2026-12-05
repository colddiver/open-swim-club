<?php
declare(strict_types=1);

namespace Feedback\Service;

/**
 * Takes secrets out of anything the plugin is about to store.
 *
 * Two rules, both narrow on purpose.
 *
 * A URL is kept because it is the most useful thing in a report; its query string is not trusted,
 * because password-reset links, API keys and session tokens all travel there and all end up in a
 * `Referer` eventually.
 *
 * Stack traces are trimmed rather than scrubbed of everything — the argument values are what make
 * a trace worth reading — but any URL inside one goes through the same filter.
 *
 * {@see addresses()} is the exception to the "about to store" rule: it runs on the way *out*, over
 * what the machine API is about to answer with. See `ApiController::briefPayload()`.
 */
class Scrubber
{
    /** Query parameters whose value is never stored. Matched as substrings, case-insensitively. */
    private const SECRET_PARAMS = ['token', 'password', 'passwd', 'secret', 'key', 'auth', 'session', 'signature'];

    private const REDACTED = '[redacted]';

    /** A URL with its dangerous query parameters replaced. */
    public static function url(?string $url, int $limit = 500): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $url = trim($url);
        $parts = explode('?', $url, 2);
        if (count($parts) === 1) {
            return mb_substr($url, 0, $limit);
        }

        [$path, $query] = $parts;
        $pairs = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $pairs[] = self::isSecret($name) ? $name . '=' . self::REDACTED : $name . '=' . $value;
        }

        return mb_substr($path . ($pairs ? '?' . implode('&', $pairs) : ''), 0, $limit);
    }

    /** Scrub URLs appearing anywhere inside a block of text — a trace, a message. */
    public static function text(?string $text, int $limit = 65535): ?string
    {
        if ($text === null || $text === '') {
            return null;
        }

        $scrubbed = preg_replace_callback(
            '~https?://\S+|(?<=\s|^)/\S*\?\S+~',
            fn(array $m): string => (string)self::url($m[0], 2000),
            $text,
        );

        return mb_substr($scrubbed ?? $text, 0, $limit);
    }

    /**
     * Replace anything shaped like an email address.
     *
     * Unlike the two above this one does not run on the way in. A triager reading a report is
     * meant to see what was typed — "the receipt never reached alice@example.org" is the bug —
     * and a person's address in a crash message is how somebody works out which account broke.
     * The machine API is the other case: a token that lives in a CI variable holds one promise,
     * that nothing it reads names anybody, and free prose is where an address arrives without
     * anyone having decided to put it there.
     *
     * The pattern wants a dotted domain, so the `@param` in a stack trace and a `@mention` in a
     * reporter's prose both survive; only what could actually be delivered to is taken out.
     */
    public static function addresses(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }

        return (string)preg_replace(
            '/[^\s<>"\'()\[\]{},;:]+@[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?(?:\.[A-Za-z0-9-]+)+/u',
            self::REDACTED,
            $text,
        );
    }

    private static function isSecret(string $name): bool
    {
        $name = strtolower(rawurldecode($name));
        foreach (self::SECRET_PARAMS as $needle) {
            if (str_contains($name, $needle)) {
                return true;
            }
        }

        return false;
    }
}
