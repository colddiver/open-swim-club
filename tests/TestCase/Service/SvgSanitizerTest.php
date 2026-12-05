<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\SvgSanitizer;
use App\Test\TestCase\AppTestCase;

/**
 * An uploaded SVG has its executable parts stripped (audit finding F7).
 */
class SvgSanitizerTest extends AppTestCase
{
    /**
     * @var list<string>
     */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $f) {
            if (is_file($f)) {
                unlink($f);
            }
        }
        parent::tearDown();
    }

    public function testScriptAndHandlersAreStripped(): void
    {
        $path = $this->write(
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script>'
            . '<rect width="10" height="10" onload="steal()"/></svg>',
        );
        $this->assertTrue(SvgSanitizer::cleanFile($path));

        $clean = (string)file_get_contents($path);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('onload', $clean);
        $this->assertStringContainsString('<rect', $clean, 'the drawing survives');
    }

    public function testANonSvgIsRejected(): void
    {
        $path = $this->write('this is not an svg at all');
        $this->assertFalse(SvgSanitizer::cleanFile($path));
    }

    public function testACleanSvgIsAcceptedUnchangedInMeaning(): void
    {
        $path = $this->write('<svg xmlns="http://www.w3.org/2000/svg"><circle cx="5" cy="5" r="4"/></svg>');
        $this->assertTrue(SvgSanitizer::cleanFile($path));
        $this->assertStringContainsString('<circle', (string)file_get_contents($path));
    }

    private function write(string $svg): string
    {
        $path = tempnam(sys_get_temp_dir(), 'svgtest') . '.svg';
        file_put_contents($path, $svg);
        $this->files[] = $path;

        return $path;
    }
}
