<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\FakeStripeTrait;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Coming back from paying through the link for entries the club made: the same checks as the other
 * purchases, against what the member owes now.
 */
class MeetPaymentsReturnTest extends AppTestCase
{
    use EmailTrait;
    use FakeStripeTrait;
    use IntegrationTestTrait;

    private const MEET = 8477;
    private const SWIMMER = '8b477000-0000-4000-8000-000000000002';
    private const REGISTRATION = '8b477000-0000-4000-8000-000000000003';
    private const TOKEN = 'ab8477ab8477ab8477ab8477ab8477ab8477ab8477ab8477';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $this->startFakeStripe();
        $this->enableCsrfToken();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->insert('payment_types', ['id' => self::MEET, 'code' => 'stripe', 'is_system_type' => 1]);
        $c->insert('meets', [
            'id' => self::MEET, 'is_externally_hosted' => 1, 'has_club_registration' => 1,
            'is_published' => 1, 'age_rule' => 'age_on_dec31',
        ]);
        $c->insert('meet_swimmers', [
            'id' => self::SWIMMER, 'meet_id' => self::MEET,
            'first_name' => 'Lin', 'last_name' => 'Kay', 'email' => 'link@example.test',
        ]);
        $c->insert('meet_swimmer_registrations', [
            'id' => self::REGISTRATION, 'meet_swimmer_id' => self::SWIMMER, 'registration_status' => 'confirmed',
            'payment_status' => 'pending', 'total_amount' => 30, 'payment_token' => self::TOKEN,
        ]);
    }

    protected function tearDown(): void
    {
        $this->stopFakeStripe();
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testTheAmountOwedPaysForTheEntries(): void
    {
        $intent = $this->askToPay();
        $this->payIntent($intent);

        $this->get('/meet-payments/done/' . self::TOKEN . '?payment_intent=' . $intent);
        $this->get('/meet-payments/done/' . self::TOKEN . '?payment_intent=' . $intent);

        $this->assertSame('paid', $this->registration()->get('payment_status'));
        $this->assertSame(1, $this->booked());
    }

    #[WithoutErrorHandler]
    public function testAnAmountRaisedSinceIsNotPaidByTheOldOne(): void
    {
        $intent = $this->askToPay();
        ConnectionManager::get('test')
            ->update('meet_swimmer_registrations', ['total_amount' => 50], ['id' => self::REGISTRATION]);
        $this->payIntent($intent);

        $this->get('/meet-payments/done/' . self::TOKEN . '?payment_intent=' . $intent);

        $this->assertSame('pending', $this->registration()->get('payment_status'));
        $this->assertSame(0, $this->booked());
        $this->assertFlashMessageContains('no longer matches');
    }

    private function askToPay(): string
    {
        $this->post('/meet-payments/intent/' . self::TOKEN);
        $this->assertResponseOk();

        return json_decode((string)$this->_response->getBody(), true)['payment_intent_id'];
    }

    private function registration(): EntityInterface
    {
        return TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->get(self::REGISTRATION);
    }

    private function booked(): int
    {
        return TableRegistry::getTableLocator()->get('PaymentItems')->find()
            ->where(['foreign_key' => self::REGISTRATION])->count();
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->delete('payment_items', ['foreign_key' => self::REGISTRATION]);
        $c->delete('payments', ['notes' => 'meet_registration:' . self::REGISTRATION]);
        $c->delete('meet_swimmer_registrations', ['meet_swimmer_id' => self::SWIMMER]);
        $c->delete('meet_swimmers', ['meet_id' => self::MEET]);
        $c->delete('meets', ['id' => self::MEET]);
        $c->delete('payment_types', ['id' => self::MEET]);
        $c->delete('site_settings', ['setting_key' => 'locales']);
    }
}
