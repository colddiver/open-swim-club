<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Model\Entity\User;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Nobody is reminded to finish their profile more than twice.
 *
 * Most of the accounts on that card are bots, often holding a stranger's address, and every
 * reminder is mail from the club that stranger never asked for. The card stops offering the button
 * and the action refuses a third, for the stale page or the second tab.
 */
class ProfileNudgeLimitTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SUPERUSER = '9c740000-0000-4000-8000-000000000001';
    private const TWICE = '9c740000-0000-4000-8000-000000000002';
    private const ONCE_BEFORE_COUNTING = '9c740000-0000-4000-8000-000000000003';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        Cache::clear('rate_limit');
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('users', [
            'id' => self::SUPERUSER, 'username' => 'nudge-boss', 'email' => 'nudge-boss@example.test',
            'password' => 'x', 'role' => 'superuser', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Nudge', 'last_name' => 'Boss',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $created = gmdate('Y-m-d H:i:s', time() - 5 * 86400);
        $conn->insert('users', [
            'id' => self::TWICE, 'username' => 'nudged-twice', 'email' => 'nudged-twice@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'additional_data' => json_encode([
                'needs_profile' => true,
                'profile_nudge_count' => 2,
                'profile_nudge_sent_at' => '2026-10-16T12:02:46-03:00',
            ]),
            'created' => $created, 'modified' => $created,
        ]);
        $conn->insert('users', [
            'id' => self::ONCE_BEFORE_COUNTING, 'username' => 'nudged-legacy', 'email' => 'nudged-legacy@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'additional_data' => json_encode([
                'needs_profile' => true,
                'profile_nudge_sent_at' => '2026-10-02T12:04:07-03:00',
            ]),
            'created' => $created, 'modified' => $created,
        ]);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        Cache::clear('rate_limit');
        parent::tearDown();
    }

    public function testAStampWithoutACountIsOneReminder(): void
    {
        $users = TableRegistry::getTableLocator()->get('Users');
        $legacy = $users->get(self::ONCE_BEFORE_COUNTING);
        $twice = $users->get(self::TWICE);
        assert($legacy instanceof User && $twice instanceof User);

        $this->assertSame(1, $legacy->profileNudgesSent());
        $this->assertSame(2, $twice->profileNudgesSent());
    }

    #[WithoutErrorHandler]
    public function testTheCardStopsOfferingAThirdReminder(): void
    {
        $this->signIn();
        $this->get('/admin/users');

        $this->assertResponseOk();
        $this->assertResponseContains('Reminded twice');
        $this->assertResponseNotContains('send-profile-nudge/' . self::TWICE);
        // The account reminded once before the count existed can still be reminded once more.
        $this->assertResponseContains('send-profile-nudge/' . self::ONCE_BEFORE_COUNTING);
        $this->assertResponseContains('/admin/users/delete/' . self::TWICE);
    }

    #[WithoutErrorHandler]
    public function testTheActionRefusesAThirdReminder(): void
    {
        $this->signIn();
        $this->post('/admin/users/send-profile-nudge/' . self::TWICE);

        $this->assertRedirect();
        $this->assertFlashMessageContains('already been reminded twice');
        $stored = (array)TableRegistry::getTableLocator()->get('Users')->get(self::TWICE)->get('additional_data');
        $this->assertSame(2, $stored['profile_nudge_count']);
    }

    private function signIn(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::SUPERUSER)]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->deleteQuery('users')
            ->where(['id IN' => [self::SUPERUSER, self::TWICE, self::ONCE_BEFORE_COUNTING]])
            ->execute();
        $conn->deleteQuery('site_settings')->where(['setting_key' => 'locales'])->execute();
    }
}
