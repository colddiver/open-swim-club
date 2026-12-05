<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Model\Entity\Season;
use App\Model\Entity\SeasonMembership;
use App\Service\MembershipPaymentService;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;

/**
 * One charge in the registration wizard is one payment, with a line for everything it paid for.
 *
 * The wizard charges the membership and the store items picked with it together, and only the
 * membership's share reached the ledger: in the sandbox test, 295.00 of a 485.50 charge, with the
 * whole charge's fee on the membership. The store sales were missing from the books, the store's
 * costs were understated and the membership's overstated.
 */
class MembershipPaymentExtraItemsTest extends AppTestCase
{
    // A payment type of the test's own: PaymentTypesTable::idForCode() caches per process.
    private const METHOD = 'test-8463';
    private const MEMBER = '8b463000-0000-4000-8000-000000000001';
    private const MEMBERSHIP = '8b463000-0000-4000-8000-0000000000a1';
    private const STORE_ORDER = '8b463000-0000-4000-8000-0000000000b1';
    private const GROUP_ORDER = '8b463000-0000-4000-8000-0000000000c1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        ConnectionManager::get('test')->insert('payment_types', ['id' => 8463, 'code' => self::METHOD, 'is_system_type' => 1]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testTheChargeIsOnePaymentForEverythingItBought(): void
    {
        $payment = (new MembershipPaymentService())->record($this->membership(), [
            'amount' => 295.00,
            'method' => self::METHOD,
            'providerTransactionId' => 'ch_test8463',
            'fee' => 18.26,
            'extraItems' => [
                ['model' => 'StoreOrders', 'foreign_key' => self::STORE_ORDER, 'amount' => 150.00],
                ['model' => 'StoreGroupOrders', 'foreign_key' => self::GROUP_ORDER, 'amount' => 40.50],
            ],
        ]);

        $this->assertEqualsWithDelta(485.50, $payment->amount, 0.001, 'the whole charge');
        $this->assertEqualsWithDelta(18.26, $payment->fee, 0.001, "the charge's fee, once");
        $this->assertSame(
            [
                ['SeasonMemberships', self::MEMBERSHIP, 295.0],
                ['StoreOrders', self::STORE_ORDER, 150.0],
                ['StoreGroupOrders', self::GROUP_ORDER, 40.5],
            ],
            $this->lines($payment->id),
        );
    }

    public function testAChargeForStoreItemsAloneHasNoMembershipLine(): void
    {
        $payment = (new MembershipPaymentService())->record($this->membership(), [
            'amount' => 0.0,
            'method' => self::METHOD,
            'extraItems' => [['model' => 'StoreOrders', 'foreign_key' => self::STORE_ORDER, 'amount' => 26.50]],
        ]);

        $this->assertEqualsWithDelta(26.50, $payment->amount, 0.001);
        $this->assertSame([['StoreOrders', self::STORE_ORDER, 26.5]], $this->lines($payment->id));
    }

    public function testWithoutExtraItemsTheMembershipIsAllThereIs(): void
    {
        $payment = (new MembershipPaymentService())->record($this->membership(), [
            'amount' => 295.00,
            'method' => self::METHOD,
        ]);

        $this->assertEqualsWithDelta(295.00, $payment->amount, 0.001);
        $this->assertSame([['SeasonMemberships', self::MEMBERSHIP, 295.0]], $this->lines($payment->id));
    }

    private function membership(): SeasonMembership
    {
        return new SeasonMembership([
            'id' => self::MEMBERSHIP,
            'user_id' => self::MEMBER,
            'season' => new Season(['name' => '2026–2027']),
        ]);
    }

    /**
     * @return list<array{0: string, 1: string, 2: float}>
     */
    private function lines(string $paymentId): array
    {
        $lines = [];
        $items = TableRegistry::getTableLocator()->get('PaymentItems')->find()
            ->where(['payment_id' => $paymentId])->orderByAsc('id')->all();
        foreach ($items as $item) {
            $lines[] = [$item->model, $item->foreign_key, (float)$item->amount];
        }

        return $lines;
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute(
            'DELETE FROM payment_items WHERE payment_id IN (SELECT id FROM payments WHERE user_id = ?)',
            [self::MEMBER],
        );
        $conn->delete('payments', ['user_id' => self::MEMBER]);
        $conn->delete('payment_types', ['id' => 8463]);
    }
}
