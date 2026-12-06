<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Model\Table\UsersTable;
use App\Service\FormTimer;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestEmailTransport;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The two ways sign-up bots used the club in late 2026, closed.
 *
 * Some registered an advert as the username and a stranger's address as the email, so that the
 * confirmation email carried the advert to that stranger: the username no longer goes into it, and
 * cannot hold a sentence anyway. Others registered at school and company addresses whose mail
 * filters open every link on arrival, which confirmed the account for them: the link now shows a
 * button, and only pressing it confirms.
 */
class SignupSpamTest extends AppTestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    private const USERNAME = 'spam-probe-4f19';

    /** Registration puts every new account in group 2, *User*. */
    private const GROUP = 2;

    private bool $groupIsOurs = false;

    protected function setUp(): void
    {
        parent::setUp();
        // A test without EmailTrait that ran before this one may have sent into the capturing
        // transport an earlier test left installed; EmailTrait clears only after itself.
        TestEmailTransport::clearMessages();
        $this->wipe();
        Cache::clear('rate_limit');
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        if (!$conn->selectQuery('id', 'groups')->where(['id' => self::GROUP])->execute()->fetch()) {
            $conn->insert('groups', ['id' => self::GROUP, 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00']);
            $this->groupIsOurs = true;
        }

        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        if ($this->groupIsOurs) {
            ConnectionManager::get('test')->deleteQuery('groups')->where(['id' => self::GROUP])->execute();
        }
        Cache::clear('rate_limit');
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testASentenceIsNotAUsername(): void
    {
        $this->post('/register', $this->form('Pick Up Your Welcome Bonus example.ru Nj'));

        $this->assertResponseOk();
        $this->assertFlashMessageContains('No spaces');
        $this->assertSame(0, $this->users()->find()->where(['email' => self::USERNAME . '@example.test'])->count());
        $this->assertNoMailSent();
    }

    #[WithoutErrorHandler]
    public function testTheConfirmationEmailDoesNotRepeatTheUsername(): void
    {
        $this->post('/register', $this->form(self::USERNAME));

        $this->assertRedirectContains('/login');
        $this->assertMailCount(1);
        $message = TestEmailTransport::getMessages()[0];
        $body = $message->getBodyHtml();
        $this->assertStringNotContainsString(self::USERNAME, $body);
        $this->assertStringNotContainsString(self::USERNAME, $message->getSubject());
        $this->assertSame([self::USERNAME . '@example.test' => self::USERNAME . '@example.test'], $message->getTo());
        $this->assertStringContainsString('Hi!', $body, 'the greeting closes up rather than leaving a gap');
    }

    #[WithoutErrorHandler]
    public function testFollowingTheLinkOnlyShowsAButton(): void
    {
        $token = $this->registered();

        $this->get('/users/validate-email/' . $token);

        $this->assertResponseOk();
        $this->assertResponseContains('Confirm my address');
        $this->assertFalse($this->account()->get('active'), 'a mail filter fetching the link confirms nothing');
    }

    #[WithoutErrorHandler]
    public function testPressingTheButtonConfirmsAndGoesOnToTheProfile(): void
    {
        $token = $this->registered();

        $this->post('/users/validate-email/' . $token);

        $this->assertTrue($this->account()->get('active'));
        $this->assertRedirectContains('complete-profile');
    }

    #[WithoutErrorHandler]
    public function testALinkThatIsNotOursSaysSo(): void
    {
        $this->get('/users/validate-email/not-a-token-of-ours');

        $this->assertResponseOk();
        $this->assertResponseContains('already been used');
        $this->assertResponseNotContains('Confirm my address');
    }

    /** Register the probe account the ordinary way and return the token its email carried. */
    private function registered(): string
    {
        $this->post('/register', $this->form(self::USERNAME));
        $this->assertRedirectContains('/login');
        $token = (string)$this->account()->get('token');
        $this->assertNotSame('', $token);

        return $token;
    }

    /**
     * @return array<string, mixed>
     */
    private function form(string $username): array
    {
        $timer = (new FormTimer('registration'))->issue(true);

        return [
            'username' => $username,
            'email' => self::USERNAME . '@example.test',
            'password' => 'Spam-Probe-Password-19',
            'password_confirm' => 'Spam-Probe-Password-19',
            'providedPrivacyConsent' => 1,
            FormTimer::TIMESTAMP_FIELD => (string)$timer['issued'],
            FormTimer::SIGNATURE_FIELD => $timer['signature'],
        ];
    }

    private function users(): UsersTable
    {
        /** @var \App\Model\Table\UsersTable */
        return $this->getTableLocator()->get('Users');
    }

    private function account(): EntityInterface
    {
        return $this->users()->find()->where(['username' => self::USERNAME])->firstOrFail();
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->deleteQuery('users')->where(['email' => self::USERNAME . '@example.test'])->execute();
        $conn->deleteQuery('site_settings')->where(['setting_key' => 'locales'])->execute();
    }
}
