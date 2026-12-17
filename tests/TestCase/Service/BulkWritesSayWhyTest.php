<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Test\TestCase\AppTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * updateAll() and deleteAll() leave the behaviours behind, Change History among them. One that does it on
 * purpose says so just above, in a comment that names Change History; the rest save or delete entities.
 */
class BulkWritesSayWhyTest extends AppTestCase
{
    private const ABOVE = 12;

    public function testEveryBulkWriteSaysWhyItIsNotInTheHistory(): void
    {
        $silent = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APP)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $lines = explode("\n", (string)file_get_contents($file->getPathname()));
            foreach ($lines as $i => $line) {
                if (!preg_match('/->(updateAll|deleteAll)\(/', $line)) {
                    continue;
                }
                $above = implode("\n", array_slice($lines, max(0, $i - self::ABOVE), min($i, self::ABOVE)));
                if (!preg_match('~^\s*(//|/?\*).*Change History~m', $above)) {
                    $silent[] = substr($file->getPathname(), strlen(APP)) . ':' . ($i + 1);
                }
            }
        }

        $this->assertSame([], $silent);
    }
}
