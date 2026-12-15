<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Lib\EncryptedSetting;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiRequest;
use App\Service\Ai\AiSettings;
use App\Service\Ai\AiUnavailableException;
use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Help\HelpTopics;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The AI settings screen: superusers only, keys stored encrypted and kept when left blank, the
 * Test button; and help that shows only when the AI it describes is on.
 */
class AiSettingsTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SUPER = '9a170000-0000-4000-8000-000000000001';
    private const ADMIN = '9a170000-0000-4000-8000-000000000002';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        foreach ([self::SUPER => ['ai-super', 'superuser', 1], self::ADMIN => ['ai-admin', 'user', 0]] as $id => [$name, $role, $super]) {
            $c->insert('users', [
                'id' => $id, 'username' => $name, 'email' => $name . '@example.test', 'password' => 'x',
                'role' => $role, 'is_superuser' => $super, 'active' => 1, 'first_name' => 'Ai', 'last_name' => 'Tester',
                'info_confirmed_at' => '2026-01-01 00:00:00', 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        FixtureProvider::reset();
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
        // In the admin area without being a superuser: a committee member.
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        FixtureProvider::reset();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testOnlySuperusersOpenIt(): void
    {
        $this->signIn(self::ADMIN);
        $this->get('/admin/ai');
        $this->assertResponseCode(403);

        $this->signIn(self::SUPER);
        $this->get('/admin/ai');
        $this->assertResponseOk();
        $this->assertResponseContains('name="connections[1][key]"');
    }

    /**
     * Anthropic needs no endpoint, so its field is hidden; an OpenAI-compatible service, or an
     * Anthropic connection that has one stored (a proxy), shows it.
     */
    #[WithoutErrorHandler]
    public function testTheEndpointShowsOnlyWhereItIsUsed(): void
    {
        $this->setting('ai_connection_1_type', 'anthropic');
        $this->setting('ai_connection_2_type', 'openai');
        $this->setting('ai_connection_3_type', 'anthropic');
        $this->setting('ai_connection_3_endpoint', 'https://proxy.example.invalid');

        $this->signIn(self::SUPER);
        $this->get('/admin/ai');
        $this->assertResponseOk();
        $this->assertResponseContains('<div data-ai-endpoint="1" class="d-none">');
        $this->assertResponseContains('<div data-ai-endpoint="2">');
        $this->assertResponseContains('<div data-ai-endpoint="3">');
        $this->assertResponseContains('name="connections[1][endpoint]"', 'the hidden field still posts');
    }

    #[WithoutErrorHandler]
    public function testAKeyIsStoredEncryptedAndKeptWhenLeftBlank(): void
    {
        $this->signIn(self::SUPER);
        $this->post('/admin/ai', $this->form(['key' => 'sk-ant-first-key']));
        $this->assertRedirect();

        $stored = $this->stored();
        $this->assertStringStartsWith('enc:', $stored['ai_connection_1_key']);
        $this->assertSame('sk-ant-first-key', EncryptedSetting::decrypt($stored['ai_connection_1_key']));
        $this->assertSame(
            ['enabled' => true, 'connection' => 1, 'model' => 'claude-sonnet-5-5', 'timeout' => null, 'max_tokens' => null, 'max_input_chars' => 2000],
            json_decode($stored['ai_category_translation'], true),
        );
        $this->assertSame('0', $stored[AiSettings::MEMBER_DATA]);

        $this->get('/admin/ai');
        $this->assertResponseNotContains('sk-ant-first-key', 'a key is never shown back');

        $this->post('/admin/ai', $this->form(['key' => '']));
        $this->assertSame('sk-ant-first-key', EncryptedSetting::decrypt($this->stored()['ai_connection_1_key']));

        $this->post('/admin/ai', $this->form(['key' => '', 'clear_key' => 1]));
        $this->assertSame('', $this->stored()['ai_connection_1_key']);
    }

    #[WithoutErrorHandler]
    public function testTestSaysWhatAnswered(): void
    {
        $this->setting('ai_connection_1_type', 'fixture');
        $this->setting('ai_connection_1_model', 'replayed-model');
        FixtureProvider::queue('connection_test', 'ready');

        $this->signIn(self::SUPER);
        $this->post('/admin/ai/test/1');

        $this->assertFlashMessageContains('replayed-model answered “ready”');
        $run = TableRegistry::getTableLocator()->get('AiRuns')->find()->orderBy(['id' => 'DESC'])->firstOrFail();
        $this->assertSame(self::SUPER, $run->get('user_id'));
        // The fixture has no answer for the picture, as a model that cannot see has none.
        $this->assertFlashMessageAt(1, 'It did not read a test picture, so alt text and photos of workouts are not offered on it.');
        $this->assertSame('', $this->stored()['ai_connection_1_reads_images']);

        $this->post('/admin/ai/test/2');
        $this->assertFlashMessageContains('Connection 2 is not set up');
    }

    /**
     * The switches: one for all of AI, one per task. Off stops the task as surely as having no
     * connection, and keeps the connection and settings for when it is switched back on.
     */
    #[WithoutErrorHandler]
    public function testSwitchesTurnFeaturesOffAndKeepTheirSettings(): void
    {
        $this->signIn(self::SUPER);
        $form = $this->form(['key' => 'sk-ant-kept']);
        $form['categories']['extraction'] = ['enabled' => '1', 'connection' => '1'];
        $this->post('/admin/ai', $form);
        $this->assertTrue(AiSettings::load()->isEnabled('translation'));
        $this->assertTrue(AiSettings::load()->isEnabled('extraction'));

        // One task off: only that one stops; its connection and model are kept.
        $form['categories']['translation']['enabled'] = '0';
        $this->post('/admin/ai', $form);
        $settings = AiSettings::load();
        $this->assertFalse($settings->isEnabled('translation'));
        $this->assertTrue($settings->isEnabled('extraction'));
        $this->assertSame(1, $settings->category('translation')['connection']);
        $this->assertSame('claude-sonnet-5-5', $settings->category('translation')['model']);
        $this->assertFalse(HelpTopics::applies('ai:translation'));
        try {
            (new AiClient($settings))->run(new AiRequest('t', 'translation', 'Hello'));
            $this->fail('a task switched off does not run');
        } catch (AiUnavailableException) {
        }

        // Everything off: no task runs, the help forgets AI, and nothing is lost.
        $form['categories']['translation']['enabled'] = '1';
        $form['ai_enabled'] = '0';
        $this->post('/admin/ai', $form);
        $settings = AiSettings::load();
        $this->assertFalse($settings->isSwitchedOn());
        $this->assertFalse($settings->anyEnabled());
        $this->assertFalse(HelpTopics::applies('ai'));
        $this->get('/admin/ai');
        $this->assertResponseContains('AI is switched off: no task runs, whatever is set below.');
        $this->assertSame('sk-ant-kept', EncryptedSetting::decrypt($this->stored()['ai_connection_1_key']));

        $form['ai_enabled'] = '1';
        $this->post('/admin/ai', $form);
        $this->assertTrue(AiSettings::load()->isEnabled('translation'));
        $this->assertTrue(AiSettings::load()->isEnabled('extraction'));
    }

    public function testSettingsSavedBeforeTheSwitchesAreOn(): void
    {
        $this->setting('ai_connection_1_type', 'fixture');
        $this->setting(AiSettings::categoryKey('translation'), '{"connection": 1}');

        $settings = AiSettings::load();
        $this->assertTrue($settings->isSwitchedOn());
        $this->assertTrue($settings->category('translation')['enabled']);
        $this->assertTrue($settings->isEnabled('translation'));
    }

    public function testHelpThatRequiresAiShowsOnlyWhenItIsOn(): void
    {
        $markdown = "Before.\n<!-- requires: ai:translation -->\nWith AI.\n<!-- /requires -->\nAfter.";

        $this->assertFalse(HelpTopics::applies('ai'));
        $this->assertSame("Before.\nAfter.", HelpTopics::withoutPassagesOff($markdown));
        $this->assertFalse(HelpTopics::applies('nonsense'), 'an unknown condition hides rather than shows');

        $this->setting('ai_connection_1_type', 'fixture');
        $this->setting(AiSettings::categoryKey('translation'), '{"connection": 1}');

        $this->assertTrue(HelpTopics::applies('ai'));
        $this->assertTrue(HelpTopics::applies('ai:translation'));
        $this->assertFalse(HelpTopics::applies('ai:assistant'));
        $this->assertStringContainsString('With AI.', HelpTopics::withoutPassagesOff($markdown));
        $topic = HelpTopics::find('ai-assistance');
        $this->assertNotNull($topic);
        $this->assertNull($topic['requires'], 'the topic on connecting a model always shows');
    }

    /**
     * The form as the screen posts it: connection 1 on Anthropic, translation on it.
     *
     * @param array<string, mixed> $connection
     * @return array<string, mixed>
     */
    private function form(array $connection): array
    {
        return [
            'connections' => [
                1 => $connection + ['type' => 'anthropic', 'endpoint' => '', 'model' => ''],
                2 => ['type' => '', 'endpoint' => '', 'key' => '', 'model' => ''],
            ],
            'categories' => [
                'translation' => ['enabled' => '1', 'connection' => '1', 'model' => 'claude-sonnet-5-5', 'max_input_chars' => '2000'],
                'extraction' => ['enabled' => '0', 'connection' => ''],
            ],
            'send_member_data' => '0',
            'ai_enabled' => '1',
        ];
    }

    /** @return array<string, string> */
    private function stored(): array
    {
        return TableRegistry::getTableLocator()->get('SiteSettings')->findAsKeyValue();
    }

    private function setting(string $key, string $value): void
    {
        ConnectionManager::get('test')->insert('site_settings', ['setting_key' => $key, 'setting_value' => $value]);
    }

    private function signIn(string $id): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($id)]);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->deleteQuery('ai_runs')->where(['user_id IN' => [self::SUPER, self::ADMIN]])->execute();
        $c->deleteQuery('ai_runs')->where(['task IN' => ['connection_test', 'connection_image_test']])->execute();
        $c->deleteQuery('site_settings')->where(['OR' => [['setting_key LIKE' => 'ai\_%'], ['setting_key' => 'locales']]])->execute();
        $c->deleteQuery('users')->where(['id IN' => [self::SUPER, self::ADMIN]])->execute();
    }
}
