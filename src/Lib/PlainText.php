<?php
declare(strict_types=1);

namespace App\Lib;

/**
 * Text reduced to what two spellings of it share, for comparing names of people, meets and places.
 */
final class PlainText
{
    /** Accents folded, punctuation to spaces, single-spaced, lower case. */
    public static function fold(string $text): string
    {
        $ascii = (string)transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $text);

        return trim((string)preg_replace('/[^a-z0-9]+/', ' ', $ascii));
    }
}
