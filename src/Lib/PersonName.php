<?php
declare(strict_types=1);

namespace App\Lib;

/**
 * Deciding whether two written names are one person.
 *
 * Extracted so the duplicate-account finder and the guest-attendance matcher answer the question
 * the same way. They are asking it about different things -- two accounts, or a name a coach typed
 * against a swimmer who has since registered -- but "Margot Fontaine" and "Margot Elise Fontaine" have
 * to be the same person on both screens or one of them is wrong.
 */
final class PersonName
{
    /** Accent-folded, punctuation-stripped, single-spaced lower case. */
    public static function normalise(string $value): string
    {
        $value = (string)transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', trim($value));
        $value = preg_replace('/[^a-z0-9 ]+/', ' ', $value) ?? '';

        return trim(preg_replace('/\s+/', ' ', $value) ?? '');
    }

    /** The two names, normalised, are character-for-character the same. */
    public static function same(string $a, string $b): bool
    {
        $a = self::normalise($a);

        return $a !== '' && $a === self::normalise($b);
    }

    /**
     * Close enough to be the same person: a middle name, a dropped hyphen, or a typo.
     *
     * A middle name is not a different person. "Margot Fontaine" and "Margot Elise Fontaine" are six
     * edits apart, so no character-distance test says so; comparing the *sets* of name parts does,
     * and that is also what catches a name written with and without a hyphenated half. Failing
     * that, a typo: one character out in each half, no more.
     */
    public static function nearlyTheSame(
        string $firstA,
        string $lastA,
        string $firstB,
        string $lastB,
    ): bool {
        $firstA = self::normalise($firstA);
        $firstB = self::normalise($firstB);
        $lastA = self::normalise($lastA);
        $lastB = self::normalise($lastB);

        if ($firstA === '' || $firstB === '' || $lastA === '' || $lastB === '') {
            return false;
        }

        $partsA = array_filter(explode(' ', $firstA . ' ' . $lastA));
        $partsB = array_filter(explode(' ', $firstB . ' ' . $lastB));
        [$fewer, $more] = count($partsA) <= count($partsB) ? [$partsA, $partsB] : [$partsB, $partsA];
        if (count($fewer) >= 2 && !array_diff($fewer, $more)) {
            return true;
        }

        $sameFirst = $firstA === $firstB || levenshtein($firstA, $firstB) <= 1;
        $sameLast = $lastA === $lastB || levenshtein($lastA, $lastB) <= 1;

        return $sameFirst && $sameLast;
    }

    /**
     * Split a name somebody typed as one string into a first and a last half.
     *
     * A coach adding a guest types whatever they heard at the side of the pool -- "Jo", "Jo Smith",
     * "jo smith-brown". Everything before the last space is the first half, which is the reading
     * that keeps "Anne Marie Tremblay" together.
     *
     * @return array{0: string, 1: string}
     */
    public static function split(string $written): array
    {
        $parts = preg_split('/\s+/', trim($written)) ?: [];
        if (count($parts) < 2) {
            return [trim($written), ''];
        }
        $last = array_pop($parts);

        return [implode(' ', $parts), $last];
    }
}
