<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Lib\PaymentRefusedException;
use App\Service\Checkout\CardCheckouts;
use App\Service\Email\EmailTokenBuilder;
use App\Service\Email\EmailTokens;
use App\Service\MeetSignUp;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\FakeStripeTrait;
use App\Test\TestCase\UncachedOrderStatuses;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * What a meet entry costs is worked out from the entry, when it is paid for and again when the
 * payment comes back.
 *
 * It was read from the wizard's session, where only the review step wrote it. Going straight to the
 * payment step left it unset, unset read as nothing owed, and the entry was confirmed free. And the
 * events could be changed after the review, and even after paying, at the price of the old ones.
 */
class MeetPaymentReturnTest extends AppTestCase
{
    use EmailTrait;
    use FakeStripeTrait;
    use IntegrationTestTrait;

    private const MEET = 8474;
    private const MEMBER = '8b474000-0000-4000-8000-000000000001';
    private const SWIMMER = '8b474000-0000-4000-8000-000000000002';
    private const REGISTRATION = '8b474000-0000-4000-8000-000000000003';
    private const GROUP_ORDER = '8b474000-0000-4000-8000-000000000004';
    private const EVENTS = [84741, 84742, 84743];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $this->startFakeStripe();
        $this->enableCsrfToken();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->insert('payment_types', ['id' => self::MEET, 'code' => 'stripe', 'is_system_type' => 1]);
        $c->insert('store_order_statuses', ['id' => self::MEET, 'code' => 'paid']);
        UncachedOrderStatuses::install();
        $c->insert('seasons', [
            'id' => self::MEET,
            'start_date' => date('Y-m-d', strtotime('-1 month')),
            'end_date' => date('Y-m-d', strtotime('+6 months')),
        ]);
        $c->insert('meets', [
            'id' => self::MEET, 'is_externally_hosted' => 0, 'has_club_registration' => 1,
            'is_published' => 1, 'age_rule' => 'age_on_dec31',
        ]);
        $c->insert('meet_fees', ['meet_id' => self::MEET, 'fee_type' => 'base', 'amount' => 10]);
        $c->insert('meet_fees', ['meet_id' => self::MEET, 'fee_type' => 'per_event', 'amount' => 5]);
        $c->insert('meet_sessions', ['id' => self::MEET, 'meet_id' => self::MEET]);
        // The sessions' events alone: which stroke and distance they are matters to nothing here.
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach (self::EVENTS as $id) {
            $c->insert('swim_events', ['id' => $id, 'swim_event_definition_id' => $id, 'swim_gender_id' => 1]);
            $c->insert('meet_session_events', ['id' => $id, 'meet_session_id' => self::MEET, 'swim_event_id' => $id]);
        }
        $c->getDriver()->exec('SET FOREIGN_KEY_CHECKS=1');
        $c->insert('store_products', ['id' => self::MEET, 'base_price' => 40]);
        $c->insert('store_product_variants', ['id' => self::MEET, 'store_product_id' => self::MEET, 'quantity' => 9]);
        $c->insert('store_products_meets', ['meet_id' => self::MEET, 'store_product_id' => self::MEET]);
        $c->insert('users', [
            'id' => self::MEMBER, 'username' => 'meet-return', 'email' => 'meet-return@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Mia', 'last_name' => 'Payne',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('meet_swimmers', [
            'id' => self::SWIMMER, 'meet_id' => self::MEET, 'user_id' => self::MEMBER,
            'first_name' => 'Mia', 'last_name' => 'Payne', 'email' => 'meet-return@example.test',
        ]);
        $c->insert('meet_swimmer_registrations', [
            'id' => self::REGISTRATION, 'meet_swimmer_id' => self::SWIMMER, 'registration_status' => 'draft',
        ]);
        $this->enter(self::EVENTS[0]);
        $this->session([
            'Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER),
            'MeetReg_' . self::MEET => [
                'email' => 'meet-return@example.test',
                'registration_id' => self::REGISTRATION,
                'swimmer_id' => self::SWIMMER,
                'step3' => ['session_event_ids' => [self::EVENTS[0]], 'combo_ids' => []],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        $this->stopFakeStripe();
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testAnEntryReviewedAndPaidForIsConfirmed(): void
    {
        $this->post('/meets/register/' . self::MEET . '/4');
        $this->keepSession();
        $intent = $this->askToPay();
        $this->assertSame(1500, $this->processor->intents[$intent]['amount']);
        $this->payIntent($intent);

        $this->comeBack($intent);

        $this->assertState('confirmed', 'paid', [self::EVENTS[0]]);
        $this->assertSame([15.0], $this->booked());
    }

    /** Neither said what the swimmer had entered. */
    #[WithoutErrorHandler]
    public function testTheConfirmationPageAndEmailListTheEvents(): void
    {
        $c = ConnectionManager::get('test');
        $c->update('meet_session_events', ['event_number' => 7, 'event_letter' => 'B'], ['id' => self::EVENTS[0]]);
        $c->update('meet_session_events', ['event_number' => 8], ['id' => self::EVENTS[1]]);
        $c->update(
            'meet_registration_events',
            ['seed_time' => 6234],
            ['meet_swimmer_registration_id' => self::REGISTRATION],
        );
        $this->enter(self::EVENTS[1]);

        $this->get('/meets/complete/' . self::MEET . '?reg=' . self::REGISTRATION);
        $this->assertResponseOk();
        $email = (new EmailTokenBuilder())->build('MeetSwimmerRegistrations', $this->registration(), 'en');

        $this->assertTrue(EmailTokens::isHtml('registration.event_list'));
        foreach ([(string)$this->_response->getBody(), $email['registration.event_list']] as $said) {
            $this->assertStringContainsString('Session 1', $said);
            $this->assertMatchesRegularExpression('~>7B</td>.*>1:02\.34</td>.*>NT</td>~s', $said);
        }
    }

    #[WithoutErrorHandler]
    public function testAnEntryIsChargedInTheClubsCurrency(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'currency', 'setting_value' => 'USD']);
        try {
            $intent = $this->askToPay();
        } finally {
            $c->delete('site_settings', ['setting_key' => 'currency']);
        }

        $this->assertSame('usd', $this->processor->intents[$intent]['currency']);
    }

    #[WithoutErrorHandler]
    public function testSkippingTheReviewDoesNotMakeTheEntryFree(): void
    {
        $intent = $this->askToPay();

        $this->assertNotSame('free', $intent);
        $this->assertSame(1500, $this->processor->intents[$intent]['amount']);
        $this->assertNotSame('confirmed', $this->registration()->get('registration_status'));
    }

    #[WithoutErrorHandler]
    public function testMerchandiseIsChargedWithoutTheReviewToo(): void
    {
        $this->wizard(['step_store' => ['store_regular' => [self::MEET => [self::MEET => 2]]]]);

        $intent = $this->askToPay();

        $this->assertSame(9500, $this->processor->intents[$intent]['amount'], '10 + 5 + 2 × 40');
    }

    #[WithoutErrorHandler]
    public function testEventsAddedAfterTheReviewAreCharged(): void
    {
        $this->post('/meets/register/' . self::MEET . '/4');
        $this->keepSession();
        $this->pickEvents(self::EVENTS);

        $intent = $this->askToPay();

        $this->assertSame(2500, $this->processor->intents[$intent]['amount'], '10 + 3 × 5');
    }

    #[WithoutErrorHandler]
    public function testEventsAddedAfterThePriceWasAgreedAreNotPaidForByIt(): void
    {
        $this->post('/meets/register/' . self::MEET . '/4');
        $this->keepSession();
        $intent = $this->askToPay();
        $this->pickEvents(self::EVENTS);
        $this->payIntent($intent);

        $this->comeBack($intent);

        $this->assertNotSame('confirmed', $this->registration()->get('registration_status'));
        $this->assertSame([], $this->booked());
    }

    /**
     * @return array<string, array{0: int, 1: array<string, mixed>}>
     */
    public static function stepsAfterConfirmation(): array
    {
        return [
            'more events' => [3, ['events' => [1 => array_fill_keys(self::EVENTS, '')]]],
            'the review again' => [4, []],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('stepsAfterConfirmation')]
    #[WithoutErrorHandler]
    public function testAConfirmedEntryIsNotChangedByTheWizard(int $step, array $data): void
    {
        ConnectionManager::get('test')->update('meet_swimmer_registrations', [
            'registration_status' => 'confirmed', 'payment_status' => 'paid', 'total_amount' => 15,
        ], ['id' => self::REGISTRATION]);

        $this->post('/meets/register/' . self::MEET . '/' . $step, $data);

        $this->assertState('confirmed', 'paid', [self::EVENTS[0]]);
        $this->assertEqualsWithDelta(15.0, (float)$this->registration()->get('total_amount'), 0.001);
    }

    #[WithoutErrorHandler]
    public function testAConfirmedEntryIsNotPutUpForPaymentAgain(): void
    {
        ConnectionManager::get('test')->update('meet_swimmer_registrations', [
            'registration_status' => 'confirmed', 'payment_status' => 'paid', 'total_amount' => 15,
            'provider_payment_reference' => 'pi_first',
        ], ['id' => self::REGISTRATION]);
        $this->wizard(['total_amount' => 15]);

        $this->post('/meets/payment-intent/' . self::MEET);

        $this->assertState('confirmed', 'paid', [self::EVENTS[0]]);
        $this->assertSame('pi_first', $this->registration()->get('provider_payment_reference'));
        $this->assertSame([], $this->processor->created);
    }

    /** The late fee is the one of the moment the price was agreed, not of the moment they came back. */
    #[WithoutErrorHandler]
    public function testADeadlineThatPassesWhilePayingDoesNotRefuseThePayment(): void
    {
        $intent = $this->askToPay();
        $this->payIntent($intent);
        $c = ConnectionManager::get('test');
        $c->insert('meet_fees', ['meet_id' => self::MEET, 'fee_type' => 'late', 'amount' => 25]);
        $this->processor->intents[$intent]['created'] = time() - 120;
        $c->update('meets', ['registration_deadline' => date('Y-m-d H:i:s', time() - 60)], ['id' => self::MEET]);

        $this->comeBack($intent);

        $this->assertState('confirmed', 'paid', [self::EVENTS[0]]);
    }

    /** BUG-13: they never come back, and Stripe says they paid. */
    #[WithoutErrorHandler]
    public function testAnEntryPaidForIsConfirmedWithoutTheBrowser(): void
    {
        $this->wizard(['step_store' => ['store_regular' => [self::MEET => [self::MEET => 2]]]]);
        $intent = $this->askToPay();
        $this->payIntent($intent);

        $this->stripeSaysPaid($intent);

        $this->assertResponseOk();
        $this->assertState('confirmed', 'paid', [self::EVENTS[0]]);
        $this->assertSame([95.0], $this->booked());
        $order = TableRegistry::getTableLocator()->get('StoreOrders')->find()
            ->where(['meet_swimmer_registration_id' => self::REGISTRATION])->firstOrFail();
        $this->assertSame(80.0, (float)$order->total);

        $this->comeBack($intent);
        $this->assertRedirectContains('/meets/complete/' . self::MEET);
        $this->assertSame([95.0], $this->booked());
    }

    /** Two tabs, both paid: one entry, and the second payment is somebody's to return. */
    #[WithoutErrorHandler]
    public function testASecondPaymentForAnEntryIsNotTakenInSilence(): void
    {
        $first = $this->askToPay();
        $second = $this->askToPay();
        $this->payIntent($first);
        $this->payIntent($second);

        $this->comeBack($first);
        $this->stripeSaysPaid($second);

        $this->assertResponseCode(503);
        $this->assertSame([15.0], $this->booked());
        $this->assertSame($first, $this->registration()->get('provider_payment_reference'));
    }

    /** What was paid for or picked up is not deleted by confirming the entry it came with. */
    public function testConfirmingAnEntryKeepsThePaidGroupItems(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('store_group_orders', [
            'id' => self::GROUP_ORDER, 'meet_id' => self::MEET, 'deadline' => '2026-01-01 00:00:00',
        ]);
        foreach ([1 => 1, 2 => 0] as $quantity => $paid) {
            $c->insert('store_group_order_user_items', [
                'store_group_order_id' => self::GROUP_ORDER, 'store_product_variant_id' => self::MEET,
                'meet_swimmer_registration_id' => self::REGISTRATION, 'quantity' => $quantity,
                'is_paid' => $paid, 'is_received' => 0, 'status' => 'active',
            ]);
        }
        $registration = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')
            ->get(self::REGISTRATION, contain: ['MeetSwimmers']);

        $signUp = new MeetSignUp();
        $signUp->finish($registration, $signUp->lines([], self::MEET));

        $left = TableRegistry::getTableLocator()->get('StoreGroupOrderUserItems')->find()
            ->where(['store_group_order_id' => self::GROUP_ORDER])->all()->extract('quantity')->toList();
        $this->assertSame([1], $left);
    }

    /** Coming back in another browser: the wizard's session is not there, the saved entry is. */
    #[WithoutErrorHandler]
    public function testComingBackWithoutTheSessionStillConfirms(): void
    {
        $intent = $this->askToPay();
        $this->payIntent($intent);
        $this->session(['MeetReg_' . self::MEET => null]);

        $this->comeBack($intent);

        $this->assertState('confirmed', 'paid', [self::EVENTS[0]]);
    }

    /**
     * An entry paid by hand keeps how it was paid where a card payment keeps its id, and that word
     * is anybody's to type. So is the meet in the address.
     *
     * @return array<string, array{0: string, 1: string, 2: int}>
     */
    public static function notThisPaymentProvider(): array
    {
        return [
            'cash' => ['cash', 'cash', self::MEET],
            'a cheque' => ['cheque', 'cheque', self::MEET],
            'nothing' => ['', '', self::MEET],
            'another meet' => ['pi_paid', 'pi_paid', self::MEET + 1],
        ];
    }

    #[WithoutErrorHandler]
    #[DataProvider('notThisPaymentProvider')]
    public function testSomebodyElsesEntryIsNotFoundByAWordInTheAddress(string $stored, string $asked, int $meet): void
    {
        ConnectionManager::get('test')->update(
            'meet_swimmer_registrations',
            ['provider_payment_reference' => $stored, 'payment_status' => 'paid', 'registration_status' => 'confirmed'],
            ['id' => self::REGISTRATION],
        );
        $this->get('/meets/payment-return/' . $meet . '?payment_intent=' . $asked);

        $this->assertStringNotContainsString(self::REGISTRATION, $this->_response->getHeaderLine('Location'));
        $this->assertRedirect('/meets');
    }

    /**
     * A test meet on a site taking real payments: paid on the sandbox's own keys, never heard of at
     * the live address, settled by the sandbox's, and its refunds asked of the sandbox too.
     */
    #[WithoutErrorHandler]
    public function testARehearsalIsPaidOnTheSandboxAndSettledByItsOwnWebhook(): void
    {
        $this->liveSiteWithASandbox();
        $this->rehearse();
        $intent = $this->askToPay();
        $this->assertSame(['sk_test_rehearsal_not_real'], $this->keysAskedFor('/v1/payment_intents'));
        $checkout = TableRegistry::getTableLocator()->get('CardCheckouts')->find()
            ->where(['payment_intent_id' => $intent])->firstOrFail();
        $this->assertTrue($checkout->get('is_test'), 'decided when the payment is started');
        $this->payIntent($intent);

        // The live address checks the live secret and has live keys: a test event there is none of its business.
        $this->stripeSaysPaid($intent);
        $this->assertResponseOk();
        $this->assertResponseContains('test event, live keys');
        $this->assertSame([], $this->booked());

        $this->stripeSaysPaid($intent, '/payments/webhook/sandbox', 'whsec_sandbox_not_real');
        $this->assertResponseOk();
        $this->assertResponseNotContains('ignored');
        $this->assertState('confirmed', 'paid', [self::EVENTS[0]]);
        $payment = TableRegistry::getTableLocator()->get('Payments')->find()
            ->where(['user_id' => self::MEMBER])->firstOrFail();
        $this->assertTrue($payment->get('is_test'));
        $this->assertNull($payment->get('fee'), 'the sandbox\'s fee is not the club\'s, and is not asked for');
        $this->assertSame([], $this->keysAskedFor('/v1/charges/ch_' . substr($intent, 3)));

        // Refunded in the processor's dashboard: the books ask the sandbox, which is where it is.
        $this->stripeSays(
            'charge.refunded',
            ['id' => 'ch_' . substr($intent, 3), 'object' => 'charge', 'payment_intent' => $intent],
            '/payments/webhook/sandbox',
            'whsec_sandbox_not_real',
        );
        $this->assertResponseOk();
        $this->assertSame(['sk_test_rehearsal_not_real'], $this->keysAskedFor('/v1/refunds'));
    }

    /**
     * The provider sends every test event of the account to every test endpoint: the probe's, a
     * developer's copy's, a real checkout's name in a forged one. Acknowledged and left alone.
     */
    #[WithoutErrorHandler]
    public function testTheSandboxAddressLeavesAloneWhatIsNotARehearsalHere(): void
    {
        $this->liveSiteWithASandbox();
        $intent = $this->askToPay();
        $this->assertSame(['sk_live_not_a_real_key'], $this->keysAskedFor('/v1/payment_intents'));
        $this->payIntent($intent);

        $this->stripeSaysPaid($intent, '/payments/webhook/sandbox', 'whsec_sandbox_not_real');
        $this->assertResponseOk();
        $this->assertResponseContains('a real payment here');
        $this->assertSame([], $this->booked());

        $this->intentOf('pi_elsewhere', 500, ['meet_id' => '1']);
        $this->stripeSaysPaid('pi_elsewhere', '/payments/webhook/sandbox', 'whsec_sandbox_not_real');
        $this->assertResponseOk('never asked for again');
        $this->assertResponseContains('not a rehearsal on this site');

        // Signed for the live address: not the sandbox's.
        $this->stripeSaysPaid($intent, '/payments/webhook/sandbox');
        $this->assertResponseCode(400);
        $this->assertSame([], $this->booked());
    }

    /** A rehearsal paid with real money is not delivered, whichever way it comes back. */
    public function testARehearsalPaidInLiveModeIsRefused(): void
    {
        $this->liveSiteWithASandbox();
        $this->rehearse();
        $intent = $this->askToPay();
        $this->payIntent($intent);
        $paid = json_decode((string)json_encode($this->processor->intents[$intent] + ['livemode' => true]));

        try {
            (new CardCheckouts())->settle($paid);
            $this->fail('a live payment settled a rehearsal');
        } catch (PaymentRefusedException $e) {
            $this->assertSame(PaymentRefusedException::NOT_THIS_PURCHASE, $e->reason);
        }
        $this->assertSame([], $this->booked());
    }

    private function rehearse(): void
    {
        ConnectionManager::get('test')->update('meets', ['is_test' => 1], ['id' => self::MEET]);
    }

    private function enter(int $event): void
    {
        ConnectionManager::get('test')->insert('meet_registration_events', [
            'meet_swimmer_registration_id' => self::REGISTRATION, 'meet_session_event_id' => $event,
        ]);
    }

    /**
     * @param list<int> $events
     */
    private function pickEvents(array $events): void
    {
        $this->post('/meets/register/' . self::MEET . '/3', ['events' => [1 => array_fill_keys($events, '')]]);
        $this->keepSession();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function wizard(array $data): void
    {
        $key = 'MeetReg_' . self::MEET;
        $this->session([$key => $data + $this->_session[$key]]);
    }

    private function askToPay(): string
    {
        $this->post('/meets/payment-intent/' . self::MEET);
        $this->assertResponseOk();
        $json = json_decode((string)$this->_response->getBody(), true);
        $this->assertNull($json['error']);
        $this->keepSession();

        return $json['payment_intent_id'];
    }

    private function comeBack(string $intent): void
    {
        $this->get('/meets/payment-return/' . self::MEET . '?payment_intent=' . $intent . '&redirect_status=succeeded');
    }

    private function keepSession(): void
    {
        $this->session((array)($_SESSION ?? []));
    }

    private function registration(): EntityInterface
    {
        return TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')
            ->get(self::REGISTRATION, contain: ['MeetRegistrationEvents']);
    }

    /**
     * @param list<int> $events
     */
    private function assertState(string $status, string $payment, array $events): void
    {
        $registration = $this->registration();
        $this->assertSame(
            [$status, $payment, $events],
            [
                $registration->get('registration_status'),
                $registration->get('payment_status'),
                array_map(fn($e) => $e->get('meet_session_event_id'), $registration->get('meet_registration_events')),
            ],
        );
    }

    /**
     * @return list<float>
     */
    private function booked(): array
    {
        return TableRegistry::getTableLocator()->get('Payments')->find()
            ->where(['user_id' => self::MEMBER])->all()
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
        $c->delete('meet_registration_events', ['meet_swimmer_registration_id' => self::REGISTRATION]);
        $c->delete('store_group_order_user_items', ['store_group_order_id' => self::GROUP_ORDER]);
        $c->delete('store_group_orders', ['id' => self::GROUP_ORDER]);
        $orders = TableRegistry::getTableLocator()->get('StoreOrders')->find()
            ->where(['meet_swimmer_registration_id' => self::REGISTRATION])->all()->extract('id')->toList();
        foreach ($orders as $id) {
            $c->delete('store_order_items', ['store_order_id' => $id]);
            $c->delete('store_orders', ['id' => $id]);
        }
        $c->delete('meet_swimmer_registrations', ['meet_swimmer_id' => self::SWIMMER]);
        $c->delete('meet_swimmers', ['meet_id' => self::MEET]);
        $c->delete('meet_fees', ['meet_id' => self::MEET]);
        $c->delete('meet_session_events', ['meet_session_id' => self::MEET]);
        $c->deleteQuery('swim_events')->where(['id IN' => self::EVENTS])->execute();
        $c->delete('meet_sessions', ['id' => self::MEET]);
        $c->delete('store_products_meets', ['meet_id' => self::MEET]);
        $c->delete('meets', ['id' => self::MEET]);
        $c->delete('store_product_variants', ['id' => self::MEET]);
        $c->delete('store_products', ['id' => self::MEET]);
        $c->delete('payment_types', ['id' => self::MEET]);
        $c->delete('store_order_statuses', ['id' => self::MEET]);
        $c->delete('seasons', ['id' => self::MEET]);
        $c->delete('users', ['id' => self::MEMBER]);
        $c->delete('site_settings', ['setting_key' => 'locales']);
    }
}
