<?php
declare(strict_types=1);

namespace App\Lib;

use Cake\I18n\Time;
use DateTimeImmutable;
use IntlDateFormatter;
use Throwable;

/**
 * A time of day kept as text inside a saved document (a heat sheet), said in the reader's language.
 *
 * Saved as 24-hour `H:i`. Sheets made before that say it as the language of whoever made them did:
 * "9:05 AM" is read too, and what cannot be read is shown as it is.
 */
final class ClockTime
{
    public static function say(?string $time): string
    {
        $time = trim((string)$time);
        if ($time === '') {
            return '';
        }
        try {
            // The narrow space some languages put before "AM" is one the parser does not know.
            $read = new Time(new DateTimeImmutable(str_replace("\u{202F}", ' ', $time)));
        } catch (Throwable) {
            return $time;
        }

        return (string)$read->i18nFormat(IntlDateFormatter::SHORT);
    }

    /** From seconds after midnight. */
    public static function fromSeconds(int $seconds): string
    {
        return sprintf('%02d:%02d', intdiv($seconds, 3600) % 24, intdiv($seconds % 3600, 60));
    }
}
