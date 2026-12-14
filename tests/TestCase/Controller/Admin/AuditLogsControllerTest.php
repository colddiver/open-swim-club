<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Admin › Site › Change History is for the people who run the club, and for nobody else.
 */
class AuditLogsControllerTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9b940000-0000-4000-8000-000000000001';
    private const MEMBER = '9b940000-0000-4000-8000-000000000002';
    private const TRANSACTION = '9b940000-0000-4000-8000-0000000000aa';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        foreach ([[self::ADMIN, 'user', 'audit-admin', 'Audit', 'Admin'], [self::MEMBER, 'user', 'audit-member', 'Plain', 'Member']] as [$id, $role, $username, $first, $last]) {
            $conn->insert('users', [
                'id' => $id, 'username' => $username, 'email' => $username . '@example.test',
                'password' => 'x', 'role' => $role, 'is_superuser' => 0, 'active' => 1,
                'first_name' => $first, 'last_name' => $last,
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $conn->insert('audit_logs', [
            'transaction_key' => self::TRANSACTION, 'type' => 'update', 'source' => 'seasons', 'primary_key' => '9940',
            'original' => '{"name":"2025-2026"}', 'changed' => '{"name":"2026-2027"}',
            'meta' => '{"url":"/admin/season/edit/9940"}',
            'user_id' => self::ADMIN, 'user_name' => 'Audit Admin', 'ip' => '203.0.113.9',
            'created' => gmdate('Y-m-d H:i:s'), // an instant: stored UTC
        ]);
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testAnAdministratorSeesRecentChangesAndOneRecordsHistory(): void
    {
        $this->signInAs(self::ADMIN);

        $this->get('/admin/audit-logs');
        $this->assertResponseOk();
        $this->assertResponseContains('Audit Admin');
        $this->assertResponseContains('2026-2027');

        $this->get('/admin/audit-logs?source=seasons&user=' . self::ADMIN . '&type=update&key=9940');
        $this->assertResponseOk();
        $this->assertResponseContains('Audit Admin');

        $this->get('/admin/audit-logs?source=payments');
        $this->assertResponseOk();
        $this->assertResponseNotContains('2026-2027');
        $this->assertResponseContains('Nothing was changed in this window.');

        $this->get('/admin/audit-logs/record/seasons/9940');
        $this->assertResponseOk();
        $this->assertResponseContains('2025-2026');
        $this->assertResponseContains('203.0.113.9');
    }

    #[WithoutErrorHandler]
    public function testAMemberIsTurnedAway(): void
    {
        $this->signInAs(self::MEMBER);
        $this->get('/admin/audit-logs');
        $this->assertRedirect();
        $this->assertResponseNotContains('Audit Admin');
    }

    #[WithoutErrorHandler]
    public function testARecordAddressIsCheckedBeforeItIsQueried(): void
    {
        $this->signInAs(self::ADMIN);
        $this->get('/admin/audit-logs/record/seasons;drop/9940');
        $this->assertResponseCode(400);
    }

    private function signInAs(string $userId): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($userId)]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM audit_logs WHERE transaction_key = '" . self::TRANSACTION . "'");
        $conn->execute("DELETE FROM users WHERE id IN ('" . self::ADMIN . "', '" . self::MEMBER . "')");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
