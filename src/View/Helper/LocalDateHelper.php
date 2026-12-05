<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\View\Helper;

/**
 * Locale-aware date formatting that does not care whether it was handed a Date
 * or a DateTime.
 *
 * Cake\I18n\DateTime::i18nFormat() accepts a [dateFormat, timeFormat] pair;
 * Cake\I18n\Date::i18nFormat() accepts only a scalar and throws a TypeError on
 * the pair. So the obvious "format the day, never the time" spelling --
 * i18nFormat([MEDIUM, NONE]) -- works on one and fatals on the other, and which
 * one a column produces is not visible at the call site. That has now taken two
 * screens down after passing review, so the branch lives here instead of being
 * rewritten from memory each time.
 */
class LocalDateHelper extends Helper
{
    /**
     * The day, in the page's language: "7 sept. 2026".
     */
    public function day(mixed $value, int $format = \IntlDateFormatter::MEDIUM): string
    {
        if (!$value instanceof \Cake\I18n\Date && !$value instanceof \Cake\I18n\DateTime) {
            return '';
        }

        // A lone constant sets the time format too, so a DateTime needs the pair
        // to suppress it; a Date rejects the pair outright.
        return $value instanceof \Cake\I18n\Date
            ? (string)$value->i18nFormat($format)
            : (string)$value->i18nFormat([$format, \IntlDateFormatter::NONE]);
    }

    /**
     * The day and the time: "7 sept. 2026, 12:44".
     */
    public function dayTime(
        mixed $value,
        int $dateFormat = \IntlDateFormatter::MEDIUM,
        int $timeFormat = \IntlDateFormatter::SHORT
    ): string {
        if (!$value instanceof \Cake\I18n\Date && !$value instanceof \Cake\I18n\DateTime) {
            return '';
        }

        return $value instanceof \Cake\I18n\Date
            ? (string)$value->i18nFormat($dateFormat)
            : (string)$value->i18nFormat([$dateFormat, $timeFormat]);
    }
}
