<?php
declare(strict_types=1);

namespace App\Service\Workouts;

/**
 * Count a coach's workout shorthand: the total distance, and the total of its send-off intervals
 * (Docs/ai-assistance.md, section 8: the structured workout a model makes of it must add up to the
 * same). This is the check, so it is written by hand and never by the model, and it refuses
 * rather than guesses: null means "could not be counted", and the draft is then refused.
 *
 * What it reads, case and spacing aside:
 *
 *   400 free                     400 m
 *   10x100 fr @1:40 desc 1-5     1,000 m; ten send-offs of 1:40
 *   4 × 50 kick @:55             200 m (×, x and * all mean "times")
 *   3x(4x50 @1:00, 100 easy)     900 m; twelve send-offs of 1:00
 *   4x100 (25 kick/75 swim)      400 m: brackets after a distance break it down, not add to it
 *   3 rounds:                    the indented lines under it, three times
 *     200 pull
 *     4x50 @:50
 *   200 r:20 / 200 rest 0:20     a rest, which is not a send-off
 *   6x50 on 50 / 6x50 @ 50       300 m on 50 seconds: a bare number after "on" or "@" is a send-off
 *   @ 75% / HR 150 / hold 1:15   how hard or how fast to swim, neither a distance nor a send-off
 *
 * A distance is a whole number of lengths of a 25 m pool (25 to 10,000), so "desc 1-5" and
 * "odds 1:30" count nothing. A multiplier with nothing after it to multiply cannot be counted.
 */
final class ShorthandTotals
{
    /**
     * @return array{distance: int, intervals: int}|null Metres, and seconds of send-off in all.
     */
    public static function count(string $shorthand): ?array
    {
        $normalised = self::normalise($shorthand);
        // A range of repetitions ("3-4x") has no one total; read as anything, it would be wrong.
        if (preg_match('/^\s*(?:[-•*]\s*)?\d+\s*-\s*\d+\s*(?:x|rounds?|times|fois|tours?)\b/mu', $normalised)) {
            return null;
        }
        $normalised = self::withoutEffort($normalised);
        // "@ 130" is 1:30 to one coach and 130 seconds to another.
        if (preg_match("/(?:@|\bon\b)\s*\d{3,}\b(?!\s*[x:'])/u", $normalised)) {
            return null;
        }
        $text = self::blocks($normalised);
        $tokens = self::tokens($text);
        $at = 0;
        $totals = self::sequence($tokens, $at, false);
        if ($totals === null || $at < count($tokens) || $totals['distance'] <= 0) {
            return null;
        }

        return $totals;
    }

    private static function normalise(string $text): string
    {
        $text = mb_strtolower($text);
        $text = str_replace(['×', '✕', '–', '—', '[', ']', '{', '}'], ['x', 'x', '-', '-', '(', ')', '(', ')'], $text);
        // "4 * 50" and "4x 50" and "4 x50" are all "4 x 50".
        $text = (string)preg_replace('/(\d)\s*[x*]\s*(?=[\d(])/u', '$1 x ', $text);

        return $text;
    }

    /**
     * "3 rounds:" (or "3x:", "3 times:", "3 fois :", "3 tours :") over the lines indented under it becomes "3 x ( … )".
     */
    private static function blocks(string $text): string
    {
        $lines = preg_split('/\R/u', $text) ?: [];
        $out = [];
        $n = count($lines);
        for ($i = 0; $i < $n; $i++) {
            if (!preg_match('/^(\s*)(\d+)\s*(?:x|rounds?|times|fois|tours?)\s*:?\s*$/u', $lines[$i], $m)) {
                $out[] = $lines[$i];
                continue;
            }
            $indent = strlen($m[1]);
            $body = [];
            while ($i + 1 < $n && self::isUnder($lines[$i + 1], $indent)) {
                $body[] = $lines[++$i];
            }
            $out[] = $m[2] . ' x (' . implode(' , ', $body) . ')';
        }

        return implode("\n", $out);
    }

    private static function isUnder(string $line, int $indent): bool
    {
        if (trim($line) === '') {
            return false;
        }
        preg_match('/^(\s*)([-•*]\s*)?/u', $line, $m);

        return strlen($m[1]) > $indent || ($m[2] ?? '') !== '';
    }

    /**
     * Numbers, times, "x", brackets and item separators; words are dropped.
     *
     * @return list<array{0: string, 1: int}>
     */
    private static function tokens(string $text): array
    {
        // "on 50" and "@ 75" are seconds.
        $text = (string)preg_replace_callback(
            '/(@|\bon\b)\s*(\d{2})\b(?!\s*[x:\']|\.\d)/u',
            fn(array $m): string => sprintf('%s %d:%02d', $m[1], intdiv((int)$m[2], 60), (int)$m[2] % 60),
            $text,
        );
        // "0:20 rest" reads as "rest 0:20", so a rest written after its time is not a send-off.
        $text = (string)preg_replace('/((?:\d{1,2})?:\d{2})\s*r(?:est)?\b/u', 'rest $1', $text);
        $pattern = '/(?<rest>\br(?:est)?\s*(?:\d{0,2}:\d{2}|\d{1,3}\b))'
            . '|(?<at>@|\bon\b)'
            . '|(?<time>(?<tm>\d{1,2})?:(?<ts>\d{2}))'
            . '|(?<num>\d+)'
            . '|(?<x>\bx(?=\s*\d)|\bx\b)'
            . '|(?<word>[a-zà-ÿ]+)'
            . '|(?<open>\()|(?<close>\))'
            . '|(?<sep>[,;+\n])/u';
        if (!preg_match_all($pattern, $text, $all, PREG_SET_ORDER)) {
            return [];
        }
        $tokens = [];
        foreach ($all as $m) {
            if (($m['rest'] ?? '') !== '') {
                $tokens[] = ['rest', 0];
            } elseif (($m['at'] ?? '') !== '') {
                $tokens[] = ['at', 0];
            } elseif (($m['time'] ?? '') !== '') {
                $tokens[] = ['time', (int)($m['tm'] ?? 0) * 60 + (int)$m['ts']];
            } elseif (($m['num'] ?? '') !== '') {
                $tokens[] = ['num', (int)$m['num']];
            } elseif (($m['x'] ?? '') !== '') {
                $tokens[] = ['x', 0];
            } elseif (($m['word'] ?? '') !== '') {
                $tokens[] = ['word', 0];
            } elseif (($m['open'] ?? '') !== '') {
                $tokens[] = ['(', 0];
            } elseif (($m['close'] ?? '') !== '') {
                $tokens[] = [')', 0];
            } else {
                $tokens[] = ['sep', 0];
            }
        }

        return $tokens;
    }

    /**
     * The text without the numbers that say how hard or how fast a set is swum: a percentage, a heart
     * rate, a pace to hold. Read as distances they were added to the total.
     */
    private static function withoutEffort(string $text): string
    {
        $number = '\d+(?::\d{2})?(?:\s*-\s*\d+(?::\d{2})?)?';

        return (string)preg_replace([
            '/@?[ \t]*' . $number . '\s*%/u',
            '/\b(?:hr|fc|heart\s+rate|hold(?:ing)?|tenir)\s*[:@]?\s*' . $number . '\b/u',
            '/\b' . $number . '\s*bpm\b/u',
            // Not "8x50 pace", which is eight fifties at it.
            '/(?:@|\b(?:on|at)\b)\s*' . $number . '\s*pace\b/u',
        ], ' ', $text);
    }

    /**
     * Items until the end, or until the closing bracket of a group.
     *
     * @param list<array{0: string, 1: int}> $t
     * @return array{distance: int, intervals: int}|null
     */
    private static function sequence(array $t, int &$at, bool $inGroup): ?array
    {
        $distance = 0;
        $intervals = 0;
        $end = count($t);
        while ($at < $end) {
            [$kind, $value] = $t[$at];
            if ($kind === ')') {
                if (!$inGroup) {
                    return null;
                }

                return ['distance' => $distance, 'intervals' => $intervals];
            }
            if ($kind === 'num' && ($t[$at + 1][0] ?? '') === 'x') {
                $times = $value;
                $at += 2;
                if (($t[$at][0] ?? '') === '(') {
                    $at++;
                    $group = self::sequence($t, $at, true);
                    if ($group === null || ($t[$at][0] ?? '') !== ')') {
                        return null;
                    }
                    $at++;
                    // A send-off after a group ("3x(...) @5:00") is one per round.
                    [$sendOff, $more] = self::tail($t, $at);
                    $distance += $times * $more * $group['distance'];
                    $intervals += $times * $more * ($group['intervals'] + $sendOff);
                    continue;
                }
                if (($t[$at][0] ?? '') !== 'num' || !self::isDistance($t[$at][1])) {
                    return null;
                }
                $length = $t[$at][1];
                $at++;
                [$sendOff, $more] = self::tail($t, $at);
                $distance += $times * $more * $length;
                $intervals += $times * $more * $sendOff;
                continue;
            }
            if ($kind === 'num' && self::isDistance($value)) {
                $at++;
                [$sendOff, $more] = self::tail($t, $at);
                $distance += $more * $value;
                $intervals += $more * $sendOff;
                continue;
            }
            if ($kind === '(') {
                $at++;
                $group = self::sequence($t, $at, true);
                if ($group === null || ($t[$at][0] ?? '') !== ')') {
                    return null;
                }
                $at++;
                [$sendOff, $more] = self::tail($t, $at);
                $distance += $more * $group['distance'];
                $intervals += $more * ($group['intervals'] + $sendOff);
                continue;
            }
            if ($kind === 'x') {
                // "x" with no number before it: "x4" after a set, say. Not counted, so refused.
                return null;
            }
            $at++;
        }

        return $inGroup ? null : ['distance' => $distance, 'intervals' => $intervals];
    }

    /**
     * After an item's distance: its send-off and a trailing multiplier ("100 free x4"), skipping
     * words, rests and a bracketed breakdown, up to the next item.
     *
     * @param list<array{0: string, 1: int}> $t
     * @return array{0: int, 1: int} The send-off in seconds (0 when none), and the multiplier.
     */
    private static function tail(array $t, int &$at): array
    {
        $sendOff = 0;
        $times = 1;
        $end = count($t);
        while ($at < $end) {
            [$kind, $value] = $t[$at];
            if ($kind === 'sep') {
                $at++;

                return [$sendOff, $times];
            }
            $next = $t[$at + 1][0] ?? '';
            if ($kind === ')' || ($kind === 'num' && (self::isDistance($value) || $next === 'x'))) {
                return [$sendOff, $times];
            }
            if ($kind === 'x' && $next === 'num' && $times === 1) {
                $times = $t[$at + 1][1];
                $at += 2;
                continue;
            }
            if ($kind === '(') {
                self::skipGroup($t, $at);
                continue;
            }
            if ($kind === 'at' && ($t[$at + 1][0] ?? '') === 'time') {
                $sendOff = $sendOff ?: $t[$at + 1][1];
                $at += 2;
                continue;
            }
            if ($kind === 'time') {
                // A bare time after an item is its send-off: "10x100 1:40".
                $sendOff = $sendOff ?: $value;
            }
            $at++;
        }

        return [$sendOff, $times];
    }

    /**
     * @param list<array{0: string, 1: int}> $t
     */
    private static function skipGroup(array $t, int &$at): void
    {
        $depth = 0;
        $end = count($t);
        do {
            $kind = $t[$at][0];
            $depth += $kind === '(' ? 1 : ($kind === ')' ? -1 : 0);
            $at++;
        } while ($depth > 0 && $at < $end);
    }

    private static function isDistance(int $value): bool
    {
        return $value >= 25 && $value <= 10000 && $value % 25 === 0;
    }
}
