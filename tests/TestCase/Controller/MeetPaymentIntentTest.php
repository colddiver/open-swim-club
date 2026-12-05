<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use RuntimeException;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;

/**
 * The meet wizard's payment step, for the two cases that ended in the wrong place.
 *
 * A free entry was confirmed and then sent to the payment-return URL with the intent "free",
 * which found no registration paid by that intent: the member was told it had failed, and the
 * wizard's session kept the registration's id. A later attempt reused that id after the
 * registration had been deleted, and the step charged the card for a registration that no
 * longer existed -- the money had nothing to attach to.
 */
class MeetPaymentIntentTest extends AppTestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    private const MEET = 8461;
    private const MEMBER = '8b461000-0000-4000-8000-000000000001';
    private const SWIMMER = '8b461000-0000-4000-8000-000000000002';
    private const REGISTRATION = '8b461000-0000-4000-8000-000000000003';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('meets', [
            'id' => self::MEET, 'is_externally_hosted' => 0, 'has_club_registration' => 1,
            'is_published' => 1, 'age_rule' => 'age_on_dec31',
        ]);
        $conn->insert('users', [
            'id' => self::MEMBER, 'username' => 'meet-pay', 'email' => 'meet-pay@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Mia', 'last_name' => 'Payne',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $conn->insert('meet_swimmers', [
            'id' => self::SWIMMER, 'meet_id' => self::MEET, 'user_id' => self::MEMBER,
            'first_name' => 'Mia', 'last_name' => 'Payne', 'email' => 'meet-pay@example.test',
        ]);

        // Any request to Stripe is a failure here: neither case may create a PaymentIntent.
        ApiRequestor::setHttpClient(new class implements ClientInterface {
            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                throw new RuntimeException('No request should have reached Stripe: ' . $absUrl);
            }
        });
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testAFreeEntryGoesStraightToTheCompletionPage(): void
    {
        ConnectionManager::get('test')->insert('meet_swimmer_registrations', [
            'id' => self::REGISTRATION, 'meet_swimmer_id' => self::SWIMMER,
            'registration_status' => 'draft', 'total_amount' => 0,
        ]);
        $this->signedInWithWizard(['registration_id' => self::REGISTRATION, 'total_amount' => 0]);

        $this->post('/meets/payment-intent/' . self::MEET);

        $this->assertResponseOk();
        $json = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('free', $json['payment_intent_id']);
        $this->assertNull($json['error']);
        $this->assertSame('/meets/complete/' . self::MEET . '?reg=' . self::REGISTRATION, $json['complete_url']);

        $reg = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->get(self::REGISTRATION);
        $this->assertSame('confirmed', $reg->registration_status);
        $this->assertSame('not_required', $reg->payment_status);
    }

    #[WithoutErrorHandler]
    public function testARegistrationThatNoLongerExistsIsNotCharged(): void
    {
        $this->signedInWithWizard(['registration_id' => self::REGISTRATION, 'total_amount' => 49.0]);

        $this->post('/meets/payment-intent/' . self::MEET);

        $this->assertResponseOk();
        $json = json_decode((string)$this->_response->getBody(), true);
        $this->assertNull($json['client_secret'], 'no PaymentIntent');
        $this->assertSame('Your registration could not be found. Please start again.', $json['error']);
        $this->assertSessionNotHasKey('MeetReg_' . self::MEET, 'the stale wizard is ended, so the next attempt starts clean');
    }

    /**
     * @param array<string, mixed> $wizard
     */
    private function signedInWithWizard(array $wizard): void
    {
        $this->enableCsrfToken();
        $this->session([
            'Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER),
            'MeetReg_' . self::MEET => $wizard + ['email' => 'meet-pay@example.test'],
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->delete('meet_swimmer_registrations', ['meet_swimmer_id' => self::SWIMMER]);
        $conn->delete('meet_swimmers', ['meet_id' => self::MEET]);
        $conn->delete('meets', ['id' => self::MEET]);
        $conn->delete('users', ['id' => self::MEMBER]);
        $conn->delete('site_settings', ['setting_key' => 'locales']);
    }
}
