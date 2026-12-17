<?php
declare(strict_types=1);

namespace App\Lib;

/**
 * Swim times as this application stores them: whole centiseconds (hundredths of a second).
 *
 * Every time column holds that unit — results, seeds, splits, records — because it is the
 * resolution a touchpad and a results file both give, and a single unit is what lets a seed be
 * compared with a result or a practice time with a record without anybody remembering to convert.
 * Two columns once held milliseconds and one held both, and each showed up as a time ten times
 * too fast or too slow on some screen.
 *
 * Read with parse(), write with format(); there is no other parser or formatter to keep in step.
 */
final class SwimTime
{
    /** What a results file writes where there is no time to give. */
    private const NO_TIME = ['DQ', 'DSQ', 'NS', 'DNF', 'SCR', 'NT', 'DNS'];

    /** The code a results file wrote in place of a time, or null when it is not one. */
    public static function noTimeCode(?string $text): ?string
    {
        $code = strtoupper(trim((string)$text));

        return in_array($code, self::NO_TIME, true) ? $code : null;
    }

    /**
     * A time as somebody wrote it, in centiseconds; null when there is none or it is not a time.
     *
     * Accepts `h:mm:ss.cc`, `m:ss.cc`, `ss.cc` and whole seconds. A decimal comma is a decimal
     * point — French keyboards and French coaches write `31,25`. Hundredths may be given as one
     * digit (`65.3` is 65.30) and anything past the second digit is dropped, as a touchpad would.
     * Seconds of 60 or more after a minute are refused: `1:75.00` is a typo, not a time.
     */
    public static function parse(?string $text): ?int
    {
        $s = str_replace(',', '.', trim((string)$text));
        if ($s === '' || self::noTimeCode($s) !== null) {
            return null;
        }

        if (preg_match('/^(?:(\d+):)?(\d+):(\d{1,2})(?:\.(\d+))?$/', $s, $m)) {
            $hours   = $m[1] !== '' ? (int)$m[1] : 0;
            $minutes = (int)$m[2];
            $seconds = (int)$m[3];
            if ($seconds >= 60 || ($hours > 0 && $minutes >= 60)) {
                return null;
            }

            return ($hours * 3600 + $minutes * 60 + $seconds) * 100 + self::hundredths($m[4] ?? '');
        }

        if (preg_match('/^(\d+)(?:\.(\d+))?$/', $s, $m)) {
            return (int)$m[1] * 100 + self::hundredths($m[2] ?? '');
        }

        return null;
    }

    /** `1:03.45`, `31.00`, `1:02:03.45` — the way a results sheet prints it. */
    public static function format(?int $centiseconds): ?string
    {
        if ($centiseconds === null) {
            return null;
        }
        $sign = $centiseconds < 0 ? '-' : '';
        $cs   = abs($centiseconds);

        $hundredths = $cs % 100;
        $seconds    = intdiv($cs, 100) % 60;
        $minutes    = intdiv($cs, 6000) % 60;
        $hours      = intdiv($cs, 360000);

        if ($hours > 0) {
            return sprintf('%s%d:%02d:%02d.%02d', $sign, $hours, $minutes, $seconds, $hundredths);
        }
        if ($minutes > 0) {
            return sprintf('%s%d:%02d.%02d', $sign, $minutes, $seconds, $hundredths);
        }

        return sprintf('%s%d.%02d', $sign, $seconds, $hundredths);
    }

    /** A difference between two times, always signed: `+1.42`, `-0.08`, `+0.00`. */
    public static function formatDifference(int $centiseconds): string
    {
        return ($centiseconds < 0 ? '' : '+') . self::format($centiseconds);
    }

    /**
     * Splits from the clock readings at each wall: distance => [lap, cumulative], by distance.
     *
     * A timekeeper reads the clock as the swimmer touches, so what is written down is cumulative;
     * each lap is the difference from the reading before it.
     *
     * @param array<int|string, int> $cumulativeByDistance centiseconds, keyed by metres
     * @return array<string, array{lap: int, cumulative: int}>
     */
    public static function splits(array $cumulativeByDistance): array
    {
        $byDistance = [];
        foreach ($cumulativeByDistance as $metres => $cumulative) {
            $byDistance[(string)(float)$metres] = $cumulative;
        }
        ksort($byDistance, SORT_NUMERIC);

        $splits = [];
        $previous = 0;
        foreach ($byDistance as $metres => $cumulative) {
            $splits[(string)$metres] = ['lap' => $cumulative - $previous, 'cumulative' => $cumulative];
            $previous = $cumulative;
        }

        return $splits;
    }

    private static function hundredths(string $digits): int
    {
        return $digits === '' ? 0 : (int)substr(str_pad($digits, 2, '0'), 0, 2);
    }
}
