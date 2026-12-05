<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use RobThree\Auth\Providers\Qr\EndroidQrCodeProvider;
use RobThree\Auth\TwoFactorAuth;

/**
 * Member opt-in enrolment and the guarded reset (audit finding F10).
 */
class TwoFactorSetupTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const MEMBER = '9b980000-0000-4000-8000-000000000001';
    private const OTHER = '9b980000-0000-4000-8000-000000000002';
    private const SUPER = '9b980000-0000-4000-8000-000000000003';
    private const GROUP = 9802;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        // Users belongsTo Groups on an INNER join, and the profile contains it: without a group the
        // record cannot be fetched at all and the page is a 404.
        $conn->insert('groups', ['id' => self::GROUP, 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00']);
        foreach ([[self::MEMBER, 'tfa-m', 'user', 0], [self::OTHER, 'tfa-o', 'user', 0], [self::SUPER, 'tfa-s', 'user', 1]] as [$id, $u, $role, $su]) {
            $conn->insert('users', [
                'id' => $id, 'username' => $u, 'email' => $u . '@example.test', 'password' => 'x',
                'role' => $role, 'is_superuser' => $su, 'active' => 1, 'group_id' => self::GROUP,
                'first_name' => 'T', 'last_name' => 'F', 'date_of_birth' => '1990-01-01',
                'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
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
    public function testAMemberEnrolsByProvingTheAppAgrees(): void
    {
        $this->signIn(self::MEMBER);

        // The setup page mints a secret and shows the QR; the account is not yet switched on.
        $this->get('/users/two-factor-setup');
        $this->assertResponseOk();
        $this->assertResponseContains('data:image/png;base64,');
        $secret = $this->secretOf(self::MEMBER);
        $this->assertNotEmpty($secret);
        $this->assertSame(0, (int)$this->columnOf(self::MEMBER, 'secret_verified'));

        // A correct code turns it on.
        $code = (new TwoFactorAuth(new EndroidQrCodeProvider(), 'Open Swim Club'))->getCode($secret);
        $this->post('/users/two-factor-setup', ['code' => $code]);
        $this->assertRedirectContains('/profile');
        $this->assertSame(1, (int)$this->columnOf(self::MEMBER, 'secret_verified'));
    }

    #[WithoutErrorHandler]
    public function testAWrongCodeDoesNotTurnItOn(): void
    {
        $this->signIn(self::MEMBER);
        $this->get('/users/two-factor-setup');
        $this->post('/users/two-factor-setup', ['code' => '000000']);
        $this->assertSame(0, (int)$this->columnOf(self::MEMBER, 'secret_verified'));
    }

    #[WithoutErrorHandler]
    public function testAMemberCannotResetAnotherPersonsTwoFactor(): void
    {
        $this->enroll(self::OTHER);
        $this->signIn(self::MEMBER);
        $this->post('/users/two-factor-reset/' . self::OTHER);
        $this->assertResponseCode(403);
        $this->assertSame(1, (int)$this->columnOf(self::OTHER, 'secret_verified'), "the other account's 2FA is untouched");
    }

    #[WithoutErrorHandler]
    public function testAMemberCanTurnOffTheirOwn(): void
    {
        $this->enroll(self::MEMBER);
        $this->signIn(self::MEMBER);
        $this->post('/users/two-factor-reset/' . self::MEMBER);
        $this->assertRedirect();
        $this->assertSame(0, (int)$this->columnOf(self::MEMBER, 'secret_verified'));
    }

    #[WithoutErrorHandler]
    public function testASuperuserCanResetAnyone(): void
    {
        $this->enroll(self::OTHER);
        $this->signIn(self::SUPER);
        $this->post('/users/two-factor-reset/' . self::OTHER);
        $this->assertRedirect();
        $this->assertSame(0, (int)$this->columnOf(self::OTHER, 'secret_verified'));
    }

    private function enroll(string $id): void
    {
        ConnectionManager::get('test')->update('users', ['secret' => 'SECRET234567', 'secret_verified' => 1], ['id' => $id]);
    }

    private function secretOf(string $id): string
    {
        return (string)$this->columnOf($id, 'secret');
    }

    private function columnOf(string $id, string $col): mixed
    {
        return ConnectionManager::get('test')
            ->execute('SELECT ' . $col . ' FROM users WHERE id = ?', [$id])->fetchColumn(0);
    }

    /**
     * A member has to be able to find the thing that is optional for them.
     *
     * The opt-in used to be four small lines tucked under the buttons in the Account card. It is a
     * card of its own now, below the permissions card, and it explains what two-factor is before
     * asking anybody to turn it on -- the group it is optional for is the group that has least
     * reason to know the word.
     */
    #[WithoutErrorHandler]
    public function testTheProfileOffersAMemberTwoFactorAndExplainsIt(): void
    {
        $this->signIn(self::MEMBER);

        $this->get('/users/profile');
        $this->assertResponseOk();
        $this->assertResponseContains('Two-factor authentication');
        $this->assertResponseContains('Turn on two-factor', 'a member should be offered the opt-in');
        $this->assertResponseContains(
            'six-digit code',
            'and told what it is before being asked to turn it on',
        );
        $this->assertResponseContains('/users/two-factor-setup', 'the offer should lead somewhere');
    }

    /**
     * A member who chose this is not told their account was required to.
     *
     * The "why you are being asked" note belongs to the enrolment somebody is made to do at
     * sign-in. It was shown on this screen too, so every member who opted in from their profile
     * read that their account is one that can administer the club. It is not.
     */
    #[WithoutErrorHandler]
    public function testAMemberOptingInIsNotToldItIsRequiredOfThem(): void
    {
        $this->signIn(self::MEMBER);

        $this->get('/users/two-factor-setup');
        $this->assertResponseOk();
        $this->assertResponseContains('Install an authenticator app', 'the guidance itself still belongs here');
        $this->assertResponseNotContains('Why you are being asked for this');
        $this->assertResponseNotContains('Yours is one of them');
    }

    /**
     * An administrator who reaches the same screen still gets the explanation.
     */
    #[WithoutErrorHandler]
    public function testAnAdministratorOnTheSameScreenIsToldWhy(): void
    {
        $this->signIn(self::SUPER);

        $this->get('/users/two-factor-setup');
        $this->assertResponseOk();
        $this->assertResponseContains('Why you are being asked for this');
    }

    private function signIn(string $id): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($id)]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM users WHERE id IN ('" . self::MEMBER . "', '" . self::OTHER . "', '" . self::SUPER . "')");
        $conn->execute('DELETE FROM groups WHERE id = ' . self::GROUP);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
