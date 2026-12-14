<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Task\TranslateFields;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The translate buttons on forms and the glossary screens (Docs/ai-assistance.md, section 4): who
 * may call them, what they answer, and that the buttons appear only when AI translation is on.
 */
class AiTranslationsTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9a180000-0000-4000-8000-000000000001';
    private const MEMBER = '9a180000-0000-4000-8000-000000000002';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        foreach ([self::ADMIN => ['tr-admin', 'user'], self::MEMBER => ['tr-member', 'user']] as $id => [$name, $role]) {
            $c->insert('users', [
                'id' => $id, 'username' => $name, 'email' => $name . '@example.test', 'password' => 'x',
                'role' => $role, 'is_superuser' => 0, 'active' => 1, 'first_name' => 'Tr', 'last_name' => 'Tester',
                'info_confirmed_at' => '2026-01-01 00:00:00', 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en","fr"]']);
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testWithAiOffTheFormHasNoButtonsAndTheEndpointSaysSo(): void
    {
        $this->signIn(self::ADMIN);
        $this->get('/admin/ai-glossary-terms/add');
        $this->assertResponseOk();
        $this->assertResponseContains('data-ai-field="term"', 'inputs are marked either way');
        $this->assertResponseNotContains('ai-translate-config');
        $this->assertResponseNotContains('data-ai-translate-one');

        $this->postJson('/admin/ai-translations/fill', ['from' => 'en', 'to' => 'fr', 'fields' => ['term' => ['text' => 'Meet', 'type' => 'text']]]);
        $this->assertResponseCode(503);
        $this->assertSame(false, $this->json()['ok']);
        $this->assertSame([], FixtureProvider::$received);
    }

    #[WithoutErrorHandler]
    public function testWithAiOnTheFormOffersTheButtons(): void
    {
        $this->connect();
        $this->signIn(self::ADMIN);
        $this->get('/admin/ai-glossary-terms/add');
        $this->assertResponseOk();
        $this->assertResponseContains('id="ai-translate-config"');
        $this->assertResponseContains('data-ai-translate-one="term-fr"');
        $this->assertResponseContains('data-ai-translate-one="term-en"', 'a French writer fills the English from it');
        $this->assertResponseContains('/js/ai-translate.js');
    }

    #[WithoutErrorHandler]
    public function testFillAnswersWithTheTranslations(): void
    {
        $this->connect();
        FixtureProvider::queue(TranslateFields::FILL, json_encode(['translations' => ['term' => 'Compétition']]));
        $this->signIn(self::ADMIN);

        $this->postJson('/admin/ai-translations/fill', [
            'from' => 'en', 'to' => 'fr', 'source' => '/admin/ai-glossary-terms/add',
            'fields' => ['term' => ['text' => 'Meet', 'type' => 'text', 'maxlength' => 120]],
        ]);

        $this->assertResponseOk();
        $this->assertSame(['ok' => true, 'translations' => ['term' => 'Compétition']], $this->json());
        $run = TableRegistry::getTableLocator()->get('AiRuns')->find()->where(['user_id' => self::ADMIN])->firstOrFail();
        $this->assertSame('ok', $run->outcome);
        $this->assertSame('/admin/ai-glossary-terms/add', $run->record_source);
    }

    #[WithoutErrorHandler]
    public function testARefusedAnswerFillsNothingAndSaysWhy(): void
    {
        $this->connect();
        FixtureProvider::queue(TranslateFields::FILL, json_encode(['translations' => ['body' => 'Bonjour']]));
        $this->signIn(self::ADMIN);

        $this->postJson('/admin/ai-translations/fill', [
            'from' => 'en', 'to' => 'fr', 'fields' => ['body' => ['text' => 'Hello {0}', 'type' => 'text']],
        ]);

        $this->assertResponseCode(422);
        $this->assertArrayNotHasKey('translations', $this->json());
        $this->assertStringContainsString('did not pass the checks', $this->json()['error']);
    }

    #[WithoutErrorHandler]
    public function testFromFrenchIntoEnglishToo(): void
    {
        $this->connect();
        FixtureProvider::queue(TranslateFields::FILL, json_encode(['translations' => ['term' => 'Meet']]));
        $this->signIn(self::ADMIN);

        $this->postJson('/admin/ai-translations/fill', ['from' => 'fr', 'to' => 'en', 'fields' => ['term' => ['text' => 'Compétition', 'type' => 'text']]]);

        $this->assertResponseOk();
        $this->assertSame(['ok' => true, 'translations' => ['term' => 'Meet']], $this->json());
        $this->assertStringContainsString('French', (string)json_encode(FixtureProvider::$received));
    }

    #[WithoutErrorHandler]
    public function testOnlyBetweenTheSitesLanguages(): void
    {
        $this->connect();
        $this->signIn(self::ADMIN);

        $this->postJson('/admin/ai-translations/fill', ['from' => 'de', 'to' => 'en', 'fields' => ['term' => ['text' => 'Wettkampf', 'type' => 'text']]]);
        $this->assertResponseCode(422);
        $this->postJson('/admin/ai-translations/fill', ['from' => 'fr', 'to' => 'fr', 'fields' => ['term' => ['text' => 'Compétition', 'type' => 'text']]]);
        $this->assertResponseCode(422);
        $this->assertSame([], FixtureProvider::$received);
    }

    #[WithoutErrorHandler]
    public function testUpdateBringsOneTranslationInStep(): void
    {
        $this->connect();
        FixtureProvider::queue(TranslateFields::UPDATE, json_encode(['translation' => 'Départ à 9 h']));
        $this->signIn(self::ADMIN);

        $this->postJson('/admin/ai-translations/update', [
            'from' => 'en', 'to' => 'fr',
            'field' => ['old' => 'Start at 8', 'new' => 'Start at 9', 'current' => 'Départ à 8 h', 'type' => 'text'],
        ]);

        $this->assertResponseOk();
        $this->assertSame(['ok' => true, 'translation' => 'Départ à 9 h'], $this->json());
    }

    #[WithoutErrorHandler]
    public function testAMemberCannotReachIt(): void
    {
        $this->connect();
        $this->signIn(self::MEMBER);

        $this->postJson('/admin/ai-translations/fill', ['from' => 'en', 'to' => 'fr', 'fields' => ['term' => ['text' => 'Meet', 'type' => 'text']]]);

        $this->assertResponseCode(302, 'SimpleRbac refuses with a redirect, as for every admin screen');
        $this->assertSame([], FixtureProvider::$received);
    }

    #[WithoutErrorHandler]
    public function testAGlossaryTermNeedsEveryLanguage(): void
    {
        $this->signIn(self::ADMIN);
        $terms = TableRegistry::getTableLocator()->get('AiGlossaryTerms');

        $this->post('/admin/ai-glossary-terms/add', ['_translations' => ['en' => ['term' => 'heat sheet'], 'fr' => ['term' => '']]]);
        $this->assertResponseOk();
        $this->assertSame(0, $terms->find()->count());

        $this->post('/admin/ai-glossary-terms/add', [
            'notes' => 'The printed list of heats.',
            '_translations' => ['en' => ['term' => 'heat sheet'], 'fr' => ['term' => 'programme des séries']],
        ]);
        $this->assertRedirect('/admin/ai-glossary-terms');
        $this->assertSame([['source' => 'heat sheet', 'target' => 'programme des séries', 'notes' => 'The printed list of heats.']], $terms->occurringIn('Print the heat sheet.', 'en', 'fr'));

        $this->get('/admin/ai-glossary-terms');
        $this->assertResponseContains('programme des séries');
    }

    /**
     * Connect the translation category to the fixture provider, as an administrator would.
     */
    private function connect(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'ai_connection_1_type', 'setting_value' => 'fixture']);
        $c->insert('site_settings', ['setting_key' => 'ai_connection_1_model', 'setting_value' => 'fixture-model']);
        $c->insert('site_settings', ['setting_key' => 'ai_category_translation', 'setting_value' => '{"connection":1}']);
    }

    /**
     * The page sends JSON; BodyParserMiddleware hands it to the controller as the same array a form
     * post gives, and the CSRF helper can only add its token to an array, so the test posts that.
     *
     * @param array<string, mixed> $body
     */
    private function postJson(string $url, array $body): void
    {
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);
        $this->post($url, $body);
    }

    /**
     * @return array<string, mixed>
     */
    private function json(): array
    {
        return (array)json_decode((string)$this->_response->getBody(), true);
    }

    private function signIn(string $id): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($id)]);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->deleteQuery('ai_runs')->where(['user_id IN' => [self::ADMIN, self::MEMBER]])->execute();
        $c->deleteQuery('ai_glossary_terms')->execute();
        $c->deleteQuery('content_translations')->where(['model' => 'AiGlossaryTerms'])->execute();
        $c->deleteQuery('site_settings')->where(['OR' => [['setting_key LIKE' => 'ai\_%'], ['setting_key' => 'locales']]])->execute();
        $c->deleteQuery('users')->where(['id IN' => [self::ADMIN, self::MEMBER]])->execute();
    }
}
