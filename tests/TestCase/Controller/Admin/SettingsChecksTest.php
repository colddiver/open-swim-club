<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The two on-demand checks on the settings page: a test message through SMTP, and a geocoding
 * lookup. Mail is captured by the test transport; the geocoder is never reached (no key is saved,
 * which is itself one of the answers).
 */
class SettingsChecksTest extends AppTestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    private const SUPER = '9b990000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('site_settings', ['setting_key' => 'name', 'setting_value' => 'Checks Club']);
        $conn->insert('users', [
            'id' => self::SUPER, 'username' => 'checks-super', 'email' => 'checks@example.test',
            'password' => 'x', 'role' => 'superuser', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Checks', 'last_name' => 'Super', 'date_of_birth' => '1980-01-01',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::SUPER)]);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
        Configure::write('Geocoding.here.apikey', '');
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testTheTestMessageGoesToWhoeverIsSignedIn(): void
    {
        $this->post('/admin/settings/test-email');
        $this->assertRedirectContains('/admin/site-settings');
        $this->assertMailCount(1);
        $this->assertMailSentTo('checks@example.test');
        $this->assertMailSubjectContains('Test message from Checks Club');
        $this->assertMailContains('outgoing email is working');

        // Under the card's own key, so it renders there and not at the top of the page.
        $this->assertFlashMessageContains('was sent to checks@example.test', 'emailCheck');
        $this->assertFlashElement('flash/success', 'emailCheck');
    }

    /**
     * The answer belongs in the card, and only until it is read.
     *
     * It used to be a flash. A flash renders at the top of the page and these checks redirect to
     * their own anchor further down, so the browser scrolled past the answer on the way to the
     * button: the result appeared and vanished before anybody could read it.
     */
    #[WithoutErrorHandler]
    public function testTheCardRendersTheAnswerAndTheTopOfThePageDoesNot(): void
    {
        // The page renders the general flash key at the top and each check's key inside its own
        // card. Nothing may arrive under the general key, or the browser scrolls past it again.
        $this->get('/admin/site-settings');
        $this->assertResponseOk();
        $this->assertResponseContains('geocoding-check', 'the card the answer belongs in should be on the page');

        $this->post('/admin/settings/test-geocoding');
        $this->assertFlashMessageContains('Save a HERE API key first', 'geocodingCheck');
        $this->assertNull(
            $this->_requestSession->read('Flash.flash'),
            'nothing should land at the top of the page, which the anchor scrolls past',
        );
    }

    #[WithoutErrorHandler]
    public function testAMissingGeocodingKeyIsSaidSoWithoutAsking(): void
    {
        $this->post('/admin/settings/test-geocoding');
        $this->assertRedirectContains('/admin/site-settings');
        $this->assertFlashMessageContains('Save a HERE API key first', 'geocodingCheck');
    }

    #[WithoutErrorHandler]
    public function testTheChecksAreNotOpenToAGet(): void
    {
        // A GET is refused (the app turns the 405 into a bounce to the admin home) and, above
        // all, sends nothing: a link in an email must not be able to trigger a message.
        $this->get('/admin/settings/test-email');
        $this->assertResponseCode(302);
        $this->assertStringNotContainsString('email-check', $this->_response->getHeaderLine('Location'));
        $this->assertMailCount(0);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM users WHERE id = '" . self::SUPER . "'");
        $conn->execute("DELETE FROM site_settings WHERE setting_key IN ('locales', 'name')");
    }
}
