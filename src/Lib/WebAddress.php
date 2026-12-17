<?php
declare(strict_types=1);

namespace App\Lib;

/**
 * An address somebody typed, for the `href` of a link.
 *
 * Escaping does not make `javascript:…` harmless: it is a well-formed address that runs when it is
 * pressed. So an address with a scheme is a web, mail or phone one, or it is not used. One without a
 * scheme (`/calendar`, `#top`) is a place on this site.
 */
final class WebAddress
{
    private const SCHEMES = ['http', 'https', 'mailto', 'tel'];

    public static function allowed(?string $address): bool
    {
        // As a browser reads it: spaces and control characters in and before the scheme are dropped.
        // Decoded first, because older text is stored with its entities and decoded to be shown.
        $read = html_entity_decode((string)$address, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $read = (string)preg_replace('/[\x00-\x20\x7f]+/', '', $read);

        return !preg_match('/^([^\/?#:]*):/', $read, $m) || in_array(strtolower($m[1]), self::SCHEMES, true);
    }

    /** The address of a whole site, `https://www.yourclub.ca`, without a closing slash, or null when it is not one. */
    public static function site(mixed $address): ?string
    {
        $address = is_string($address) ? rtrim(trim($address), '/') : '';

        return preg_match('~^https?://[a-z0-9.-]+(:\d+)?$~i', $address) === 1 ? $address : null;
    }

    /** The address, or '' when it is not one to follow. */
    public static function safe(?string $address): string
    {
        return self::allowed($address) ? trim((string)$address) : '';
    }
}
