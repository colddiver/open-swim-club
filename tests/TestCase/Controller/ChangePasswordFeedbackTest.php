<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Service\PasswordPolicy;
use App\Test\TestCase\AppTestCase;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Being told why a password was refused.
 *
 * The rules arrived with the September audit — twelve characters, and not one that has appeared in
 * a known breach — and the screen that applies them said only "Password could not be changed". The
 * reason was on the entity the whole time: the form was built with Form->password(), which renders
 * an input and nothing else, where Form->control() renders the field's own error beneath it.
 */
class ChangePasswordFeedbackTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const MEMBER = '9be00000-0000-4000-8000-000000000001';
    private const GROUP = 9994;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('groups', ['id' => self::GROUP, 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00']);
        $conn->insert('users', [
            'id' => self::MEMBER, 'username' => 'pw-member', 'email' => 'pw@example.test',
            'password' => (new DefaultPasswordHasher())->hash('a-long-enough-one'),
            'role' => 'user', 'is_superuser' => 0, 'active' => 1, 'group_id' => self::GROUP,
            'first_name' => 'Pass', 'last_name' => 'Word', 'date_of_birth' => '1990-01-01',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER)]);
        $this->enableCsrfToken();
        $this->enableSecurityToken();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /**
     * The rules are on the page before anybody guesses at them.
     */
    #[WithoutErrorHandler]
    public function testTheRulesAreStatedBeforeThePasswordIsChosen(): void
    {
        $this->get('/users/change-password');
        $this->assertResponseOk();
        $this->assertResponseContains('12 characters');
        $this->assertResponseContains('data breach', 'the rule nobody can guess at is the one to say');
    }

    /**
     * And the reason for a refusal reaches the screen.
     */
    #[WithoutErrorHandler]
    public function testATooShortPasswordSaysSo(): void
    {
        $this->post('/users/change-password', [
            'current_password' => 'a-long-enough-one',
            'password' => 'short',
            'password_confirm' => 'short',
        ]);
        $this->assertResponseOk('refused, so the form comes back rather than redirecting');
        $this->assertResponseContains(
            'at least 12 characters',
            'the reason, not just that something went wrong',
        );
    }

    /**
     * The messages the policy gives are the ones a reader can act on.
     */
    public function testThePolicySaysWhatIsWrongInWordsAndNotInCodes(): void
    {
        $this->assertStringContainsString('12', (string)PasswordPolicy::errorFor('short'));
        $this->assertNull(PasswordPolicy::errorFor('a perfectly long passphrase'));
        $this->assertStringContainsString('12', PasswordPolicy::hint());
        $this->assertStringContainsString('breach', PasswordPolicy::hint());
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM users WHERE id = '" . self::MEMBER . "'");
        $conn->execute('DELETE FROM groups WHERE id = ' . self::GROUP);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
