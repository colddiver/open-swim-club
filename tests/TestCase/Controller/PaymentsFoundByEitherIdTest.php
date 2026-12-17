<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\FakeStripeTrait;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * A card payment has two ids at the processor, the intent's and the charge's, and a row here may
 * hold either. Whatever looks one up has to find it by both, or the money is counted twice or not
 * at all.
 */
class PaymentsFoundByEitherIdTest extends AppTestCase
{
    use EmailTrait;
    use FakeStripeTrait;
    use IntegrationTestTrait;

    private const ID = 98961;
    private const ADMIN = '9cb60000-0000-4000-8000-000000000001';
    private const SWIMMER = '9cb60000-0000-4000-8000-000000000002';
    private const REGISTRATION = '9cb60000-0000-4000-8000-000000000003';
    private const PAYMENT = '9cb60000-0000-4000-8000-000000000004';
    private const ORDER = '9cb60000-0000-4000-8000-000000000005';
    private const INTENT = 'pi_either98961';
    private const CHARGE = 'ch_either98961';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $this->startFakeStripe();
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->insert('payment_types', ['id' => self::ID, 'code' => 'stripe', 'is_system_type' => 1]);
        $c->insert('payment_refund_reasons', ['id' => self::ID, 'code' => 'charged_back']);
        $c->insert('users', [
            'id' => self::ADMIN, 'username' => 'either', 'email' => 'either@example.test', 'password' => 'x',
            'role' => 'user', 'is_superuser' => 1, 'active' => 1, 'first_name' => 'Edie', 'last_name' => 'Either',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('meets', ['id' => self::ID, 'is_published' => 1, 'age_rule' => 'age_on_dec31']);
        $c->insert('meet_swimmers', [
            'id' => self::SWIMMER, 'meet_id' => self::ID, 'user_id' => self::ADMIN,
            'first_name' => 'Edie', 'last_name' => 'Either', 'email' => 'either@example.test',
        ]);
        $c->insert('meet_swimmer_registrations', [
            'id' => self::REGISTRATION, 'meet_swimmer_id' => self::SWIMMER, 'payment_status' => 'paid',
            'registration_status' => 'confirmed', 'provider_payment_reference' => self::INTENT,
        ]);
        $c->insert('store_products', ['id' => self::ID, 'base_price' => 20, 'is_active' => 1]);
        $c->insert('store_product_variants', ['id' => self::ID, 'store_product_id' => self::ID, 'quantity' => 10]);
        $c->insert('store_group_orders', [
            'id' => self::ORDER, 'meet_id' => self::ID, 'deadline' => '2026-01-01 00:00:00',
        ]);
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    protected function tearDown(): void
    {
        $this->stopFakeStripe();
        $this->wipe();
        parent::tearDown();
    }

    /** BUG-12: the webhook put the charge's id where the intent's was; the refund then named no payment. */
    #[WithoutErrorHandler]
    public function testARefundNamesThePaymentItCameFrom(): void
    {
        $this->payment(self::CHARGE, self::INTENT);
        $this->intentOf(self::INTENT, 2000, []);
        $items = TableRegistry::getTableLocator()->get('StoreGroupOrderUserItems');
        $item = $items->newEmptyEntity()->patch([
            'store_group_order_id' => self::ORDER, 'meet_swimmer_registration_id' => self::REGISTRATION,
            'store_product_variant_id' => self::ID, 'quantity' => 1, 'unit_price' => 20, 'is_paid' => true,
            'status' => 'active',
        ], ['guard' => false]);
        $items->saveOrFail($item);

        $this->post('/admin/meet/meets/cancel-group-item/' . self::ID . '/' . $item->get('id'));

        $refund = TableRegistry::getTableLocator()->get('Payments')->find()
            ->where(['direction' => 'outbound', 'user_id' => self::ADMIN])->firstOrFail();
        $this->assertSame(self::PAYMENT, $refund->refunded_payment_id);
    }

    /** BUG-18: the bank took it back, and the books did not know which payment it was. */
    #[WithoutErrorHandler]
    #[TestWith([self::INTENT, self::INTENT])]
    #[TestWith([self::INTENT, null])]
    #[TestWith([self::CHARGE, self::INTENT])]
    public function testAChargebackFindsThePayment(string $reference, ?string $intent): void
    {
        $this->payment($reference, $intent);
        $this->intentOf(self::INTENT, 2000, []);
        $this->processor->disputes = [[
            'id' => 'dp_either', 'object' => 'dispute', 'amount' => 2000, 'currency' => 'cad',
            'charge' => self::CHARGE, 'payment_intent' => self::INTENT, 'reason' => 'fraudulent',
            'status' => 'lost', 'created' => time(), 'balance_transactions' => [
                ['id' => 'txn_dp', 'object' => 'balance_transaction', 'amount' => -2000, 'fee' => 1500, 'net' => -3500],
            ],
        ]];

        $this->stripeSays('charge.dispute.created', $this->processor->disputes[0]);

        $this->assertResponseOk();
        $this->assertSame(1, TableRegistry::getTableLocator()->get('Payments')->find()
            ->where(['direction' => 'outbound', 'refunded_payment_id' => self::PAYMENT])->count());
    }

    /** SEC-48: a page nothing linked to, which told anybody with a reference what was paid. */
    #[WithoutErrorHandler]
    public function testNobodyIsShownAPaymentForItsReference(): void
    {
        $this->payment(self::INTENT, self::INTENT);
        $this->_session = [];

        // The page a visitor gets: the developer's prints the code of this test, figures included.
        Configure::write('debug', false);
        try {
            $this->get('/payments/return?payment_intent=' . self::INTENT);
        } finally {
            Configure::write('debug', true);
        }

        $this->assertResponseCode(404);
        $this->assertStringNotContainsString('20.00', (string)$this->_response->getBody());
    }

    private function payment(string $reference, ?string $intent): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('payments', [
            'id' => self::PAYMENT, 'payment_type_id' => self::ID, 'user_id' => self::ADMIN, 'direction' => 'inbound',
            'amount' => 20, 'fee' => 1, 'provider' => 'stripe', 'provider_transaction_id' => $reference,
            'provider_payment_intent_id' => $intent, 'status' => 'succeeded',
        ]);
        $c->insert('payment_items', [
            'payment_id' => self::PAYMENT, 'model' => 'StoreGroupOrders', 'foreign_key' => self::ORDER, 'amount' => 20,
        ]);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $payments = TableRegistry::getTableLocator()->get('Payments')->find()
            ->where(['OR' => ['user_id' => self::ADMIN, 'refunded_payment_id' => self::PAYMENT]])
            ->orderBy(['direction' => 'DESC'])->all()->extract('id')->toList();
        foreach ($payments as $id) {
            $c->delete('payment_items', ['payment_id' => $id]);
            $c->delete('payments', ['id' => $id]);
        }
        $c->delete('store_group_order_user_items', ['store_group_order_id' => self::ORDER]);
        $c->delete('store_group_orders', ['id' => self::ORDER]);
        $c->delete('store_product_variants', ['id' => self::ID]);
        $c->delete('store_products', ['id' => self::ID]);
        $c->delete('meet_swimmer_registrations', ['id' => self::REGISTRATION]);
        $c->delete('meet_swimmers', ['id' => self::SWIMMER]);
        $c->delete('meets', ['id' => self::ID]);
        $c->delete('payment_refund_reasons', ['id' => self::ID]);
        $c->delete('payment_types', ['id' => self::ID]);
        $c->delete('users', ['id' => self::ADMIN]);
        $c->delete('site_settings', ['setting_key' => 'locales']);
    }
}
