<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\MeetEntries\ClubEntryPayments;
use App\Service\PaymentLedgerService;
use App\Service\RefundService;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\FakeStripeTrait;
use Cake\Database\Exception\QueryException;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Exception;

/**
 * Money that moved once is in the books once.
 *
 * Two things told the site about a club entry's payment at the same moment, the member's browser
 * and the processor's webhook, and each looked for the other's record before spending up to two
 * seconds asking for the fee. And a refund sent twice by a double click was one refund at the
 * processor, which answers the second request with the first one's result, and two here.
 */
class PaymentRecordedOnceTest extends AppTestCase
{
    use EmailTrait;
    use FakeStripeTrait;

    private const BLOCK = 8475;
    private const CASH = 8476;
    private const MEMBER = '8b475000-0000-4000-8000-000000000001';
    private const SWIMMER = '8b475000-0000-4000-8000-000000000002';
    private const REGISTRATION = '8b475000-0000-4000-8000-000000000003';
    private const ORDER = '8b475000-0000-4000-8000-000000000004';
    private const PAYMENT = '8b475000-0000-4000-8000-000000000005';
    private const INTENT = 'pi_clubentry8475';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $this->startFakeStripe();
        $c = ConnectionManager::get('test');
        $c->insert('payment_types', ['id' => self::BLOCK, 'code' => 'stripe', 'is_system_type' => 1]);
        $c->insert('payment_types', ['id' => self::CASH, 'code' => 'cash', 'is_system_type' => 1]);
        $c->insert('users', [
            'id' => self::MEMBER, 'username' => 'once', 'email' => 'once@example.test', 'password' => 'x',
            'role' => 'user', 'is_superuser' => 0, 'active' => 1, 'first_name' => 'Ona', 'last_name' => 'Once',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
    }

    protected function tearDown(): void
    {
        $this->stopFakeStripe();
        $this->wipe();
        parent::tearDown();
    }

    /** The webhook arrives while the browser's return is waiting to hear the fee. */
    public function testAClubEntryPaidOnceIsRecordedOnce(): void
    {
        $this->clubEntry(30);
        $this->intentOf(self::INTENT, 3000, [ClubEntryPayments::METADATA_KEY => self::REGISTRATION]);
        $registration = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->get(self::REGISTRATION);
        $this->processor->onFeeRead = function (): void {
            $this->assertTrue((new ClubEntryPayments())->settleFromWebhook($this->intentAsDelivered()));
        };

        (new ClubEntryPayments())->settle($registration, self::INTENT, 30.0);

        $this->assertNull($this->processor->onFeeRead, 'the two did overlap');
        $this->assertSame([30.0], $this->amounts('inbound'));
        $paid = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->get(self::REGISTRATION);
        $this->assertSame(['paid', self::INTENT], [$paid->get('payment_status'), $paid->get('provider_payment_reference')]);
    }

    /** Whatever the code forgets to ask, the database refuses. */
    public function testTheDatabaseHoldsOnePaymentPerCardPayment(): void
    {
        $record = fn() => (new PaymentLedgerService())->record([
            'userId' => self::MEMBER, 'amount' => 5, 'method' => 'stripe', 'items' => [],
            'providerTransactionId' => 'ch_x', 'providerIntentId' => self::INTENT,
        ]);
        $record();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('uq_payments_provider_payment_intent_id');
        $record();
    }

    /** And payments made by hand, which have no such id, are as many as there are. */
    public function testPaymentsByHandAreNotLimited(): void
    {
        foreach ([1, 2] as $amount) {
            (new PaymentLedgerService())->record(['userId' => self::MEMBER, 'amount' => $amount, 'method' => 'cash', 'items' => []]);
        }

        $this->assertEqualsCanonicalizing([1.0, 2.0], $this->amounts('inbound'));
    }

    /** The club raised the amount after the member's page was opened, and the old amount was paid. */
    public function testAClubEntryPaidTheWrongAmountIsNotSettled(): void
    {
        $this->clubEntry(50);
        $this->intentOf(self::INTENT, 3000, [ClubEntryPayments::METADATA_KEY => self::REGISTRATION]);

        $this->assertFalse((new ClubEntryPayments())->settleFromWebhook($this->intentAsDelivered()));

        $this->assertSame([], $this->amounts('inbound'));
        $registration = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->get(self::REGISTRATION);
        $this->assertSame('pending', $registration->get('payment_status'));
    }

    /** BUG-19: paid by hand meanwhile, and then by card. Somebody has to hear of the second payment. */
    public function testASecondPaymentForAClubEntryIsNotTakenInSilence(): void
    {
        $this->clubEntry(30);
        ConnectionManager::get('test')->update('meet_swimmer_registrations', [
            'payment_status' => 'paid', 'provider_payment_reference' => 'cash',
        ], ['id' => self::REGISTRATION]);
        $this->intentOf(self::INTENT, 3000, [ClubEntryPayments::METADATA_KEY => self::REGISTRATION]);

        $this->assertFalse((new ClubEntryPayments())->settleFromWebhook($this->intentAsDelivered()));
    }

    /** BUG-17: a payment with nothing to say what it was for is no record of it. */
    public function testAPaymentIsWrittenWithItsItemsOrNotAtAll(): void
    {
        try {
            (new PaymentLedgerService())->record([
                'userId' => self::MEMBER, 'amount' => 5, 'method' => 'cash',
                'items' => [['model' => str_repeat('x', 300), 'foreign_key' => self::ORDER, 'amount' => 5]],
            ]);
            $this->fail('the item cannot be saved');
        } catch (Exception) {
            $this->assertSame([], $this->amounts('inbound'));
        }
    }

    /** A double click: the same form, so the same key, so the processor's first answer again. */
    public function testAPartialRefundSubmittedTwiceIsRecordedOnce(): void
    {
        $this->paidOrder(100);

        $first = $this->refund(20, 'one-form');
        $second = $this->refund(20, 'one-form');

        $this->assertCount(1, $this->processor->refunds, 'the processor sent one');
        $this->assertSame([20.0], $this->amounts('outbound'));
        $this->assertSame([20.0, null], [$first['refunded'], $first['error']]);
        $this->assertSame(0.0, $second['refunded'], 'nothing more was returned');
        $this->assertNotNull($second['error'], 'and the second click is told so');
    }

    /** Refunding the same amount again from a fresh form is a decision, not a double click. */
    public function testASecondRefundFromAnotherFormIsRecorded(): void
    {
        $this->paidOrder(100);

        $this->refund(20, 'one-form');
        $second = $this->refund(20, 'another-form');

        $this->assertSame([20.0, 20.0], $this->amounts('outbound'));
        $this->assertSame([20.0, null], [$second['refunded'], $second['error']]);
    }

    private function clubEntry(float $owed): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('meets', [
            'id' => self::BLOCK, 'is_externally_hosted' => 1, 'has_club_registration' => 1,
            'is_published' => 1, 'age_rule' => 'age_on_dec31',
        ]);
        $c->insert('meet_swimmers', [
            'id' => self::SWIMMER, 'meet_id' => self::BLOCK, 'user_id' => self::MEMBER,
            'first_name' => 'Ona', 'last_name' => 'Once', 'email' => 'once@example.test',
        ]);
        $c->insert('meet_swimmer_registrations', [
            'id' => self::REGISTRATION, 'meet_swimmer_id' => self::SWIMMER, 'registration_status' => 'confirmed',
            'payment_status' => 'pending', 'total_amount' => $owed, 'provider_payment_reference' => self::INTENT,
        ]);
    }

    private function paidOrder(float $amount): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('payments', [
            'id' => self::PAYMENT, 'payment_type_id' => self::BLOCK, 'user_id' => self::MEMBER,
            'direction' => 'inbound', 'amount' => $amount, 'fee' => 3, 'provider' => 'stripe',
            'provider_transaction_id' => 'ch_order8475', 'status' => 'succeeded',
        ]);
        $c->insert('payment_items', [
            'payment_id' => self::PAYMENT, 'model' => 'StoreOrders', 'foreign_key' => self::ORDER, 'amount' => $amount,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function refund(float $amount, string $form): array
    {
        return (new RefundService())->issue([
            'model' => 'StoreOrders', 'foreignKey' => self::ORDER, 'userId' => self::MEMBER,
            'amount' => $amount, 'formToken' => $form,
        ]);
    }

    private function intentAsDelivered(): object
    {
        return json_decode((string)json_encode($this->processor->intents[self::INTENT]));
    }

    /**
     * @return list<float>
     */
    private function amounts(string $direction): array
    {
        return TableRegistry::getTableLocator()->get('Payments')->find()
            ->where(['user_id' => self::MEMBER, 'direction' => $direction])->all()
            ->map(fn($p) => (float)$p->amount)->toList();
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $payments = TableRegistry::getTableLocator()->get('Payments')->find()
            ->where(['user_id' => self::MEMBER])->all()->extract('id')->toList();
        if ($payments !== []) {
            $c->deleteQuery('payment_items')->where(['payment_id IN' => $payments])->execute();
        }
        $c->delete('payments', ['user_id' => self::MEMBER]);
        $c->delete('meet_swimmer_registrations', ['meet_swimmer_id' => self::SWIMMER]);
        $c->delete('meet_swimmers', ['meet_id' => self::BLOCK]);
        $c->delete('meets', ['id' => self::BLOCK]);
        $c->deleteQuery('payment_types')->where(['id IN' => [self::BLOCK, self::CASH]])->execute();
        $c->delete('users', ['id' => self::MEMBER]);
    }
}
