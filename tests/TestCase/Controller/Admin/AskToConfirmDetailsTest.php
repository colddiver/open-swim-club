<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Handing the asking back to the member.
 *
 * A swimmer registered while a bug stopped an address being saved. The season overview has said so
 * ever since — paid up, ready to file, and unfileable, because the governing body wants an address
 * and there is none. A registrar could see it and could do nothing: the answer is not on any screen
 * in this application, it is in the member's own head.
 *
 * Clearing the confirmation stamp is the mechanism the site already had for this. The next request
 * that member makes holds them on their account page until they have looked; the email is what
 * keeps that from being baffling when it happens.
 */
class AskToConfirmDetailsTest extends AppTestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    private const ADMIN = '9bd00000-0000-4000-8000-000000000001';
    private const MEMBER = '9bd00000-0000-4000-8000-000000000002';
    private const OTHER = '9bd00000-0000-4000-8000-000000000003';
    private const SEASON = 9993;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        // No transport is registered here: EmailTrait already swaps every transport for its own
        // double and collects what was sent. Registering another fights it, and the loser is
        // whichever mail-asserting test happens to run next.
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('site_settings', ['setting_key' => 'name', 'setting_value' => 'Ask Club']);
        $conn->insert('site_settings', ['setting_key' => 'smtp_from_email', 'setting_value' => 'club@example.test']);
        $conn->insert('seasons', [
            'id' => self::SEASON, 'start_date' => '2026-09-01', 'end_date' => '2027-06-30',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);

        foreach ([[self::ADMIN, 'user'], [self::MEMBER, 'user'], [self::OTHER, 'user']] as $i => [$id, $role]) {
            $conn->insert('users', [
                'id' => $id, 'username' => 'ask' . $i, 'email' => 'ask' . $i . '@example.test',
                'password' => 'x', 'role' => $role, 'is_superuser' => 0, 'active' => 1,
                'first_name' => 'Ask', 'last_name' => 'Case' . $i,
                'date_of_birth' => '1990-01-01',
                // Everybody starts confirmed, which is the state this feature takes away.
                'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }

        $conn->execute('SET FOREIGN_KEY_CHECKS=0');
        foreach ([1 => self::MEMBER, 2 => self::OTHER] as $n => $id) {
            $conn->insert('season_memberships', [
                'id' => '9bd00000-0000-4000-8000-0000000000a' . $n, 'user_id' => $id, 'season_id' => self::SEASON,
                'season_membership_package_id' => 1, 'total_cost' => 0, 'is_cancelled' => 0,
            ]);
        }
        $conn->execute('SET FOREIGN_KEY_CHECKS=1');

        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testTheyAreAskedByEmailAndHeldAtTheirNextSignIn(): void
    {
        $this->post('/admin/season/season-manager/ask-to-confirm-details/' . self::SEASON, [
            'user_ids' => [self::MEMBER],
        ]);
        $this->assertRedirectContains('season-manager');
        $this->assertFlashMessageContains('has been asked');

        $users = TableRegistry::getTableLocator()->get('Users');
        $this->assertNull(
            $users->get(self::MEMBER)->info_confirmed_at,
            'the stamp is the gate: cleared, the next request lands them on their account page',
        );
        $this->assertNotNull(
            $users->get(self::OTHER)->info_confirmed_at,
            'nobody else is disturbed',
        );

        $this->assertMailCount(1);
        $this->assertMailSentTo('ask1@example.test');
        $this->assertMailContains('check');
    }

    /**
     * More than one at a press, because the warning names a group.
     */
    #[WithoutErrorHandler]
    public function testSeveralCanBeAskedAtOnce(): void
    {
        $this->post('/admin/season/season-manager/ask-to-confirm-details/' . self::SEASON, [
            'user_ids' => [self::MEMBER, self::OTHER],
        ]);
        $this->assertFlashMessageContains('2 members');
        $this->assertMailCount(2);
    }

    /**
     * One press, one letter each, however the ids arrive.
     */
    #[WithoutErrorHandler]
    public function testNobodyIsEmailedTwiceForOnePress(): void
    {
        $this->post('/admin/season/season-manager/ask-to-confirm-details/' . self::SEASON, [
            'user_ids' => [self::MEMBER, self::MEMBER],
        ]);
        $this->assertMailCount(1);
    }

    #[WithoutErrorHandler]
    public function testAnEmptySelectionIsRefused(): void
    {
        $this->post('/admin/season/season-manager/ask-to-confirm-details/' . self::SEASON, ['user_ids' => []]);
        $this->assertFlashMessageContains('Nobody was selected');
        $this->assertMailCount(0);
        $this->assertNotNull(TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER)->info_confirmed_at);
    }

    #[WithoutErrorHandler]
    public function testItIsNotOpenToAGet(): void
    {
        $this->get('/admin/season/season-manager/ask-to-confirm-details/' . self::SEASON);
        $this->assertResponseCode(302);
        $this->assertMailCount(0);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $ids = "'" . implode("','", [self::ADMIN, self::MEMBER, self::OTHER]) . "'";
        $conn->execute("DELETE FROM users WHERE id IN ({$ids})");
        $conn->execute('DELETE FROM season_memberships WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute("DELETE FROM site_settings WHERE setting_key IN ('locales', 'name', 'smtp_from_email')");
    }
}
