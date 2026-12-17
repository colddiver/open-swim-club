<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Model\Table\PaymentRefundReasonsTable;
use App\Service\RefundAuditService;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\FakeStripeTrait;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;

/**
 * What the refund audit reports: money the provider sent back and the books do not know of, or the
 * other way round. A list that is never empty is one nobody reads.
 */
class RefundAuditTest extends AppTestCase
{
    use FakeStripeTrait;
    use FinanceFixtureTrait;

    private const P = '9cb97010-0000-4000-8000-00000000000';
    private const CHARGED_BACK = 99701;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $this->startFakeStripe();
        ConnectionManager::get('test')->insert('payment_refund_reasons', [
            'id' => self::CHARGED_BACK, 'code' => 'charged_back',
        ]);
        // The real one remembers each code's id for the life of the process.
        TableRegistry::getTableLocator()->set('PaymentRefundReasons', new class ([
            'alias' => 'PaymentRefundReasons', 'table' => 'payment_refund_reasons',
            'connection' => ConnectionManager::get('test'),
        ]) extends PaymentRefundReasonsTable {
            public function idForCode(string $code): ?int
            {
                return $this->find()->where(['PaymentRefundReasons.code' => $code])->first()?->get('id');
            }
        });
        $this->payment(self::P . '1', 'inbound', 100.00, 3.20, gmdate('Y-m-d H:i:s'), [
            'provider' => 'stripe', 'provider_transaction_id' => 'ch_audit',
        ]);
    }

    protected function tearDown(): void
    {
        $this->stopFakeStripe();
        $this->wipe();
        TableRegistry::getTableLocator()->remove('PaymentRefundReasons');
        parent::tearDown();
    }

    public function testARefundTheBooksDoNotKnowOfIsReported(): void
    {
        $this->atStripe(40_00, 'succeeded');

        $finding = $this->findings()[0];
        $this->assertSame(40.0, $finding['difference']);
        $this->assertSame('missing_here', $finding['kind']);
    }

    /** Bug: a refund the bank turned down sent nothing back, and was reported for ever. */
    public function testARefundThatFailedIsNoDiscrepancy(): void
    {
        $this->atStripe(40_00, 'failed');

        $this->assertSame([], $this->findings());
    }

    /** Bug: Stripe does not list a chargeback among the refunds, so each one was reported for ever. */
    public function testAChargebackIsNoDiscrepancy(): void
    {
        $this->payment(self::P . '2', 'outbound', 115.00, null, gmdate('Y-m-d H:i:s'), [
            'refunded_payment_id' => self::P . '1', 'payment_refund_reason_id' => self::CHARGED_BACK,
        ]);

        $this->assertSame([], $this->findings());
    }

    private function atStripe(int $cents, string $status): void
    {
        $this->processor->refunds['audit'] = [
            'id' => 're_audit', 'object' => 'refund', 'created' => time(), 'amount' => $cents,
            'status' => $status, 'charge' => 'ch_audit', 'balance_transaction' => null,
        ];
    }

    /**
     * @return list<array<string, mixed>> About this class's payment.
     */
    private function findings(): array
    {
        return array_values(array_filter(
            (new RefundAuditService())->run()['findings'],
            fn(array $finding): bool => $finding['payment'] === self::P . '1',
        ));
    }

    private function wipe(): void
    {
        $this->wipePayments('9cb97010-');
        ConnectionManager::get('test')->delete('payment_refund_reasons', ['id' => self::CHARGED_BACK]);
    }
}
