<?php
declare(strict_types=1);

namespace App\Test\TestCase\Config;

use App\Test\TestCase\AppTestCase;

/**
 * The reference club is bilingual like the application: every translated value it carries in
 * English is there in French too. Translated fields have no fallback (`defaultLocale` is empty),
 * so a missing French row is an empty label on a French page, not English. The stroke names
 * were missing for months, and the meet wizard's stroke picker showed blank buttons in French.
 */
class ReferenceDataTranslationsTest extends AppTestCase
{
    private const FILE = ROOT . DS . 'resources' . DS . 'reference-data' . DS . 'riverbend-reference-data.sql';

    public function testEveryEnglishTranslationHasAFrenchOne(): void
    {
        $pattern = '/^INSERT INTO `content_translations` \\(`id`, `locale`, `model`, `foreign_key`, `field`, `content`\\)'
            . " VALUES \\(\\d+,'(\\w+)','(\\w+)',(\\d+),'(\\w+)',/";
        $rows = [];
        foreach ((array)file(self::FILE) as $line) {
            if (preg_match($pattern, (string)$line, $m) === 1) {
                $rows[$m[1]][] = "{$m[2]}.{$m[4]} #{$m[3]}";
            }
        }

        $this->assertNotEmpty($rows['en'] ?? [], 'the file’s translation rows were found');
        $this->assertSame([], array_values(array_diff($rows['en'], $rows['fr'] ?? [])), 'English with no French');
    }
}
