<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Task\DraftText;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The *Draft with AI* panel (Docs/ai-assistance.md, section 8): who may call it, what it answers,
 * and that the panel appears only when the writing aids are on.
 */
class AiDraftsTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9a190000-0000-4000-8000-000000000001';
    private const MEMBER = '9a190000-0000-4000-8000-000000000002';
    private const MEET = 96311;
    private const MEDIA = 96312;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        foreach ([self::ADMIN => ['dr-admin', 'user'], self::MEMBER => ['dr-member', 'user']] as $id => [$name, $role]) {
            $c->insert('users', [
                'id' => $id, 'username' => $name, 'email' => $name . '@example.test', 'password' => 'x',
                'role' => $role, 'is_superuser' => 0, 'active' => 1, 'first_name' => 'Dr', 'last_name' => 'Tester',
                'info_confirmed_at' => '2026-01-01 00:00:00', 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en","fr"]']);
        FixtureProvider::reset();
        Cache::clear('rate_limit');
        $this->enableCsrfToken();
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
    public function testWithAiOffThereIsNoPanelAndTheEndpointSaysSo(): void
    {
        $this->signIn(self::ADMIN);
        $this->get('/admin/email/templates/add');
        $this->assertResponseOk();
        $this->assertResponseNotContains('ai-draft-panel');

        $this->postJson(['surface' => 'news', 'notes' => 'Pool closed']);
        $this->assertResponseCode(503);
        $this->assertSame([], FixtureProvider::$received);
    }

    #[WithoutErrorHandler]
    public function testWithAiOnTheFormsOfferThePanel(): void
    {
        $this->connect();
        $this->signIn(self::ADMIN);
        foreach (['/admin/email/templates/add' => 'email_template', '/admin/email/campaigns/add' => 'campaign'] as $url => $surface) {
            $this->get($url);
            $this->assertResponseOk();
            $this->assertResponseContains('ai-draft-panel');
            $this->assertResponseContains('"surface":"' . $surface . '"');
            $this->assertResponseContains('/js/ai-draft.js');
        }
        $this->assertResponseContains('data-ai-field="body" data-ai-locale="fr"', 'the campaign body is found by the panel');
    }

    #[WithoutErrorHandler]
    public function testDraftAnswersEveryLanguage(): void
    {
        $this->connect();
        FixtureProvider::queue(DraftText::TASK, (string)json_encode(['drafts' => [
            'en' => ['title' => 'Pool closed Monday', 'message' => '<p>Closed for maintenance.</p>'],
            'fr' => ['title' => 'Piscine fermée lundi', 'message' => '<p>Fermée pour entretien.</p>'],
        ]]));
        $this->signIn(self::ADMIN);

        $this->postJson(['surface' => 'news', 'notes' => 'pool closed monday', 'record' => '12', 'current' => []]);

        $this->assertResponseOk();
        $this->assertSame('Piscine fermée lundi', $this->json()['drafts']['fr']['title']);
        $run = TableRegistry::getTableLocator()->get('AiRuns')->find()->where(['user_id' => self::ADMIN])->firstOrFail();
        $this->assertSame(['ok', 'news', '12'], [$run->outcome, $run->record_source, $run->record_id]);
    }

    #[WithoutErrorHandler]
    public function testARefusedDraftFillsNothingAndSaysWhy(): void
    {
        $this->connect();
        FixtureProvider::queue(DraftText::TASK, (string)json_encode(['drafts' => [
            'en' => ['subject' => 'Fees', 'body' => '<p>Pay {{user.balance}}.</p>'],
            'fr' => ['subject' => 'Frais', 'body' => '<p>Payez.</p>'],
        ]]));
        $this->signIn(self::ADMIN);

        $this->postJson(['surface' => 'campaign', 'notes' => 'fees due']);

        $this->assertResponseCode(422);
        $this->assertArrayNotHasKey('drafts', $this->json());
        $this->assertStringContainsString('did not pass the checks', $this->json()['error']);
    }

    #[WithoutErrorHandler]
    public function testAnUnknownSurfaceOrNothingToWorkFromIsRefusedBeforeAnyCall(): void
    {
        $this->connect();
        $this->signIn(self::ADMIN);

        $this->postJson(['surface' => 'payments', 'notes' => 'anything']);
        $this->assertResponseCode(422);
        $this->postJson(['surface' => 'news', 'notes' => ' ', 'current' => ['title' => ['en' => '']]]);
        $this->assertResponseCode(422);
        $this->assertStringContainsString('Write a few notes first', $this->json()['error']);
        $this->assertSame([], FixtureProvider::$received);
    }

    #[WithoutErrorHandler]
    public function testAMeetIsAnnouncedFromItsOwnRecordWithoutNotes(): void
    {
        $this->connect();
        $c = ConnectionManager::get('test');
        $c->insert('meets', [
            'id' => self::MEET, 'is_externally_hosted' => 1, 'has_club_registration' => 1, 'is_published' => 1,
            'age_rule' => 'age_on_dec31', 'start_datetime' => '2027-02-06 09:00:00', 'manager_name' => 'Pat Example',
        ]);
        FixtureProvider::queue(DraftText::TASK, (string)json_encode(['drafts' => [
            'en' => ['description' => '<p>The meet starts February 6 at 9:00.</p>'],
            'fr' => ['description' => '<p>La compétition commence le 6 février à 9 h.</p>'],
        ]]));
        $this->signIn(self::ADMIN);

        $this->postJson(['surface' => 'meet', 'notes' => '', 'record' => (string)self::MEET]);

        $this->assertResponseOk();
        $sent = json_decode(FixtureProvider::$received[0]->prompt, true);
        $this->assertSame('2027-02-06 09:00', $sent['facts']['starts']);
        $this->assertStringNotContainsString('Pat Example', FixtureProvider::$received[0]->prompt);
    }

    #[WithoutErrorHandler]
    public function testAltTextNeedsAModelThatReadsImagesAndSendsTheSavedPicture(): void
    {
        $this->connect();
        $c = ConnectionManager::get('test');
        $c->insert('cms_media_item_types', ['id' => self::MEDIA, 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00']);
        if (!is_dir(WWW_ROOT . 'files' . DS . 'ai-drafts-test')) {
            mkdir(WWW_ROOT . 'files' . DS . 'ai-drafts-test', 0777, true);
        }
        $picture = imagecreatetruecolor(40, 20);
        imagepng($picture, WWW_ROOT . 'files' . DS . 'ai-drafts-test' . DS . 'pool.png');
        $c->insert('cms_media_items', [
            'id' => self::MEDIA, 'cms_media_item_type_id' => self::MEDIA, 'file_name' => 'pool.png',
            'file_path' => '/files/ai-drafts-test/pool.png', 'mime_type' => 'image/png',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->signIn(self::ADMIN);

        $this->postJson(['surface' => 'media_alt', 'record' => (string)self::MEDIA]);
        $this->assertResponseCode(503, 'not tested with a picture');
        $this->assertSame([], FixtureProvider::$received);

        $c->insert('site_settings', ['setting_key' => 'ai_connection_1_reads_images', 'setting_value' => 'fixture||fixture-model']);
        FixtureProvider::queue(DraftText::TASK, (string)json_encode(['drafts' => [
            'en' => ['alt_text' => 'An empty pool at dawn.'],
            'fr' => ['alt_text' => 'Une piscine vide à l\'aube.'],
        ]]));
        $this->postJson(['surface' => 'media_alt', 'record' => (string)self::MEDIA]);
        $this->assertResponseOk();
        $this->assertSame('Une piscine vide à l\'aube.', $this->json()['drafts']['fr']['alt_text']);
        $this->assertSame('image/jpeg', FixtureProvider::$received[0]->images[0]['media_type']);

        $this->postJson(['surface' => 'media_alt', 'record' => '999999']);
        $this->assertResponseCode(422, 'no saved picture');
    }

    #[WithoutErrorHandler]
    public function testAMemberCannotCallIt(): void
    {
        $this->connect();
        $this->signIn(self::MEMBER);

        $this->postJson(['surface' => 'news', 'notes' => 'Pool closed']);

        $this->assertResponseCode(302);
        $this->assertSame([], FixtureProvider::$received);
    }

    private function connect(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'ai_connection_1_type', 'setting_value' => 'fixture']);
        $c->insert('site_settings', ['setting_key' => 'ai_connection_1_model', 'setting_value' => 'fixture-model']);
        $c->insert('site_settings', ['setting_key' => 'ai_category_drafting', 'setting_value' => '{"connection":1}']);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function postJson(array $body): void
    {
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);
        $this->post('/admin/ai-drafts/draft', $body);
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
        $c->deleteQuery('meets')->where(['id' => self::MEET])->execute();
        $c->deleteQuery('cms_media_items')->where(['id' => self::MEDIA])->execute();
        $c->deleteQuery('cms_media_item_types')->where(['id' => self::MEDIA])->execute();
        $dir = WWW_ROOT . 'files' . DS . 'ai-drafts-test';
        if (is_file($dir . DS . 'pool.png')) {
            unlink($dir . DS . 'pool.png');
        }
        if (is_dir($dir)) {
            rmdir($dir);
        }
        $c->deleteQuery('site_settings')->where(['OR' => [['setting_key LIKE' => 'ai\_%'], ['setting_key' => 'locales']]])->execute();
        $c->deleteQuery('users')->where(['id IN' => [self::ADMIN, self::MEMBER]])->execute();
    }
}
