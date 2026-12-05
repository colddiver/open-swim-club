<?php
declare(strict_types=1);

namespace App\Test\TestCase\View;

use App\Test\TestCase\AppTestCase;
use Cake\I18n\Date;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Dates for people are printed with ICU patterns, and in ICU `Y` is not the year.
 *
 * `Y` is the *week-based* year: the year of the week a day belongs to. In the en_CA and fr_CA
 * calendars a week starts on Sunday and the week holding January 1 is week 1, so every day from
 * the last Sunday of December onwards printed as next year. A meet on Monday, December 28, 2026
 * read "Mon, Dec 28, 2027", and the coach's calendar headed December 2026 "December 2027".
 *
 * The calendar year is `y`. (PHP's own `->format('Y')` is the calendar year and is fine; only ICU
 * patterns, the ones given to `i18nFormat()`, are checked here.)
 */
class DatePatternTest extends AppTestCase
{
    /**
     * The failure itself, so the reason for the rule below stays on record.
     */
    public function testTheWeekYearIsNotTheYearAtTheEndOfDecember(): void
    {
        $day = new Date('2026-12-28');

        $this->assertSame('Dec 28, 2027', $day->i18nFormat('MMM d, Y', null, 'en_CA'));
        $this->assertSame('Dec 28, 2026', $day->i18nFormat('MMM d, y', null, 'en_CA'));
    }

    /**
     * No ICU date pattern in the application may use the week-based year.
     */
    public function testNoDatePatternUsesTheWeekBasedYear(): void
    {
        $offenders = [];
        foreach ([ROOT . DS . 'src', ROOT . DS . 'templates', ROOT . DS . 'plugins'] as $dir) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                foreach (token_get_all((string)file_get_contents($file->getPathname())) as $token) {
                    if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING) {
                        continue;
                    }
                    $literal = substr($token[1], 1, -1);
                    if ($this->isIcuDatePattern($literal) && str_contains($literal, 'Y')) {
                        $offenders[] = substr($file->getPathname(), strlen(ROOT) + 1) . ':' . $token[2] . "  '" . $literal . "'";
                    }
                }
            }
        }

        $this->assertSame([], $offenders, "Use 'y' (calendar year), not 'Y' (week-based year), in ICU date patterns");
    }

    /**
     * An ICU pattern, as opposed to a PHP `format()` string: it spells months and weekdays with
     * repeated letters (MMM, EEE, LLL), which PHP's format never does.
     */
    private function isIcuDatePattern(string $literal): bool
    {
        return strlen($literal) <= 60 && preg_match('/MMM|EEE|LLL/', $literal) === 1;
    }
}
