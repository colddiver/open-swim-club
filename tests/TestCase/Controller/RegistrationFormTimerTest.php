<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Service\FormTimer;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The registration form knows how long it was open.
 *
 * Bots arrive at a steady trickle (October 2026) and the honeypot alone lets the better-built ones
 * through. A form posted the instant it loaded is thanked and ignored, exactly as a filled honeypot
 * is; a form with no timer at all is refused honestly, because a person gets one by leaving a tab
 * open overnight. And a person who takes a normal few seconds still gets an account, which is the
 * test that matters most.
 */
class RegistrationFormTimerTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const USERNAME = 'timer-probe-9c71';

    /** Registration puts every new account in group 2, *User*. */
    private const GROUP = 2;

    private bool $groupIsOurs = false;

    protected function setUp(): void
    {
        parent::setUp();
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
    public function testTheFormCarriesATimer(): void
    {
        $this->get('/register');

        $this->assertResponseOk();
        $this->assertResponseContains('name="' . FormTimer::TIMESTAMP_FIELD . '"');
        $this->assertResponseContains('name="' . FormTimer::SIGNATURE_FIELD . '"');
    }

    #[WithoutErrorHandler]
    public function testAFormPostedTheMomentItLoadedIsThankedAndIgnored(): void
    {
        $this->post('/register', $this->form((new FormTimer('registration'))->issue()));

        $this->assertRedirectContains('/login');
        $this->assertFlashMessageContains('Your account has been created');
        $this->assertSame(0, $this->accounts(), 'no account for the script');
    }

    #[WithoutErrorHandler]
    public function testAFormWithNoTimerIsRefusedHonestly(): void
    {
        $this->post('/register', $this->form(null));

        $this->assertResponseOk();
        $this->assertFlashMessageContains('This form had expired');
        $this->assertSame(0, $this->accounts());
    }

    #[WithoutErrorHandler]
    public function testTheContactFormsTimerIsNoGoodHere(): void
    {
        // Signed for another purpose, so it reads as no timer at all.
        $this->post('/register', $this->form((new FormTimer('contact-form'))->issue(true)));

        $this->assertFlashMessageContains('This form had expired');
        $this->assertSame(0, $this->accounts());
    }

    #[WithoutErrorHandler]
    public function testSomebodyWhoTookAFewSecondsGetsTheirAccount(): void
    {
        // Backdated by the minimum fill time: as old as the fastest human the check allows.
        $this->post('/register', $this->form((new FormTimer('registration'))->issue(true)));

        $this->assertRedirectContains('/login');
        $this->assertSame(1, $this->accounts());
    }

    /**
     * @param array{issued: int, signature: string}|null $timer
     * @return array<string, mixed>
     */
    private function form(?array $timer): array
    {
        $data = [
            'username' => self::USERNAME,
            'email' => self::USERNAME . '@example.test',
            'password' => 'Timer-Probe-Password-71',
            'password_confirm' => 'Timer-Probe-Password-71',
            'providedPrivacyConsent' => 1,
        ];
        if ($timer !== null) {
            $data[FormTimer::TIMESTAMP_FIELD] = (string)$timer['issued'];
            $data[FormTimer::SIGNATURE_FIELD] = $timer['signature'];
        }

        return $data;
    }

    private function accounts(): int
    {
        return $this->getTableLocator()->get('Users')->find()->where(['username' => self::USERNAME])->count();
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->deleteQuery('users')->where(['username' => self::USERNAME])->execute();
        $conn->deleteQuery('site_settings')->where(['setting_key' => 'locales'])->execute();
    }
}
