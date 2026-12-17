<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Store;

use App\Model\Table\StoreInventoryMovementReasonsTable;
use App\Model\Table\StoreOrderStatusesTable;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\FakeStripeTrait;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestEmailTransport;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Giving store money back, and goods changing hands.
 *
 * An item is "refunded" when money went back, what goes back is what was paid, and a shirt is on
 * the shelf or with its owner: never both, and never twice.
 */
class StoreRefundsTest extends AppTestCase
{
    use EmailTrait;
    use FakeStripeTrait;
    use IntegrationTestTrait;

    private const ID = 98951;
    private const CODES = ['pending', 'paid', 'fulfilled', 'cancelled', 'refunded'];
    private const ADMIN = '9ca50000-0000-4000-8000-000000000001';
    private const BUYER = '9ca50000-0000-4000-8000-000000000002';
    private const OTHER = '9ca50000-0000-4000-8000-000000000003';
    private const GROUP_ORDER = '9ca50000-0000-4000-8000-000000000004';
    private const OTHER_ORDER = '9ca50000-0000-4000-8000-000000000005';
    private const ORDER = '9ca50000-0000-4000-8000-000000000006';
    private const SWIMMER = '9ca50000-0000-4000-8000-000000000007';
    private const REGISTRATION = '9ca50000-0000-4000-8000-000000000008';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $this->startFakeStripe();
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        foreach (['stripe', 'cash', 'etransfer', 'cheque'] as $i => $code) {
            $c->insert('payment_types', ['id' => self::ID + $i, 'code' => $code, 'is_system_type' => 1]);
        }
        foreach (self::CODES as $i => $code) {
            $c->insert('store_order_statuses', ['id' => self::ID + $i, 'code' => $code]);
        }
        // The real one remembers each code's id for the life of the process.
        TableRegistry::getTableLocator()->set('StoreOrderStatuses', new class ([
            'alias' => 'StoreOrderStatuses', 'table' => 'store_order_statuses', 'connection' => $c,
        ]) extends StoreOrderStatusesTable {
            public function idForCode(string $code): ?int
            {
                return $this->find()->where(['StoreOrderStatuses.code' => $code])->first()?->id;
            }
        });
        foreach (['sale', 'customer_return'] as $i => $code) {
            $c->insert('store_inventory_movement_reasons', ['id' => self::ID + $i, 'code' => $code]);
        }
        TableRegistry::getTableLocator()->set('StoreInventoryMovementReasons', new class ([
            'alias' => 'StoreInventoryMovementReasons', 'table' => 'store_inventory_movement_reasons',
            'connection' => $c,
        ]) extends StoreInventoryMovementReasonsTable {
            public function idForCode(string $code): ?int
            {
                return $this->find()->where(['StoreInventoryMovementReasons.code' => $code])->first()?->id;
            }
        });
        $c->insert('seasons', [
            'id' => self::ID, 'start_date' => date('Y-m-d', strtotime('-1 month')),
            'end_date' => date('Y-m-d', strtotime('+6 months')),
        ]);
        $c->insert('meets', ['id' => self::ID, 'is_published' => 1, 'age_rule' => 'age_on_dec31']);
        $c->insert('store_products', ['id' => self::ID, 'base_price' => 20, 'is_active' => 1]);
        $c->insert('content_translations', [
            'model' => 'StoreProducts', 'foreign_key' => self::ID, 'field' => 'name',
            'locale' => 'en', 'content' => 'Club shirt',
        ]);
        foreach (['refunded', 'fulfilled'] as $i => $event) {
            $c->insert('email_templates', [
                'id' => self::ID + $i, 'slug' => 'sr-' . $event, 'name' => 'sr-' . $event, 'category' => 'system',
                'subject' => 'Your order', 'body_html' => '{{body}}', 'default_body' => '{{order.items}}', 'is_active' => 1,
            ]);
            foreach (['subject' => 'Your order', 'default_body' => '{{order.items}}'] as $field => $text) {
                $c->insert('content_translations', [
                    'model' => 'EmailTemplates', 'foreign_key' => self::ID + $i, 'field' => $field,
                    'locale' => 'en', 'content' => $text,
                ]);
            }
            $c->insert('email_triggers', [
                'id' => self::ID + $i, 'event_key' => 'store_order.' . $event, 'email_template_id' => self::ID + $i,
                'recipient_roles' => '["subject"]', 'is_active' => 1,
            ]);
        }
        $c->insert('store_product_variants', ['id' => self::ID, 'store_product_id' => self::ID, 'quantity' => 10]);
        foreach ([self::ADMIN => 'Addie', self::BUYER => 'Bo', self::OTHER => 'Otto'] as $id => $name) {
            $c->insert('users', [
                'id' => $id, 'username' => 'sr-' . $name, 'email' => strtolower("sr-$name@example.test"),
                'password' => 'x', 'role' => 'user', 'is_superuser' => (int)($id === self::ADMIN), 'active' => 1,
                'first_name' => $name, 'last_name' => 'Refund',
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        foreach ([self::GROUP_ORDER => ['season_id' => self::ID], self::OTHER_ORDER => ['meet_id' => self::ID]] as $id => $of) {
            $c->insert('store_group_orders', $of + [
                'id' => $id, 'store_order_status_id' => self::ID, 'deadline' => '2026-01-01 00:00:00',
            ]);
        }
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    protected function tearDown(): void
    {
        $this->stopFakeStripe();
        $this->wipe();
        parent::tearDown();
    }

    // ── BUG-09, BUG-10: a group order item ────────────────────────────────────

    #[WithoutErrorHandler]
    public function testCancellingWhatAMemberPaidForSendsTheirMoneyBack(): void
    {
        $this->paid(self::BUYER, 60, 'ch_buyer');
        $this->paid(self::OTHER, 90, 'ch_other');
        $item = $this->item(['quantity' => 2, 'unit_price' => 30]);
        // Dearer now, and that is nothing to do with them.
        ConnectionManager::get('test')->update('store_product_variants', ['price' => 45], ['id' => self::ID]);

        $this->cancel($item);

        $this->assertSame('refunded', $this->itemNow($item)->status);
        $refund = array_values($this->processor->refunds);
        $this->assertCount(1, $refund);
        $this->assertSame([6000, 'ch_buyer'], [$refund[0]['amount'], $refund[0]['charge']], 'theirs, and what they paid');
        $this->assertSame([[self::BUYER, 60.0, 'stripe']], $this->givenBack());
    }

    #[WithoutErrorHandler]
    public function testAPriceOfNothingTodayStillRefundsWhatWasPaid(): void
    {
        $this->paid(self::BUYER, 30, 'ch_buyer');
        $item = $this->item(['unit_price' => 30]);
        ConnectionManager::get('test')->update('store_product_variants', ['price' => 0], ['id' => self::ID]);

        $this->cancel($item);

        $this->assertSame([[self::BUYER, 30.0, 'stripe']], $this->givenBack());
    }

    #[WithoutErrorHandler]
    public function testARefusedRefundLeavesTheItemAsItWas(): void
    {
        $this->paid(self::BUYER, 30, 'ch_buyer');
        $item = $this->item(['unit_price' => 30]);
        $this->processor->refuseRefunds = true;

        $this->cancel($item);

        $this->assertResponseCode(400);
        $this->assertSame('active', $this->itemNow($item)->status);
        $this->assertNull($this->itemNow($item)->status_changed_at);
        $this->assertSame([], $this->givenBack());
    }

    #[WithoutErrorHandler]
    public function testWhatWasNotPaidByCardAsksHowItIsPaidBack(): void
    {
        $item = $this->item(['unit_price' => 30]);

        $this->cancel($item);
        $this->assertTrue(json_decode((string)$this->_response->getBody(), true)['needs_method'] ?? false);
        $this->assertSame('active', $this->itemNow($item)->status);

        $this->cancel($item, ['refund_method' => 'etransfer']);
        $this->assertResponseOk();
        $this->assertSame('refunded', $this->itemNow($item)->status);
        $this->assertSame([[self::BUYER, 30.0, 'etransfer']], $this->givenBack());
    }

    #[WithoutErrorHandler]
    public function testAnItemThatCostNothingIsCancelledNotRefunded(): void
    {
        $item = $this->item(['unit_price' => 0]);

        $this->cancel($item);

        $this->assertResponseOk();
        $this->assertSame('cancelled', $this->itemNow($item)->status);
        $this->assertSame([], $this->givenBack());
    }

    /** The page read its token from a tag no layout prints, so every button on it was refused. */
    #[WithoutErrorHandler]
    public function testTheStoreManagersButtonsSendTheToken(): void
    {
        $this->get('/admin/store/manager');

        $this->assertResponseOk();
        $this->assertResponseNotContains('meta[name="csrfToken"]');
        $token = $this->_controller->getRequest()->getAttribute('csrfToken');
        $this->assertNotEmpty($token);
        $this->assertResponseContains('const csrfToken = ' . json_encode($token));
    }

    /** Bought in the store, from a meet's group order: the same button, on the meet's screen. */
    #[WithoutErrorHandler]
    public function testTheMeetScreenRefundsThemToo(): void
    {
        $this->paid(self::BUYER, 30, 'ch_buyer', self::OTHER_ORDER);
        $item = $this->item(['unit_price' => 30, 'store_group_order_id' => self::OTHER_ORDER]);
        $this->post('/admin/meet/meets/cancel-group-item/' . self::ID . '/' . $item);

        $this->assertSame('refunded', $this->itemNow($item)->status);
        $this->assertSame([[self::BUYER, 30.0, 'stripe']], $this->givenBack());
        $this->assertMailSentTo('sr-bo@example.test');
    }

    /** Asking the card processor for nothing failed, and so did cancelling something free. */
    #[WithoutErrorHandler]
    public function testSomethingFreeFromStockCanBeCancelledAtAMeet(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('meet_swimmers', [
            'id' => self::SWIMMER, 'meet_id' => self::ID, 'first_name' => 'Bo', 'last_name' => 'Refund',
            'email' => 'sr-swimmer@example.test',
        ]);
        $c->insert('meet_swimmer_registrations', [
            'id' => self::REGISTRATION, 'meet_swimmer_id' => self::SWIMMER, 'payment_status' => 'paid',
        ]);
        $c->insert('store_orders', [
            'id' => self::ORDER, 'season_id' => self::ID, 'meet_swimmer_registration_id' => self::REGISTRATION,
            'total' => 0,
            'store_order_status_id' => self::ID + 1,
        ]);
        $c->insert('store_order_items', [
            'store_order_id' => self::ORDER, 'store_product_variant_id' => self::ID, 'quantity' => 1, 'unit_price' => 0,
        ]);

        $this->post(
            '/admin/meet/meets/cancel-regular-item/' . self::ID . '/' . self::REGISTRATION . '/' . self::ID,
        );

        $line = TableRegistry::getTableLocator()->get('StoreOrderItems')->find()
            ->where(['store_order_id' => self::ORDER])->firstOrFail();
        $this->assertSame(1, (int)$line->get('quantity_cancelled'));
        $this->assertSame([], $this->givenBack());
    }

    /** The email about an entry's whole order named each group item twice. */
    #[WithoutErrorHandler]
    public function testHandingOverAnEntrysOrderNamesEachItemOnce(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('meet_swimmers', [
            'id' => self::SWIMMER, 'meet_id' => self::ID, 'first_name' => 'Bo', 'last_name' => 'Refund',
            'email' => 'sr-swimmer@example.test',
        ]);
        $c->insert('meet_swimmer_registrations', [
            'id' => self::REGISTRATION, 'meet_swimmer_id' => self::SWIMMER, 'payment_status' => 'paid',
        ]);
        $this->item([
            'store_group_order_id' => self::OTHER_ORDER, 'meet_swimmer_registration_id' => self::REGISTRATION,
            'user_id' => null, 'quantity' => 2,
        ]);

        $this->post('/admin/meet/meets/fulfill-swimmer-order/' . self::ID . '/' . self::REGISTRATION);

        $this->assertResponseContains('"groupCount":1');
        $this->assertSame(8, $this->onShelf());
        $this->assertMailSentTo('sr-swimmer@example.test');
        $body = TestEmailTransport::getMessages()[0]->getBodyHtml();
        $this->assertSame(1, substr_count($body, 'Club shirt'), $body);
    }

    /** A press on what was handed over already wrote to the swimmer again. */
    #[WithoutErrorHandler]
    public function testHandingOverOneItemTwiceTellsThemOnce(): void
    {
        $this->anEntry();
        $item = $this->item([
            'store_group_order_id' => self::OTHER_ORDER, 'meet_swimmer_registration_id' => self::REGISTRATION,
            'user_id' => null,
        ]);

        $this->post('/admin/meet/meets/fulfill-group-item/' . self::ID . '/' . $item);
        $this->assertResponseContains('"ok":true');
        $this->assertMailCount(1);
        $this->cleanupEmailTrait();
        // Later that day: a repeat within ten minutes is dropped anyway.
        TableRegistry::getTableLocator()->get('EmailLogs')->updateAll(
            ['sent_at' => new DateTime('-1 hour')],
            ['recipient_filter LIKE' => '%sr-swimmer@example.test%'],
        );
        $this->post('/admin/meet/meets/fulfill-group-item/' . self::ID . '/' . $item);

        $this->assertResponseContains('"ok":true');
        $this->assertNoMailSent();
        $this->assertSame(9, $this->onShelf());
    }

    /** The meet in the address is the one whose orders are handed over. */
    #[WithoutErrorHandler]
    public function testAnEntryIsHandedItsOrderFromItsOwnMeetOnceOnly(): void
    {
        $this->anEntry();
        $c = ConnectionManager::get('test');
        $c->insert('store_orders', [
            'id' => self::ORDER, 'season_id' => self::ID, 'meet_swimmer_registration_id' => self::REGISTRATION,
            'total' => 20, 'store_order_status_id' => self::ID + 1,
        ]);
        $c->insert('store_order_items', [
            'store_order_id' => self::ORDER, 'store_product_variant_id' => self::ID, 'quantity' => 2, 'unit_price' => 10,
        ]);
        $elsewhere = self::ID + 1;

        $this->post("/admin/meet/meets/fulfill-regular-item/$elsewhere/" . self::REGISTRATION . '/' . self::ID);
        $this->assertResponseContains('"ok":false');
        $this->post("/admin/meet/meets/fulfill-swimmer-order/$elsewhere/" . self::REGISTRATION);
        $this->assertResponseContains('"ok":false');
        $this->assertSame(10, $this->onShelf());

        $this->post('/admin/meet/meets/fulfill-regular-item/' . self::ID . '/' . self::REGISTRATION . '/' . self::ID);
        $this->assertResponseContains('"ok":true');
        $this->post('/admin/meet/meets/fulfill-regular-item/' . self::ID . '/' . self::REGISTRATION . '/' . self::ID);
        $this->assertResponseContains('"ok":false');
        $this->assertSame(8, $this->onShelf());
        $this->assertSame([-2], $this->movements());
    }

    private function anEntry(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('meet_swimmers', [
            'id' => self::SWIMMER, 'meet_id' => self::ID, 'first_name' => 'Bo', 'last_name' => 'Refund',
            'email' => 'sr-swimmer@example.test',
        ]);
        $c->insert('meet_swimmer_registrations', [
            'id' => self::REGISTRATION, 'meet_swimmer_id' => self::SWIMMER, 'payment_status' => 'paid',
        ]);
    }

    // ── BUG-15: handing a group order over ────────────────────────────────────

    #[WithoutErrorHandler]
    public function testPickingUpTakesTheGoodsOffTheShelf(): void
    {
        $waiting = $this->item(['quantity' => 2]);
        $cancelled = $this->item(['status' => 'cancelled']);
        $collected = $this->item(['is_received' => 1]);

        $this->post('/admin/store/group-orders/mark-all-received/' . self::GROUP_ORDER);

        $this->assertTrue((bool)$this->itemNow($waiting)->is_received);
        $this->assertFalse((bool)$this->itemNow($cancelled)->is_received, 'nobody picks up what was cancelled');
        $this->assertTrue((bool)$this->itemNow($collected)->is_received);
        $this->assertSame(8, $this->onShelf());
        $this->assertSame([-2], $this->movements());

        $this->post('/admin/store/group-orders/mark-all-received/' . self::GROUP_ORDER);
        $this->assertSame(8, $this->onShelf(), 'once');

        $this->toggle($waiting);
        $this->assertFalse((bool)$this->itemNow($waiting)->is_received);
        $this->assertSame(10, $this->onShelf(), 'marked by mistake: back');
        $this->toggle($waiting);
        $this->assertSame(8, $this->onShelf());
    }

    #[WithoutErrorHandler]
    public function testOnlyThisOrdersLiveItemsAreToggled(): void
    {
        $elsewhere = $this->item(['store_group_order_id' => self::OTHER_ORDER]);
        $cancelled = $this->item(['status' => 'refunded']);

        $this->toggle($elsewhere);
        $this->toggle($cancelled);

        $this->assertFalse((bool)$this->itemNow($elsewhere)->is_received);
        $this->assertFalse((bool)$this->itemNow($cancelled)->is_received);
        $this->assertSame(10, $this->onShelf());
    }

    // ── BUG-21: goods coming back ─────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testGoodsGoBackOnTheShelfOnce(): void
    {
        $this->collectedOrder();

        $this->refundOrder(10);
        $this->assertSame(12, $this->onShelf());
        $this->refundOrder(10);
        $this->assertSame(12, $this->onShelf(), 'the second half of the money, not two more shirts');

        $this->post('/admin/store/manager/cancel-order/' . self::ORDER);
        $this->assertSame(12, $this->onShelf());
        $this->assertCount(2, $this->givenBack());
    }

    #[WithoutErrorHandler]
    public function testARefusedRefundPutsNothingBack(): void
    {
        $this->collectedOrder();
        $this->processor->refuseRefunds = true;

        $this->refundOrder(10);

        $this->assertSame([], $this->givenBack());
        $this->assertSame(10, $this->onShelf());
    }

    /** Money taken by card for something in a group order, or against the order itself. */
    private function paid(string $userId, float $amount, string $charge, string $for = self::GROUP_ORDER): void
    {
        $c = ConnectionManager::get('test');
        $id = substr($userId, 0, -2) . ($userId === self::BUYER ? 'a1' : 'a2');
        $c->insert('payments', [
            'id' => $id, 'payment_type_id' => self::ID, 'user_id' => $userId, 'direction' => 'inbound',
            'amount' => $amount, 'provider' => 'stripe', 'provider_transaction_id' => $charge, 'status' => 'succeeded',
            'created' => $userId === self::BUYER ? '2026-01-01 00:00:00' : '2026-01-02 00:00:00',
        ]);
        $c->insert('payment_items', [
            'payment_id' => $id, 'model' => $for === self::ORDER ? 'StoreOrders' : 'StoreGroupOrders',
            'foreign_key' => $for, 'amount' => $amount,
        ]);
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function item(array $fields): int
    {
        $items = TableRegistry::getTableLocator()->get('StoreGroupOrderUserItems');
        $item = $items->newEmptyEntity();
        $item->patch($fields + [
            'store_group_order_id' => self::GROUP_ORDER, 'user_id' => self::BUYER, 'quantity' => 1,
            'store_product_variant_id' => self::ID, 'is_paid' => true, 'is_received' => false, 'status' => 'active',
        ], ['guard' => false]);

        return (int)$items->saveOrFail($item)->get('id');
    }

    private function itemNow(int $id): EntityInterface
    {
        return TableRegistry::getTableLocator()->get('StoreGroupOrderUserItems')->get($id);
    }

    /**
     * @param array<string, string> $data
     */
    private function cancel(int $item, array $data = []): void
    {
        $this->post('/admin/store/manager/cancel-group-item/' . self::GROUP_ORDER . '/' . $item, $data);
    }

    private function toggle(int $item): void
    {
        $this->post('/admin/store/group-orders/toggle-received/' . self::GROUP_ORDER . '/' . $item);
    }

    /** Two at $20, paid for and collected. */
    private function collectedOrder(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('store_orders', [
            'id' => self::ORDER, 'season_id' => self::ID, 'user_id' => self::BUYER, 'total' => 40,
            'store_order_status_id' => self::ID + 2,
        ]);
        $c->insert('store_order_items', [
            'store_order_id' => self::ORDER, 'store_product_variant_id' => self::ID, 'quantity' => 2,
            'quantity_received' => 2, 'unit_price' => 20,
        ]);
        $this->paid(self::BUYER, 40, 'ch_buyer', self::ORDER);
    }

    private function refundOrder(int $dollars): void
    {
        $this->post('/admin/store/orders/refund/' . self::ORDER, [
            'refund_type' => 'partial', 'amount' => (string)$dollars, 'restock' => '1',
            'refund_form_token' => uniqid('t', true),
        ]);
    }

    /**
     * @return list<array{0: string, 1: float, 2: string}>
     */
    private function givenBack(): array
    {
        return TableRegistry::getTableLocator()->get('Payments')->find()
            ->where(['direction' => 'outbound', 'user_id IN' => [self::BUYER, self::OTHER]])->all()
            ->map(fn($p) => [$p->user_id, (float)$p->amount, $p->provider])->toList();
    }

    private function onShelf(): int
    {
        return (int)TableRegistry::getTableLocator()->get('StoreProductVariants')->get(self::ID)->quantity;
    }

    /**
     * @return list<int>
     */
    private function movements(): array
    {
        return TableRegistry::getTableLocator()->get('StoreInventoryMovements')->find()
            ->where(['store_product_variant_id' => self::ID])->all()->extract('change_amount')->toList();
    }

    /** Bug: a restock was in the total of the store's expenses, and not among the lines above it. */
    #[WithoutErrorHandler]
    public function testARestockIsListedAmongTheStoresExpenses(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('club_expenses', [
            'id' => self::ID, 'model' => 'Store', 'foreign_key' => self::GROUP_ORDER, 'club_expense_type_id' => 1,
            'amount' => 87.65, 'date' => date('Y-m-d'),
        ]);
        foreach (['', '?season=all'] as $period) {
            $this->get('/admin/store/manager/finances' . $period);

            $this->assertResponseOk();
            $this->assertResponseContains('/admin/season/expenses/edit/' . self::ID);
        }
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $people = [self::ADMIN, self::BUYER, self::OTHER];
        $payments = TableRegistry::getTableLocator()->get('Payments')->find()
            ->where(['user_id IN' => $people])->orderBy(['direction' => 'DESC'])->all()->extract('id')->toList();
        foreach ($payments as $id) {
            $c->delete('payment_items', ['payment_id' => $id]);
            $c->delete('payments', ['id' => $id]);
        }
        $c->delete('club_expenses', ['id' => self::ID]);
        foreach ([self::ID, self::ID + 1] as $id) {
            $c->delete('content_translations', ['model' => 'EmailTemplates', 'foreign_key' => $id]);
            $c->delete('email_triggers', ['id' => $id]);
            $c->delete('email_logs', ['email_template_id' => $id]);
            $c->delete('email_templates', ['id' => $id]);
        }
        $c->delete('content_translations', ['model' => 'StoreProducts', 'foreign_key' => self::ID]);
        $c->delete('store_order_items', ['store_order_id' => self::ORDER]);
        $c->delete('store_orders', ['id' => self::ORDER]);
        foreach ([self::GROUP_ORDER, self::OTHER_ORDER] as $id) {
            $c->delete('store_group_order_user_items', ['store_group_order_id' => $id]);
            $c->delete('store_group_orders', ['id' => $id]);
        }
        $c->delete('store_inventory_movements', ['store_product_variant_id' => self::ID]);
        foreach ([self::ID, self::ID + 1] as $id) {
            $c->delete('store_inventory_movement_reasons', ['id' => $id]);
        }
        $c->delete('store_product_variants', ['id' => self::ID]);
        $c->delete('store_products', ['id' => self::ID]);
        $c->delete('meet_swimmer_registrations', ['id' => self::REGISTRATION]);
        $c->delete('meet_swimmers', ['id' => self::SWIMMER]);
        $c->delete('meets', ['id' => self::ID]);
        $c->delete('seasons', ['id' => self::ID]);
        foreach (range(0, 4) as $i) {
            $c->delete('store_order_statuses', ['id' => self::ID + $i]);
            $c->delete('payment_types', ['id' => self::ID + $i]);
        }
        foreach ($people as $id) {
            $c->delete('users', ['id' => $id]);
        }
        $c->delete('site_settings', ['setting_key' => 'locales']);
    }
}
