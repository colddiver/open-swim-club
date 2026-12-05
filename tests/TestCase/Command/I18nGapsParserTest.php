<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use App\Command\I18nGapsCommand;
use App\Test\TestCase\AppTestCase;
use ReflectionMethod;

/**
 * `i18n_gaps` reads a catalogue the way msgfmt does.
 *
 * It keyed entries on the msgid alone and split them at blank lines. So `__x('software', 'Package')`
 * passed on the strength of the plain `Package`, and a `msgctxt` orphaned by a deleted entry quietly
 * took over the entry below it -- "Not activated" showed in English on every member's record while
 * the gate reported nothing missing (October 2026).
 */
class I18nGapsParserTest extends AppTestCase
{
    private string $po;

    protected function setUp(): void
    {
        parent::setUp();
        $this->po = TMP . 'i18n_gaps_parser_test.po';
    }

    protected function tearDown(): void
    {
        if (is_file($this->po)) {
            unlink($this->po);
        }
        parent::tearDown();
    }

    public function testAContextIsPartOfTheKey(): void
    {
        $entries = $this->parse(<<<'PO'
            msgid "Open"
            msgstr "Ouvert"

            msgctxt "verb"
            msgid "Open"
            msgstr "Ouvrir"
            PO);

        $this->assertSame('Ouvert', $entries['Open']['msgstr']);
        $this->assertSame('Ouvrir', $entries["verb\x04Open"]['msgstr']);
    }

    public function testAnOrphanedContextTakesTheNextEntryAsMsgfmtDoes(): void
    {
        $entries = $this->parse(<<<'PO'
            msgctxt "software"

            msgid "Not activated"
            msgstr "Non activé"
            PO);

        $this->assertArrayNotHasKey('Not activated', $entries);
        $this->assertArrayHasKey("software\x04Not activated", $entries);
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function parse(string $po): array
    {
        file_put_contents($this->po, $po . "\n");

        /** @var array<string, array<string, string>> */
        return (new ReflectionMethod(I18nGapsCommand::class, 'parse'))->invoke(new I18nGapsCommand(), $this->po);
    }
}
