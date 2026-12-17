<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * A change of email address is confirmed at the new address before it takes effect (audit F9).
 *
 * The address is where password resets and sign-in links go, so a borrowed session must not be
 * able to repoint it and keep the account. The old address stays in place until the link mailed
 * to the new one is followed.
 */
class EmailChangeTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const MEMBER = '9b990000-0000-4000-8000-000000000001';
    private const OLD = 'before@example.test';
    private const NEW = 'after@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('users', [
            'id' => self::MEMBER, 'username' => 'email-change', 'email' => self::OLD,
            'password' => (new DefaultPasswordHasher())->hash('a-real-password'),
            'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Email', 'last_name' => 'Change', 'date_of_birth' => '1990-01-01',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testANewEmailIsHeldPendingNotAppliedImmediately(): void
    {
        $this->signIn();
        $this->post('/users/update-account', [
            'first_name' => 'Email', 'last_name' => 'Change', 'email' => self::NEW,
            'current_password' => 'a-real-password',
        ]);
        $this->assertRedirect();

        // The stored address is unchanged; the change is parked with a token.
        $row = $this->row();
        $this->assertSame(self::OLD, $row['email'], 'the address does not change until confirmed');
        $data = json_decode((string)$row['additional_data'], true);
        $this->assertSame(self::NEW, $data['email_change']['to'] ?? null);
        $this->assertNotEmpty($data['email_change']['token'] ?? null);
    }

    #[WithoutErrorHandler]
    public function testFollowingTheLinkAppliesTheChange(): void
    {
        $token = $this->parkChange(self::NEW);
        $this->get('/users/confirm-email-change/' . self::MEMBER . '?token=' . $token);
        $this->assertRedirect();

        $row = $this->row();
        $this->assertSame(self::NEW, $row['email'], 'the address is now the confirmed one');
        $data = json_decode((string)$row['additional_data'], true) ?: [];
        $this->assertArrayNotHasKey('email_change', $data, 'the pending change is cleared');
    }

    #[WithoutErrorHandler]
    public function testAWrongTokenChangesNothing(): void
    {
        $this->parkChange(self::NEW);
        $this->get('/users/confirm-email-change/' . self::MEMBER . '?token=deadbeef');
        $this->assertSame(self::OLD, $this->row()['email']);
    }

    #[WithoutErrorHandler]
    public function testAnExpiredTokenChangesNothing(): void
    {
        $token = $this->parkChange(self::NEW, time() - 60);
        $this->get('/users/confirm-email-change/' . self::MEMBER . '?token=' . $token);
        $this->assertSame(self::OLD, $this->row()['email']);
    }

    #[WithoutErrorHandler]
    public function testAnAddressAlreadyInUseIsRejectedUpFront(): void
    {
        ConnectionManager::get('test')->insert('users', [
            'id' => '9b990000-0000-4000-8000-0000000000ff', 'username' => 'taken',
            'email' => self::NEW, 'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Taken', 'last_name' => 'Address', 'date_of_birth' => '1990-01-01',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->signIn();
        $this->post('/users/update-account', ['first_name' => 'Email', 'last_name' => 'Change', 'email' => self::NEW, 'current_password' => 'a-real-password']);

        $row = $this->row();
        $this->assertSame(self::OLD, $row['email']);
        $data = json_decode((string)$row['additional_data'], true) ?: [];
        $this->assertArrayNotHasKey('email_change', $data, 'nothing is parked for an address in use');
    }

    private function parkChange(string $to, ?int $expires = null): string
    {
        $token = bin2hex(random_bytes(16));
        $data = ['email_change' => ['to' => $to, 'token' => $token, 'expires' => $expires ?? time() + 3600]];
        ConnectionManager::get('test')->update('users', ['additional_data' => json_encode($data)], ['id' => self::MEMBER]);

        return $token;
    }

    private function row(): array
    {
        return ConnectionManager::get('test')
            ->execute('SELECT email, additional_data FROM users WHERE id = ?', [self::MEMBER])->fetch('assoc');
    }

    private function signIn(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER)]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM users WHERE id LIKE '9b990000-%'");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
