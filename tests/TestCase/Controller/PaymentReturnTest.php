<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Lib\SoldOutException;
use App\Service\Checkout\CardCheckouts;
use App\Service\SeasonSignUp;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\FakeStripeTrait;
use App\Test\TestCase\UncachedOrderStatuses;
use Cake\Datasource\ConnectionManager;
use Cake\Event\EventInterface;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use RuntimeException;

/**
 * Coming back from the card processor, for the store, a group order and a season registration.
 *
 * The page the processor sends a member back to carries the payment's id in its address, and the
 * address is the member's to write. Each handler asked only whether that payment had succeeded: not
 * whether it was for this purchase, for this amount, or already spent. One old payment bought
 * anything, as often as wanted, and an amount agreed for a small cart paid for a large one.
 */
class PaymentReturnTest extends AppTestCase
{
    use EmailTrait;
    use FakeStripeTrait;
    use IntegrationTestTrait;

    private const BLOCK = 8471;
    private const DEAR = 8472;
    private const CLOSED = 8473;
    private const MEMBER = '8b471000-0000-4000-8000-000000000001';
    private const MEMBERSHIP = '8b471000-0000-4000-8000-000000000002';
    private const OTHER_MEMBERSHIP = '8b471000-0000-4000-8000-000000000004';
    private const GROUP_ORDER = '8b471000-0000-4000-8000-000000000003';
    private const OLD = 'pi_oldpayment8471';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $this->startFakeStripe();
        $this->enableCsrfToken();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->insert('payment_types', ['id' => self::BLOCK, 'code' => 'stripe', 'is_system_type' => 1]);
        $c->insert('store_order_statuses', ['id' => self::BLOCK, 'code' => 'paid']);
        $c->insert('store_order_statuses', ['id' => self::DEAR, 'code' => 'pending']);
        $c->insert('store_order_statuses', ['id' => self::CLOSED, 'code' => 'fulfilled']);
        UncachedOrderStatuses::install();
        $c->insert('seasons', [
            'id' => self::BLOCK,
            'start_date' => date('Y-m-d', strtotime('-1 month')),
            'end_date' => date('Y-m-d', strtotime('+6 months')),
        ]);
        foreach ([self::BLOCK => 5, self::DEAR => 100] as $id => $price) {
            $c->insert('store_products', ['id' => $id, 'base_price' => $price]);
            $c->insert('store_product_variants', ['id' => $id, 'store_product_id' => $id, 'quantity' => 50]);
            $c->insert('store_products_seasons', ['season_id' => self::BLOCK, 'store_product_id' => $id]);
        }
        $c->insert('users', [
            'id' => self::MEMBER, 'username' => 'pay-return', 'email' => 'pay-return@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Rory', 'last_name' => 'Turner',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('season_memberships', [
            'id' => self::MEMBERSHIP, 'user_id' => self::MEMBER, 'season_id' => self::BLOCK, 'total_cost' => 410,
        ]);
        $c->insert('store_group_orders', [
            'id' => self::GROUP_ORDER, 'season_id' => self::BLOCK, 'store_order_status_id' => self::DEAR,
            'deadline' => date('Y-m-d H:i:s', strtotime('+10 days')),
        ]);
        foreach ([self::BLOCK, self::DEAR] as $id) {
            $c->insert('store_group_order_items', [
                'store_group_order_id' => self::GROUP_ORDER, 'store_product_variant_id' => $id,
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->stopFakeStripe();
        $this->wipe();
        parent::tearDown();
    }

    /**
     * Each handler, with a purchase under way whose own intent (pi_fake1) is not paid.
     *
     * @return array<string, array{0: string, 1: string, 2: int}> return URL, how to start, what it costs in cents
     */
    public static function handlers(): array
    {
        return [
            'store' => ['/store/payment-return', 'store', 500],
            'group order' => ['/store/group-order/' . self::GROUP_ORDER . '/payment-return', 'group', 500],
            'season' => ['/seasons/payment-return/' . self::BLOCK, 'season', 41000],
        ];
    }

    #[DataProvider('handlers')]
    #[WithoutErrorHandler]
    public function testThePurchaseThatWasPaidForIsFulfilledOnce(string $url, string $kind, int $cents): void
    {
        $intent = $this->begin($kind);
        $this->assertSame($cents, $this->processor->intents[$intent]['amount']);
        $this->payIntent($intent);

        $this->get($url . '?payment_intent=' . $intent . '&redirect_status=succeeded');

        $this->assertSame([1, (float)($cents / 100)], $this->fulfilled($kind));
        $this->assertSame([(float)($cents / 100)], $this->booked());
    }

    /** BUG-54: what the settings say, not Canadian dollars whatever they say. */
    #[DataProvider('handlers')]
    #[WithoutErrorHandler]
    public function testACardIsChargedInTheClubsCurrency(string $url, string $kind, int $cents): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'currency', 'setting_value' => 'USD']);
        try {
            $intent = $this->begin($kind);
        } finally {
            $c->delete('site_settings', ['setting_key' => 'currency']);
        }

        $asked = $this->processor->intents[$intent];
        $this->assertSame([$cents, 'usd'], [$asked['amount'], $asked['currency']], $url);
    }

    /** BUG-13: the tab was closed, or the bank's app opened another browser. Stripe's word is enough. */
    #[DataProvider('handlers')]
    #[WithoutErrorHandler]
    public function testAMemberWhoNeverComesBackHasWhatTheyPaidFor(string $url, string $kind, int $cents): void
    {
        $intent = $this->begin($kind);
        $this->payIntent($intent);

        $this->stripeSaysPaid($intent);

        $this->assertResponseOk();
        $this->assertSame([1, (float)($cents / 100)], $this->fulfilled($kind));
        $this->assertSame([(float)($cents / 100)], $this->booked());

        // And comes back after all: shown as done, not done again.
        $this->get($url . '?payment_intent=' . $intent . '&redirect_status=succeeded');
        $this->assertSame([1, (float)($cents / 100)], $this->fulfilled($kind));
        $this->assertSame([(float)($cents / 100)], $this->booked());
        $this->assertStringNotContainsString('flash/error', (string)json_encode($_SESSION['Flash'] ?? []));

        $this->stripeSaysPaid($intent);
        $this->assertResponseOk();
        $this->assertCount(1, $this->booked(), 'nor when Stripe says it twice');
    }

    /** Both at once: the webhook lands while the browser's return waits to hear the fee. */
    #[DataProvider('handlers')]
    #[WithoutErrorHandler]
    public function testTheBrowserAndStripeTogetherFulfilOnce(string $url, string $kind, int $cents): void
    {
        $intent = $this->begin($kind);
        $this->payIntent($intent);
        $this->processor->onFeeRead = fn() => $this->stripeSaysPaid($intent);

        $this->get($url . '?payment_intent=' . $intent . '&redirect_status=succeeded');

        $this->assertNull($this->processor->onFeeRead, 'the two did overlap');
        $this->assertSame([1, (float)($cents / 100)], $this->fulfilled($kind));
        $this->assertSame([(float)($cents / 100)], $this->booked());
    }

    /** BUG-13: what was bought with the registration goes with it, at the price it was agreed at. */
    #[WithoutErrorHandler]
    public function testMerchandiseBoughtWithARegistrationIsNotLostEither(): void
    {
        $this->session([
            'Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER),
            'SeasonReg_' . self::BLOCK => ['membership_id' => self::MEMBERSHIP, 'step4' => [
                'store_regular' => [self::DEAR => [self::DEAR => 2]], 'store_group' => [self::BLOCK => [self::BLOCK => 1]],
            ]],
        ]);
        $intent = $this->askToPay('/seasons/payment-intent/' . self::BLOCK);
        $this->payIntent($intent);
        ConnectionManager::get('test')->update('store_products', ['base_price' => 150], ['id' => self::DEAR]);

        $this->stripeSaysPaid($intent);

        $this->assertSame([615.0], $this->booked());
        $order = TableRegistry::getTableLocator()->get('StoreOrders')->find()->where(['user_id' => self::MEMBER])
            ->contain(['StoreOrderStatuses'])->firstOrFail();
        $this->assertSame([200.0, 'paid'], [(float)$order->total, $order->store_order_status->code]);
        $this->assertSame([' x1 paid'], $this->groupItems());
    }

    /** BUG-14: what somebody is paying for is not sold to the next person meanwhile. */
    #[WithoutErrorHandler]
    public function testTheLastOneIsHeldWhileSomebodyPaysForIt(): void
    {
        ConnectionManager::get('test')->update('store_product_variants', ['quantity' => 1], ['id' => self::BLOCK]);
        $this->begin('store');
        $again = $this->askToPay('/store/payment-intent');
        $this->assertNotSame('pi_fake1', $again, 'their own hold does not stop them');

        $other = '8b471000-0000-4000-8000-000000000005';
        $c = ConnectionManager::get('test');
        $c->insert('users', [
            'id' => $other, 'username' => 'pay-other', 'email' => 'pay-other@example.test', 'password' => 'x',
            'role' => 'user', 'is_superuser' => 0, 'active' => 1, 'first_name' => 'Olly', 'last_name' => 'Turner',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->_session = [];
        $this->session([
            'Auth' => TableRegistry::getTableLocator()->get('Users')->get($other),
            'Store' => ['cart' => [self::BLOCK => 1]],
        ]);
        $this->post('/store/payment-intent');
        $c->delete('users', ['id' => $other]);

        $this->assertNull(json_decode((string)$this->_response->getBody(), true)['client_secret']);
    }

    /** And where the page said there was one left, and somebody began paying for it a moment later. */
    public function testTheShelfIsAskedAgainWhenThePaymentIsStarted(): void
    {
        ConnectionManager::get('test')->update('store_product_variants', ['quantity' => 3], ['id' => self::BLOCK]);
        $start = fn(string $user, int $quantity): object => (new CardCheckouts())->start('store', 500, [
            'user_id' => $user,
            'payload' => ['season_id' => self::BLOCK, 'regular' => [
                ['variant_id' => self::BLOCK, 'qty' => $quantity, 'unit_price' => 5.0],
            ]],
        ]);
        $start(self::MEMBER, 2);
        $start(self::MEMBER, 2); // the page opened again: theirs, once
        $start(self::MEMBERSHIP, 1);
        try {
            $start(self::GROUP_ORDER, 1);
            $this->fail('there is none left');
        } catch (SoldOutException) {
            $this->assertFalse(
                TableRegistry::getTableLocator()->get('CardCheckouts')->exists(['user_id' => self::GROUP_ORDER]),
            );
        }

        // They give up, and a quarter of an hour later it is for sale again.
        ConnectionManager::get('test')->update(
            'card_checkouts',
            ['held_until' => gmdate('Y-m-d H:i:s', time() - 1)],
            ['user_id' => self::MEMBER],
        );
        $this->assertNotNull($start(self::GROUP_ORDER, 2));
    }

    /** BUG-17: something could not be written down, so nothing is, and Stripe is asked to come back. */
    #[DataProvider('handlers')]
    #[WithoutErrorHandler]
    public function testAPurchaseIsWrittenDownWholeOrNotAtAll(string $url, string $kind, int $cents): void
    {
        $intent = $this->begin($kind);
        $this->payIntent($intent);
        $broken = function (EventInterface $event): void {
            throw new RuntimeException('the ledger is not having it');
        };
        $items = TableRegistry::getTableLocator()->get('PaymentItems');
        $items->getEventManager()->on('Model.beforeSave', $broken);

        $this->get($url . '?payment_intent=' . $intent . '&redirect_status=succeeded');
        $this->stripeSaysPaid($intent);

        $this->assertResponseCode(500);
        $this->assertSame([0, 0.0], $this->fulfilled($kind));
        $this->assertSame([], $this->booked());

        $items->getEventManager()->off('Model.beforeSave', $broken);
        $this->stripeSaysPaid($intent);
        $this->assertSame([1, (float)($cents / 100)], $this->fulfilled($kind));
    }

    /** Chosen, to be paid by cheque, then taken off again: the club is not left with an order to fill. */
    public function testWhatIsTakenOffARegistrationIsNotStillOrdered(): void
    {
        $signUp = new SeasonSignUp();
        $membership = TableRegistry::getTableLocator()->get('SeasonMemberships')->get(self::MEMBERSHIP);
        $lines = fn(array $step4): array => $signUp->lines(['step4' => $step4], self::BLOCK, self::MEMBERSHIP);
        $orders = TableRegistry::getTableLocator()->get('StoreOrders');

        $signUp->place($membership, $lines(['store_regular' => [self::BLOCK => [self::BLOCK => 2]]]));
        $this->assertSame(1, $orders->find()->where(['user_id' => self::MEMBER])->count());
        $signUp->place($membership, $lines([]));
        $this->assertSame(0, $orders->find()->where(['user_id' => self::MEMBER])->count());
    }

    /** The summary says what was paid, whatever the thing costs since. */
    public function testTheSummaryKeepsThePriceOfGroupItems(): void
    {
        $signUp = new SeasonSignUp();
        $membership = TableRegistry::getTableLocator()->get('SeasonMemberships')->get(self::MEMBERSHIP);
        $signUp->place($membership, $signUp->lines(
            ['step4' => ['store_group' => [self::BLOCK => [self::BLOCK => 2]]]],
            self::BLOCK,
            self::MEMBERSHIP,
        ));
        ConnectionManager::get('test')->update('store_products', ['base_price' => 90], ['id' => self::BLOCK]);

        $this->assertSame(10.0, $signUp->purchases(self::BLOCK, self::MEMBER, self::MEMBERSHIP)['groupTotal']);
    }

    /** What was paid for without the browser is not still in its cart, and what was added since is. */
    #[WithoutErrorHandler]
    public function testTheCartForgetsWhatHasBeenPaidFor(): void
    {
        $intent = $this->begin('store');
        $this->payIntent($intent);
        $this->session(['Store' => ['cart' => [self::BLOCK => 2, self::DEAR => 1]] + $this->sessionOf('Store')]);
        $this->stripeSaysPaid($intent);

        $this->get('/store/cart');
        $this->keepSession();
        $this->get('/store/cart');

        $this->assertSame([self::BLOCK => 1, self::DEAR => 1], $_SESSION['Store']['cart']);
    }

    /** SEC-01: the same amount, the same member, the same kind of purchase: only the intent is another. */
    #[DataProvider('handlers')]
    #[WithoutErrorHandler]
    public function testAnOlderPaymentBuysNothing(string $url, string $kind, int $cents): void
    {
        $own = $this->begin($kind);
        $this->intentOf(self::OLD, $cents, $this->processor->intents[$own]['metadata']);

        $this->get($url . '?payment_intent=' . self::OLD . '&redirect_status=succeeded');

        $this->assertSame([0, 0.0], $this->fulfilled($kind));
        $this->assertSame([], $this->booked());
    }

    /** SEC-01: the payment is this checkout's own, and has already been booked once. */
    #[DataProvider('handlers')]
    #[WithoutErrorHandler]
    public function testAPaymentAlreadyInTheBooksBuysNothingMore(string $url, string $kind, int $cents): void
    {
        $intent = $this->begin($kind);
        $this->payIntent($intent);
        ConnectionManager::get('test')->insert('payments', [
            'id' => '8b471000-0000-4000-8000-0000000000f1', 'payment_type_id' => self::BLOCK,
            'user_id' => self::MEMBER, 'direction' => 'inbound', 'amount' => $cents / 100,
            'provider' => 'stripe', 'provider_transaction_id' => 'ch_' . substr($intent, 3), 'status' => 'succeeded',
        ]);

        $this->get($url . '?payment_intent=' . $intent . '&redirect_status=succeeded');

        $this->assertSame([0, 0.0], $this->fulfilled($kind));
        $this->assertCount(1, $this->booked());
    }

    /** SEC-01: `processing` is not paid; it can still fail, and nothing would undo the purchase. */
    #[DataProvider('handlers')]
    #[WithoutErrorHandler]
    public function testAPaymentStillProcessingIsNotPaid(string $url, string $kind, int $cents): void
    {
        $intent = $this->begin($kind);
        $this->payIntent($intent, 'processing');

        $this->get($url . '?payment_intent=' . $intent . '&redirect_status=succeeded');

        $this->assertSame([0, 0.0], $this->fulfilled($kind));
        $this->assertSame([], $this->booked());
    }

    /** SEC-07: agree the price of a small cart, fill the cart, then pay the small price. */
    #[WithoutErrorHandler]
    public function testAStoreCartEnlargedAfterwardsIsNotWhatWasPaidFor(): void
    {
        $small = $this->begin('store');
        $this->session(['Store' => ['cart' => [self::DEAR => 5]] + $this->sessionOf('Store')]);
        $large = $this->askToPay('/store/payment-intent');
        $this->assertSame(50000, $this->processor->intents[$large]['amount']);
        $this->payIntent($small);

        $this->get('/store/payment-return?payment_intent=' . $small . '&redirect_status=succeeded');

        $this->assertSame([1, 5.0], $this->fulfilled('store'), 'what that payment was for, and no more');
        $this->assertSame([5.0], $this->booked());
    }

    /** SEC-07: the same, with a group order. */
    #[WithoutErrorHandler]
    public function testAGroupOrderEnlargedAfterwardsIsNotWhatWasPaidFor(): void
    {
        $small = $this->begin('group');
        $this->post('/store/group-order/' . self::GROUP_ORDER, [
            'store_group' => [self::DEAR => [self::DEAR => 5]],
        ]);
        $this->keepSession();
        $large = $this->askToPay('/store/group-order/' . self::GROUP_ORDER . '/payment-intent');
        $this->assertSame(50000, $this->processor->intents[$large]['amount']);
        $this->payIntent($small);

        $this->get(
            '/store/group-order/' . self::GROUP_ORDER . '/payment-return?payment_intent=' . $small
            . '&redirect_status=succeeded',
        );

        $this->assertSame([1, 5.0], $this->fulfilled('group'));
        $this->assertSame([5.0], $this->booked());
    }

    /** SEC-07: merchandise added to a registration after its price was agreed. */
    #[WithoutErrorHandler]
    public function testMerchandiseAddedAfterwardsIsNotPaidForByTheRegistration(): void
    {
        $intent = $this->begin('season');
        $this->payIntent($intent);
        $key = 'SeasonReg_' . self::BLOCK;
        $this->session([$key => [
            'step4' => ['store_regular' => [self::DEAR => [self::DEAR => 3]], 'store_group' => []],
        ] + $this->sessionOf($key)]);

        $this->get('/seasons/payment-return/' . self::BLOCK . '?payment_intent=' . $intent . '&redirect_status=succeeded');

        $this->assertSame([1, 410.0], $this->fulfilled('season'), 'what that payment was for, and no more');
        $this->assertSame([410.0], $this->booked());
        $this->assertFalse(TableRegistry::getTableLocator()->get('StoreOrders')->exists(['user_id' => self::MEMBER]));
    }

    /** SEC-07: a dearer package chosen after the price of the cheaper one was agreed. */
    #[WithoutErrorHandler]
    public function testADearerPackageChosenAfterwardsIsNotPaidFor(): void
    {
        $intent = $this->begin('season');
        $this->payIntent($intent);
        ConnectionManager::get('test')->update('season_memberships', ['total_cost' => 900], ['id' => self::MEMBERSHIP]);

        $this->get('/seasons/payment-return/' . self::BLOCK . '?payment_intent=' . $intent . '&redirect_status=succeeded');

        $this->assertSame([0, 0.0], $this->fulfilled('season'));
        $this->assertSame([], $this->booked());
    }

    /** BUG-01: bought in the storefront, or with a membership of an earlier pass: not this one's to clear. */
    #[WithoutErrorHandler]
    public function testARegistrationLeavesWhatTheMemberAlreadyBoughtInTheGroupOrder(): void
    {
        $this->groupItem(['notes' => 'storefront', 'is_paid' => 1]);
        $this->groupItem(['notes' => 'earlier membership', 'is_paid' => 1, 'season_membership_id' => self::OTHER_MEMBERSHIP]);
        $this->groupItem(['notes' => 'earlier, unpaid', 'season_membership_id' => self::OTHER_MEMBERSHIP]);

        $this->registerWith([]);

        $this->assertSame(
            ['earlier membership x1 paid', 'earlier, unpaid x1 unpaid', 'storefront x1 paid'],
            $this->groupItems(),
        );
    }

    /** What was chosen before paying by cheque is replaced by what is paid for by card, not added to. */
    #[WithoutErrorHandler]
    public function testPayingByCardAfterAskingToPayOfflineOrdersOnce(): void
    {
        $this->groupItem(['notes' => 'chosen offline', 'season_membership_id' => self::MEMBERSHIP, 'quantity' => 3]);

        $this->registerWith([self::BLOCK => [self::BLOCK => 2]]);

        $this->assertSame([' x2 paid'], $this->groupItems());
        $this->assertSame([420.0], $this->booked());
    }

    /** The club has handed one over already, or called one off: neither is taken off the list. */
    #[WithoutErrorHandler]
    public function testWhatTheClubHasDealtWithStaysAndIsNotOrderedAgain(): void
    {
        $this->groupItem([
            'notes' => 'handed over', 'season_membership_id' => self::MEMBERSHIP, 'is_received' => 1,
        ]);
        $this->groupItem([
            'notes' => 'called off', 'season_membership_id' => self::MEMBERSHIP, 'status' => 'cancelled',
        ]);

        $this->registerWith([self::BLOCK => [self::BLOCK => 3]]);

        $items = $this->groupItems();
        $this->assertContains('handed over x1 paid', $items);
        $this->assertContains(' x2 paid', $items);
        $this->assertCount(3, $items);
    }

    /** Pay for a registration with these group items chosen, by card. @param array<int, array<int, int>> $chosen */
    private function registerWith(array $chosen): void
    {
        $this->session([
            'Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER),
            'SeasonReg_' . self::BLOCK => [
                'membership_id' => self::MEMBERSHIP, 'step4' => ['store_regular' => [], 'store_group' => $chosen],
            ],
        ]);
        $intent = $this->askToPay('/seasons/payment-intent/' . self::BLOCK);
        $this->payIntent($intent);
        $this->get('/seasons/payment-return/' . self::BLOCK . '?payment_intent=' . $intent . '&redirect_status=succeeded');
        $this->assertSame([1, 410.0], $this->fulfilled('season'));
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function groupItem(array $fields): void
    {
        ConnectionManager::get('test')->insert('store_group_order_user_items', $fields + [
            'store_group_order_id' => self::GROUP_ORDER, 'user_id' => self::MEMBER,
            'store_product_variant_id' => self::BLOCK, 'quantity' => 1, 'is_paid' => 0, 'is_received' => 0,
            'status' => 'active',
        ]);
    }

    /**
     * @return list<string>
     */
    private function groupItems(): array
    {
        $items = TableRegistry::getTableLocator()->get('StoreGroupOrderUserItems')->find()
            ->where(['store_group_order_id' => self::GROUP_ORDER])->all()
            ->map(fn($i) => $i->notes . ' x' . $i->quantity . ($i->is_paid ? ' paid' : ' unpaid'))->toList();
        sort($items);

        return $items;
    }

    /** Sign in with a $5 store item, a $5 group item or a $410 membership chosen, and ask to pay. */
    private function begin(string $kind): string
    {
        $auth = ['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER)];
        $group = 'StoreGroupOrder_' . self::GROUP_ORDER;
        $this->session($auth + match ($kind) {
            'store' => ['Store' => ['cart' => [self::BLOCK => 1]]],
            'group' => [$group => ['items' => [self::BLOCK => 1]]],
            'season' => ['SeasonReg_' . self::BLOCK => ['membership_id' => self::MEMBERSHIP]],
        });

        return $this->askToPay(match ($kind) {
            'store' => '/store/payment-intent',
            'group' => '/store/group-order/' . self::GROUP_ORDER . '/payment-intent',
            'season' => '/seasons/payment-intent/' . self::BLOCK,
        });
    }

    private function askToPay(string $url): string
    {
        $this->post($url);
        $this->assertResponseOk();
        $json = json_decode((string)$this->_response->getBody(), true);
        $this->assertNull($json['error']);
        $this->keepSession();

        return $json['payment_intent_id'];
    }

    /** What the last request left in the session is what the next one starts with. */
    private function keepSession(): void
    {
        $this->session((array)($_SESSION ?? []));
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionOf(string $key): array
    {
        return (array)($_SESSION[$key] ?? []);
    }

    /**
     * How many purchases of this kind count as paid, and what they are worth.
     *
     * @return array{0: int, 1: float}
     */
    private function fulfilled(string $kind): array
    {
        $locator = TableRegistry::getTableLocator();
        if ($kind === 'store') {
            $orders = $locator->get('StoreOrders')->find()->where(['user_id' => self::MEMBER])->all();

            return [$orders->count(), (float)$orders->sumOf('total')];
        }
        if ($kind === 'group') {
            $items = $locator->get('StoreGroupOrderUserItems')->find()
                ->where(['StoreGroupOrderUserItems.user_id' => self::MEMBER, 'is_paid' => true])
                ->contain(['StoreProductVariants' => ['StoreProducts']])->all();

            return [$items->count(), (float)$items->sumOf(
                fn($i) => $i->quantity * $i->store_product_variant->store_product->base_price,
            )];
        }
        $paid = $locator->get('SeasonMemberships')->find()->where(['id' => self::MEMBERSHIP, 'is_paid' => true])->all();

        return [$paid->count(), (float)$paid->sumOf('total_cost')];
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
        $locator = TableRegistry::getTableLocator();
        $payments = $locator->get('Payments')->find()->where(['user_id' => self::MEMBER])->all()->extract('id')->toList();
        if ($payments !== []) {
            $c->deleteQuery('payment_items')->where(['payment_id IN' => $payments])->execute();
        }
        $c->delete('payments', ['user_id' => self::MEMBER]);
        $orders = $locator->get('StoreOrders')->find()->where(['user_id' => self::MEMBER])->all()->extract('id')->toList();
        if ($orders !== []) {
            $c->deleteQuery('store_order_items')->where(['store_order_id IN' => $orders])->execute();
        }
        $c->delete('store_orders', ['user_id' => self::MEMBER]);
        $c->delete('store_group_order_user_items', ['store_group_order_id' => self::GROUP_ORDER]);
        $c->delete('store_group_order_items', ['store_group_order_id' => self::GROUP_ORDER]);
        $c->delete('store_group_orders', ['id' => self::GROUP_ORDER]);
        $c->delete('season_memberships', ['id' => self::MEMBERSHIP]);
        $c->delete('store_products_seasons', ['season_id' => self::BLOCK]);
        foreach (['store_product_variants', 'store_products', 'store_order_statuses'] as $table) {
            $c->deleteQuery($table)->where(['id IN' => [self::BLOCK, self::DEAR, self::CLOSED]])->execute();
        }
        $c->delete('seasons', ['id' => self::BLOCK]);
        $c->delete('payment_types', ['id' => self::BLOCK]);
        $c->delete('users', ['id' => self::MEMBER]);
        $c->delete('site_settings', ['setting_key' => 'locales']);
    }
}
