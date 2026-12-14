<?php
declare(strict_types=1);

namespace App\Service\Ai;

/**
 * Checks, in code, on what a model cannot be trusted to keep: placeholders, email tokens, links and
 * the shape of HTML. Each returns null when the answer is fine, or the problem.
 */
final class Guards
{
    /** `{0}`, `{name}`, `%s` placeholders, as many of each as in the source. */
    public static function placeholders(string $source, string $answer): ?string
    {
        return self::counts('/(?<!\{)\{[A-Za-z0-9_]+\}(?!\})|%[sd]/', $source, $answer) ? null : 'placeholders changed';
    }

    /** `{{token}}` email and CMS tokens: none lost, none invented. */
    public static function tokens(string $source, string $answer): ?string
    {
        return self::counts('/\{\{\s*[A-Za-z0-9_.]+\s*\}\}/', $source, $answer) ? null : 'tokens changed';
    }

    /** Link targets and image sources, in HTML or Markdown. */
    public static function links(string $source, string $answer): ?string
    {
        $pattern = '/(?:href|src)\s*=\s*"([^"]*)"|\]\(([^)\s]+)[^)]*\)/i';

        return self::counts($pattern, $source, $answer) ? null : 'links changed';
    }

    /** The same HTML elements in the same numbers: a translation changes words, not structure. */
    public static function htmlSkeleton(string $source, string $answer): ?string
    {
        return self::counts('/<\s*([a-z][a-z0-9]*)\b/i', strtolower($source), strtolower($answer))
            ? null
            : 'HTML structure changed';
    }

    /** All of the above, for a translated field. */
    public static function translation(string $source, string $answer): ?string
    {
        return self::placeholders($source, $answer)
            ?? self::tokens($source, $answer)
            ?? self::links($source, $answer)
            ?? self::htmlSkeleton($source, $answer);
    }

    /** Whether each quote appears in the text, ignoring spacing and case: the model read it there. */
    public static function quotes(array $quotes, string $text): ?string
    {
        $norm = fn(string $s): string => mb_strtolower((string)preg_replace('/\s+/u', ' ', trim($s)));
        $haystack = $norm($text);
        foreach ($quotes as $quote) {
            if (is_string($quote) && $quote !== '' && !str_contains($haystack, $norm($quote))) {
                return 'a quote is not in the text: ' . mb_substr($quote, 0, 60);
            }
        }

        return null;
    }

    private static function counts(string $pattern, string $source, string $answer): bool
    {
        $find = function (string $text) use ($pattern): array {
            preg_match_all($pattern, $text, $m, PREG_SET_ORDER);
            $found = array_map(fn(array $match): string => (string)end($match), $m);
            $counts = array_count_values($found);
            ksort($counts);

            return $counts;
        };

        return $find($source) === $find($answer);
    }
}
