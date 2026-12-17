<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The rich editor on the coach's workout page uploads a pasted picture to the media library, so a
 * coach without admin rights may reach that one action, and nothing else of the admin settings.
 *
 * IntegrationTestTrait cannot carry an uploaded file, so a coach is shown to get past the permission
 * rule to the action's own answer ("no file"), where anybody else is turned away at the rule.
 */
class CoachEditorUploadTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const COACH = '9a1b0000-0000-4000-8000-000000000001';
    private const MEMBER = '9a1b0000-0000-4000-8000-000000000002';
    private const SEASON = 96331;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        // A site with no settings at all is sent to the setup wizard first.
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        foreach ([self::COACH => 'ceu-coach', self::MEMBER => 'ceu-member'] as $id => $name) {
            $c->insert('users', [
                'id' => $id, 'username' => $name, 'email' => $name . '@example.test', 'password' => 'x',
                'role' => 'user', 'is_superuser' => 0, 'active' => 1, 'first_name' => 'Ceu', 'last_name' => 'Tester',
                'info_confirmed_at' => '2026-01-01 00:00:00', 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => date('Y-m-d', strtotime('-30 days')),
            'end_date' => date('Y-m-d', strtotime('+300 days')),
        ]);
        $c->insert('club_coaches', ['user_id' => self::COACH, 'season_id' => self::SEASON]);
        $this->enableCsrfToken();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testACoachReachesTheEditorsUploadAndNothingElse(): void
    {
        $this->signIn(self::COACH);

        $this->upload();
        $this->assertResponseOk();
        $this->assertSame(false, $this->json()['success']);
        $this->assertStringContainsString('No file uploaded', $this->json()['error'], 'refused by the action, not the rule');

        $this->post('/admin/media/upload', ['name' => 'Pool deck']);
        $this->assertRedirect('/', 'the admin area is not theirs, whatever the action');
        $this->get('/admin/settings/edit-media');
        $this->assertRedirect('/', 'the rest of the media library stays with admins');
    }

    #[WithoutErrorHandler]
    public function testAMemberIsTurnedAwayAtTheRule(): void
    {
        $this->signIn(self::MEMBER);

        $this->upload();

        $this->assertRedirect('/');
    }

    private function upload(): void
    {
        $this->configRequest(['headers' => ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']]);
        $this->post('/media-uploads/add', ['name' => 'Pool deck']);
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
        $c->deleteQuery('site_settings')->where(['setting_key' => 'locales'])->execute();
        $c->deleteQuery('club_coaches')->where(['season_id' => self::SEASON])->execute();
        $c->deleteQuery('seasons')->where(['id' => self::SEASON])->execute();
        $c->deleteQuery('users')->where(['id IN' => [self::COACH, self::MEMBER]])->execute();
    }
}
