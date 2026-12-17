<?php
declare(strict_types=1);

namespace App\Lib;

use Cake\Chronos\ChronosDate;
use Cake\Chronos\ChronosTime;
use Cake\I18n\Date;
use Cake\I18n\DateTime;
use Cake\I18n\I18n;
use Cake\I18n\Time;
use DateTimeInterface;
use IntlDateFormatter;
use IntlDatePatternGenerator;

/**
 * Days and times as the reader's language writes them: "Jan 5, 7:30 PM", "5 janv., 19:30".
 *
 * A pattern such as 'MMM d, y' names its months in French and keeps them in the English order. Here
 * the caller says which parts to show and the language puts them in order.
 */
final class LocalDate
{
    /**
     * The parts asked for, in the language's order.
     *
     * @param string $parts An ICU skeleton: 'MMMd', 'yMMMMEEEEd'; 'jm' is the time, 12 or 24 hours.
     */
    public static function parts(ChronosDate|ChronosTime|DateTimeInterface|null $when, string $parts): string
    {
        if ($when === null) {
            return '';
        }
        $pattern = (new IntlDatePatternGenerator(I18n::getLocale()))->getBestPattern($parts);

        return (string)self::typed($when)->i18nFormat($pattern !== false ? $pattern : IntlDateFormatter::MEDIUM);
    }

    /** The day alone, whatever the value holds besides. */
    public static function day(
        ChronosDate|DateTimeInterface|null $when,
        int $length = IntlDateFormatter::MEDIUM,
    ): string {
        if ($when === null) {
            return '';
        }
        $when = self::typed($when);

        return (string)($when instanceof DateTime
            ? $when->i18nFormat([$length, IntlDateFormatter::NONE])
            : $when->i18nFormat($length));
    }

    /** The day and the time, without the seconds and the time zone. */
    public static function moment(?DateTimeInterface $when, int $length = IntlDateFormatter::MEDIUM): string
    {
        return $when === null
            ? ''
            : (string)DateTime::parse($when)->i18nFormat([$length, IntlDateFormatter::SHORT]);
    }

    /** The time of day. */
    public static function time(ChronosTime|DateTimeInterface|null $when): string
    {
        return $when === null ? '' : (string)(new Time($when))->i18nFormat(IntlDateFormatter::SHORT);
    }

    private static function typed(ChronosDate|ChronosTime|DateTimeInterface $when): Date|Time|DateTime
    {
        return match (true) {
            $when instanceof Date, $when instanceof Time, $when instanceof DateTime => $when,
            $when instanceof ChronosDate => new Date($when),
            $when instanceof ChronosTime => new Time($when),
            default => new DateTime($when),
        };
    }
}
