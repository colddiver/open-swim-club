<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Lib\EncryptedSetting;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\QueryLogTrait;
use App\Test\TestCase\UncachedOrderStatuses;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\Util\CaseInsensitiveArray;

/**
 * Coming back from paying in the store books the money and shows the order.
 *
 * Neither happened. The order was marked paid and no payment was written, so store sales were
 * missing from every report and the admin's refund found "nothing left to refund"; and the return
 * then tried to render a template that does not exist, so the member who had just paid saw an
 * error page. Found in the stripe-php 22 sandbox test; the store had not yet taken a payment.
 */
class StoreCheckoutPaymentTest extends AppTestCase
{
    use EmailTrait;
    use IntegrationTestTrait;
    use QueryLogTrait;

    private const BLOCK = 8462;
    private const MEMBER = '8b462000-0000-4000-8000-000000000001';
    private const INTENT = 'pi_test8462';
    private const CHARGE = 'ch_test8462';

    /**
     * @var array<string, mixed>|null
     */
    private ?array $stripeConfigBefore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stripeConfigBefore = Configure::read('Stripe');
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('site_settings', [
            'setting_key' => 'stripe_secret_key',
            'setting_value' => EncryptedSetting::encrypt('sk_test_not_a_real_key'),
        ]);
        $conn->insert('payment_types', ['id' => self::BLOCK, 'code' => 'stripe', 'is_system_type' => 1]);
        $conn->insert('store_order_statuses', ['id' => self::BLOCK, 'code' => 'paid']);
        UncachedOrderStatuses::install();
        $conn->insert('seasons', [
            'id' => self::BLOCK,
            'start_date' => date('Y-m-d', strtotime('-1 month')),
            'end_date' => date('Y-m-d', strtotime('+6 months')),
        ]);
        $conn->insert('store_products', ['id' => self::BLOCK, 'base_price' => 26.50]);
        $conn->insert('store_product_variants', ['id' => self::BLOCK, 'store_product_id' => self::BLOCK]);
        $conn->insert('users', [
            'id' => self::MEMBER, 'username' => 'store-pay', 'email' => 'store-pay@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Sam', 'last_name' => 'Shopper',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);

        // The two things the return asks Stripe: the intent, and the fee on its charge.
        ApiRequestor::setHttpClient(new class implements ClientInterface {
            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $body = str_contains($absUrl, '/v1/charges/')
                    ? ['id' => 'ch_test8462', 'object' => 'charge', 'balance_transaction' => [
                        'id' => 'txn_test8462', 'object' => 'balance_transaction',
                        'amount' => 5300, 'fee' => 184, 'net' => 5116, 'currency' => 'cad',
                    ]]
                    : ['id' => 'pi_test8462', 'object' => 'payment_intent', 'status' => 'succeeded',
                        'amount' => 5300, 'amount_received' => 5300,
                        'metadata' => ['kind' => 'store_order', 'user_id' => '8b462000-0000-4000-8000-000000000001'],
                        'latest_charge' => ['id' => 'ch_test8462', 'object' => 'charge']];

                return [json_encode($body), 200, new CaseInsensitiveArray([])];
            }
        });
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        $this->wipe();
        if ($this->stripeConfigBefore === null) {
            Configure::delete('Stripe');
        } else {
            Configure::write('Stripe', $this->stripeConfigBefore);
        }
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testThePaymentIsBookedAgainstTheOrderAndTheOrderIsShown(): void
    {
        $this->session([
            'Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER),
        ]);
        ConnectionManager::get('test')->insert('card_checkouts', [
            'payment_intent_id' => self::INTENT, 'kind' => 'store', 'user_id' => self::MEMBER,
            'payload' => json_encode([
                'season_id' => self::BLOCK,
                'regular' => [['variant_id' => self::BLOCK, 'qty' => 2, 'unit_price' => 26.50]],
            ]),
            'created' => gmdate('Y-m-d H:i:s'),
        ]);

        $this->get('/store/payment-return?payment_intent=' . self::INTENT . '&redirect_status=succeeded');

        $order = TableRegistry::getTableLocator()->get('StoreOrders')->find()
            ->where(['user_id' => self::MEMBER])->firstOrFail();
        $this->assertRedirect('/store/confirmation/' . $order->id);
        $this->assertEqualsWithDelta(53.0, (float)$order->total, 0.001);

        $payments = TableRegistry::getTableLocator()->get('Payments');
        $payment = $payments->find()->where(['user_id' => self::MEMBER])->contain(['PaymentItems'])->firstOrFail();
        $this->assertSame('inbound', $payment->direction);
        $this->assertEqualsWithDelta(53.0, (float)$payment->amount, 0.001);
        $this->assertEqualsWithDelta(1.84, (float)$payment->fee, 0.001, "Stripe's fee, from the balance transaction");
        $this->assertSame(self::CHARGE, $payment->provider_transaction_id, 'the charge, which refunds and the webhook look up');
        $this->assertSame(self::INTENT, $payment->provider_payment_intent_id, 'the card payment, which is booked once');
        $this->assertCount(1, $payment->payment_items);
        $this->assertSame('StoreOrders', $payment->payment_items[0]->model);
        $this->assertSame($order->id, $payment->payment_items[0]->foreign_key);

        $this->get('/store/confirmation/' . $order->id);
        $this->assertResponseOk();
        $this->assertResponseContains('Thank you for your order!');
    }

    #[WithoutErrorHandler]
    public function testSomebodyElsesOrderIsNotShown(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER)]);

        $this->get('/store/confirmation/8b462000-0000-4000-8000-0000000000ff');

        $this->assertResponseCode(404);
    }

    /** What is on the shelf was worked out twice for every line of the cart. */
    #[WithoutErrorHandler]
    public function testTheCartReadsTheShelfOnce(): void
    {
        $c = ConnectionManager::get('test');
        $c->update('store_products', ['is_active' => 1], ['id' => self::BLOCK]);
        $c->update('store_product_variants', ['quantity' => 5], ['id' => self::BLOCK]);
        $c->insert('store_product_variants', ['id' => self::BLOCK + 1, 'store_product_id' => self::BLOCK, 'quantity' => 1]);
        $this->session([
            'Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER),
            'Store' => ['cart' => [self::BLOCK => 2, self::BLOCK + 1 => 3]],
        ]);

        $queries = $this->queriesDuring(fn() => $this->get('/store/cart'));

        $this->assertResponseOk();
        $this->assertSame([2, 1], array_column((array)$this->viewVariable('lines'), 'qty'), 'no more than there are');
        $this->assertCount(1, $this->readsOf('store_order_items', $queries));
        $this->assertCount(1, $this->readsOf('card_checkouts', $queries));
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute(
            'DELETE FROM payment_items WHERE payment_id IN (SELECT id FROM payments WHERE user_id = ?)',
            [self::MEMBER],
        );
        $conn->delete('payments', ['user_id' => self::MEMBER]);
        $conn->delete('card_checkouts', ['user_id' => self::MEMBER]);
        $conn->execute(
            'DELETE FROM store_order_items WHERE store_order_id IN (SELECT id FROM store_orders WHERE user_id = ?)',
            [self::MEMBER],
        );
        $conn->delete('store_orders', ['user_id' => self::MEMBER]);
        $conn->delete('store_product_variants', ['id' => self::BLOCK]);
        $conn->delete('store_products', ['id' => self::BLOCK]);
        $conn->delete('seasons', ['id' => self::BLOCK]);
        $conn->delete('store_order_statuses', ['id' => self::BLOCK]);
        $conn->delete('payment_types', ['id' => self::BLOCK]);
        $conn->delete('users', ['id' => self::MEMBER]);
        $conn->delete('site_settings', ['setting_key IN' => ['locales', 'stripe_secret_key']]);
    }
}
