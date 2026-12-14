<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Ai\Task;

use App\Model\Table\AiGlossaryTermsTable;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiRefusedException;
use App\Service\Ai\AiSettings;
use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Task\TranslateFields;
use App\Test\TestCase\AppTestCase;
use Cake\ORM\TableRegistry;

/**
 * Translating a form's fields: what is sent, what comes back, and what is refused
 * (Docs/ai-assistance.md, sections 4.1 to 4.3).
 */
class TranslateFieldsTest extends AppTestCase
{
    private AiGlossaryTermsTable $glossary;

    protected function setUp(): void
    {
        parent::setUp();
        FixtureProvider::reset();
        $this->glossary = TableRegistry::getTableLocator()->get('AiGlossaryTerms');
        $this->glossary->deleteAll([]);
        TableRegistry::getTableLocator()->get('ContentTranslations')->deleteAll(['model' => 'AiGlossaryTerms']);
        TableRegistry::getTableLocator()->get('AiRuns')->deleteAll([]);
    }

    protected function tearDown(): void
    {
        FixtureProvider::reset();
        $this->glossary->deleteAll([]);
        TableRegistry::getTableLocator()->get('ContentTranslations')->deleteAll(['model' => 'AiGlossaryTerms']);
        TableRegistry::getTableLocator()->get('AiRuns')->deleteAll([]);
        parent::tearDown();
    }

    public function testFieldsAreTranslatedAndOnlyTheyAreSent(): void
    {
        FixtureProvider::queue(TranslateFields::FILL, json_encode(['translations' => [
            'name' => 'Souper des Fêtes',
            'description' => '<p>Le souper commence à <strong>{0}</strong>.</p>',
        ]]));

        $out = $this->task()->fill([
            'name' => ['text' => 'Holiday dinner', 'type' => 'text', 'maxlength' => 100],
            'description' => ['text' => '<p>Dinner starts at <strong>{0}</strong>.</p>', 'type' => 'rich'],
            'empty' => ['text' => '  ', 'type' => 'text'],
            'website' => ['text' => 'https://example.invalid', 'type' => 'url'],
        ], 'en', 'fr', null, '/admin/club/events/edit/3');

        $this->assertSame([
            'name' => 'Souper des Fêtes',
            'description' => '<p>Le souper commence à <strong>{0}</strong>.</p>',
        ], $out);

        $request = FixtureProvider::$received[0];
        $sent = json_decode($request->prompt, true);
        $this->assertSame(['name', 'description'], array_keys($sent['fields']), 'empty fields and URLs are not sent');
        $this->assertSame('French (fr)', $sent['to']);
        $this->assertArrayNotHasKey('glossary', $sent, 'no glossary when no term occurs');
        $this->assertSame(['name', 'description'], $request->schema['properties']['translations']['required']);
        $this->assertSame('/admin/club/events/edit/3', $request->recordSource);
    }

    public function testTheGlossaryTermsThatOccurAreSent(): void
    {
        $this->term('heat sheet', 'programme des séries', 'The printed list of heats.');
        $this->term('meet', 'compétition');
        $this->term('practice group', 'groupe d\'entraînement');
        FixtureProvider::queue(TranslateFields::FILL, json_encode(['translations' => [
            'body' => 'Le programme des séries de la compétition est en ligne.',
        ]]));

        $this->task()->fill(['body' => ['text' => 'The meet heat sheet is online.', 'type' => 'textarea']], 'en', 'fr');

        $sent = json_decode(FixtureProvider::$received[0]->prompt, true);
        $this->assertSame([
            ['source' => 'heat sheet', 'target' => 'programme des séries', 'notes' => 'The printed list of heats.'],
            ['source' => 'meet', 'target' => 'compétition', 'notes' => ''],
        ], $sent['glossary'], 'longest first; "practice group" does not occur');
    }

    public function testATermIsMatchedAsAWholeWordOnly(): void
    {
        $this->term('meet', 'compétition');

        $this->assertSame([], $this->glossary->occurringIn('We met at the meeting.', 'en', 'fr'));
        $this->assertCount(1, $this->glossary->occurringIn('The MEET starts at nine.', 'en', 'fr'));
    }

    public function testAnAnswerThatBreaksAPlaceholderIsRefusedWhole(): void
    {
        FixtureProvider::queue(TranslateFields::FILL, json_encode(['translations' => [
            'name' => 'Souper',
            'body' => 'Bonjour {{member.prenom}}',
        ]]));

        $this->expectException(AiRefusedException::class);
        $this->task()->fill([
            'name' => ['text' => 'Dinner', 'type' => 'text'],
            'body' => ['text' => 'Hello {{member.first_name}}', 'type' => 'textarea'],
        ], 'en', 'fr');
    }

    public function testAnAnswerOverTheFieldsLengthIsRefused(): void
    {
        FixtureProvider::queue(TranslateFields::FILL, json_encode(['translations' => ['name' => 'Le grand souper des Fêtes du club']]));

        $this->expectException(AiRefusedException::class);
        $this->task()->fill(['name' => ['text' => 'Holiday dinner', 'type' => 'text', 'maxlength' => 20]], 'en', 'fr');
    }

    public function testASentenceHandedBackUntranslatedIsRefused(): void
    {
        $source = ['text' => 'Bring your own towel please.', 'type' => 'text', 'maxlength' => null];

        $this->assertSame('the source came back untranslated', TranslateFields::problem($source, 'Bring your own  towel please.'));
        $this->assertNull(TranslateFields::problem(['text' => 'Riverbend', 'type' => 'text'], 'Riverbend'), 'a name comes back as it is');
    }

    public function testRichAnswersAreSanitisedAndHeldToTheSourceTags(): void
    {
        $source = ['text' => '<p>Read <a href="/rules">the rules</a>.</p>', 'type' => 'rich'];

        $this->assertSame('HTML structure changed', TranslateFields::problem($source, '<p>Lisez <em><a href="/rules">les règles</a></em>.</p>'));

        FixtureProvider::queue(TranslateFields::FILL, json_encode(['translations' => [
            'body' => '<p>Lisez <a href="/rules" onclick="steal()">les règles</a>.</p>',
        ]]));
        $out = $this->task()->fill(['body' => $source], 'en', 'fr');
        $this->assertStringNotContainsString('onclick', $out['body']);
    }

    public function testNothingToTranslateCallsNothing(): void
    {
        try {
            $this->task()->fill(['name' => ['text' => '<p><br></p>', 'type' => 'rich']], 'en', 'fr');
            $this->fail('An empty form must not be sent.');
        } catch (AiRefusedException $e) {
            $this->assertSame('Nothing to translate.', $e->getMessage());
        }
        $this->assertSame([], FixtureProvider::$received);
    }

    public function testAnUpdateSendsBothSourcesAndTheCurrentTranslation(): void
    {
        FixtureProvider::queue(TranslateFields::UPDATE, json_encode(['translation' => 'Le souper commence à 19 h.']));

        $out = $this->task()->update([
            'old' => 'Dinner starts at 6 pm.',
            'new' => 'Dinner starts at 7 pm.',
            'current' => 'Le souper commence à 18 h.',
            'type' => 'text',
        ], 'en', 'fr');

        $this->assertSame('Le souper commence à 19 h.', $out);
        $sent = json_decode(FixtureProvider::$received[0]->prompt, true);
        $this->assertSame('Dinner starts at 6 pm.', $sent['source_before']);
        $this->assertSame('Dinner starts at 7 pm.', $sent['source_after']);
        $this->assertSame('Le souper commence à 18 h.', $sent['translation_before']);
        $this->assertSame(TranslateFields::UPDATE, FixtureProvider::$received[0]->task);
    }

    private function task(): TranslateFields
    {
        $client = new AiClient(new AiSettings([
            'ai_connection_1_type' => 'fixture',
            'ai_connection_1_model' => 'fixture-model',
            AiSettings::categoryKey('translation') => json_encode(['connection' => 1]),
        ]));

        return new TranslateFields($client, $this->glossary);
    }

    private function term(string $en, string $fr, string $notes = ''): void
    {
        $term = $this->glossary->newEntity([
            'notes' => $notes,
            '_translations' => ['en' => ['term' => $en], 'fr' => ['term' => $fr]],
        ]);
        $this->glossary->saveOrFail($term);
    }
}
