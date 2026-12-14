<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Ai\Task;

use App\Command\AiTranslateCatalogueCommand;
use App\Command\I18nGapsCommand;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiSettings;
use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Task\TranslateCatalogue;
use App\Test\TestCase\AppTestCase;
use Cake\ORM\TableRegistry;
use ReflectionMethod;

/**
 * Drafting interface strings into a catalogue, marked fuzzy (Docs/ai-assistance.md, section 4.4).
 */
class TranslateCatalogueTest extends AppTestCase
{
    private string $po;

    protected function setUp(): void
    {
        parent::setUp();
        FixtureProvider::reset();
        TableRegistry::getTableLocator()->get('AiRuns')->deleteAll(['task' => TranslateCatalogue::TASK]);
        $this->po = TMP . 'ai_translate_catalogue_test.po';
    }

    protected function tearDown(): void
    {
        FixtureProvider::reset();
        TableRegistry::getTableLocator()->get('AiRuns')->deleteAll(['task' => TranslateCatalogue::TASK]);
        if (is_file($this->po)) {
            unlink($this->po);
        }
        parent::tearDown();
    }

    public function testEachStringIsCheckedOnItsOwn(): void
    {
        FixtureProvider::queue(TranslateCatalogue::TASK, json_encode(['translations' => [
            '1' => 'Enregistrer {0}',
            '2' => 'Bonjour',
            '3' => ['one' => '{0} nageur', 'other' => '{0} nageurs'],
        ]]));

        $result = $this->task()->translate([
            ['msgid' => 'Save {0}'],
            ['msgid' => 'Hello {{member.first_name}}'],
            ['msgid' => '{0} swimmer', 'plural' => '{0} swimmers'],
        ], 'en', 'fr', ['Save' => 'Enregistrer']);

        $this->assertSame([0 => 'Enregistrer {0}', 2 => ['{0} nageur', '{0} nageurs']], $result['done']);
        $this->assertSame([1 => 'tokens changed'], $result['failed'], 'one bad string does not spoil its batch');

        $sent = json_decode(FixtureProvider::$received[0]->prompt, true);
        $this->assertSame('{0} swimmers', $sent['strings']['3']['plural']);
        $this->assertSame([['text' => 'Save', 'translation' => 'Enregistrer']], $sent['examples']);
        $this->assertSame(['one', 'other'], FixtureProvider::$received[0]->schema['properties']['translations']['properties']['3']['required']);
    }

    public function testAPluralNeedsBothForms(): void
    {
        $item = ['msgid' => '{0} lane', 'plural' => '{0} lanes'];

        $this->assertSame('no plural forms', TranslateCatalogue::problem($item, '{0} couloirs'));
        $this->assertSame('empty answer', TranslateCatalogue::problem($item, ['one' => '{0} couloir', 'other' => ' ']));
        $this->assertNull(TranslateCatalogue::problem($item, ['one' => '{0} couloir', 'other' => '{0} couloirs']));
    }

    public function testAMissingEntryIsAnyTemplateEntryTheCatalogueLacks(): void
    {
        $pot = [
            '' => ['msgid' => ''],
            'Open' => ['msgid' => 'Open'],
            "verb\x04Open" => ['msgctxt' => 'verb', 'msgid' => 'Open'],
            '{0} heat' => ['msgid' => '{0} heat', 'msgid_plural' => '{0} heats'],
        ];
        $po = ['Open' => ['msgid' => 'Open', 'msgstr' => 'Ouvert']];

        $this->assertSame([
            ['msgid' => 'Open', 'plural' => null, 'context' => 'verb'],
            ['msgid' => '{0} heat', 'plural' => '{0} heats', 'context' => null],
        ], AiTranslateCatalogueCommand::missing($pot, $po));
    }

    public function testExamplesAreTheReviewedEntriesThatShareWords(): void
    {
        $po = [
            'Save the season' => ['msgid' => 'Save the season', 'msgstr' => 'Enregistrer la saison'],
            'Season closed' => ['msgid' => 'Season closed', 'msgstr' => 'Saison fermée', 'flags' => 'fuzzy'],
            'Delete user' => ['msgid' => 'Delete user', 'msgstr' => 'Supprimer l\'utilisateur'],
        ];

        $this->assertSame(
            ['Save the season' => 'Enregistrer la saison'],
            AiTranslateCatalogueCommand::examples($po, [['msgid' => 'Season starts', 'plural' => null, 'context' => null]]),
            'a fuzzy entry is a draft, not an example',
        );
    }

    public function testADraftIsWrittenFuzzyAndReadBackAsUntranslated(): void
    {
        // A header as every real catalogue has: msgfmt needs the charset and the plural rule.
        file_put_contents($this->po, implode("\n", [
            'msgid ""',
            'msgstr ""',
            '"Content-Type: text/plain; charset=UTF-8\\n"',
            '"Plural-Forms: nplurals=2; plural=(n > 1);\\n"',
            '',
            'msgid "Open"',
            'msgstr "Ouvert"',
            '',
        ]));
        file_put_contents($this->po, "\n" . AiTranslateCatalogueCommand::entry(
            ['msgid' => "Say \"hi\"\nthen go", 'context' => 'greeting'],
            "Dites « salut »\npuis partez",
        ) . AiTranslateCatalogueCommand::entry(
            ['msgid' => '{0} heat', 'plural' => '{0} heats'],
            ['{0} série', '{0} séries'],
        ), FILE_APPEND);

        $parse = new ReflectionMethod(I18nGapsCommand::class, 'parse');
        $translated = new ReflectionMethod(I18nGapsCommand::class, 'isTranslated');
        $command = new I18nGapsCommand();
        $entries = $parse->invoke($command, $this->po);

        $greeting = $entries["greeting\x04Say \"hi\"\nthen go"];
        $this->assertSame("Dites « salut »\npuis partez", $greeting['msgstr']);
        $this->assertTrue(I18nGapsCommand::isFuzzy($greeting));
        $this->assertFalse($translated->invoke($command, $greeting), 'a draft counts as a gap');
        $this->assertSame('{0} séries', $entries['{0} heat']['msgstr[1]']);
        $this->assertTrue($translated->invoke($command, $entries['Open']), 'the flag does not leak onto other entries');

        if (trim((string)shell_exec('command -v msgfmt')) === '') {
            return; // gettext is in the image; a bare machine checks the rest
        }
        exec('msgfmt --check -o /dev/null ' . escapeshellarg($this->po) . ' 2>&1', $out, $code);
        $this->assertSame(0, $code, 'msgfmt accepts what was written: ' . implode("\n", $out));
    }

    private function task(): TranslateCatalogue
    {
        return new TranslateCatalogue(new AiClient(new AiSettings([
            'ai_connection_1_type' => 'fixture',
            'ai_connection_1_model' => 'fixture-model',
            AiSettings::categoryKey('translation') => json_encode(['connection' => 1]),
        ])));
    }
}
