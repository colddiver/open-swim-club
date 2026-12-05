<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Model\Entity\SeasonMembership;
use App\Model\Table\SeasonMembershipsTable;
use App\Service\StoreStockService;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Service\FinanceFixtureTrait;
use Cake\ORM\TableRegistry;
use ReflectionMethod;

/**
 * What a record has been paid, net of refunds: money in that went through, less money handed back.
 *
 * The same arithmetic answers "what has this membership paid" on the membership screens, for a
 * season's list in one query, and for store orders on the stock screen.
 */
class NetPaidTest extends AppTestCase
{
    use FinanceFixtureTrait;

    private const M1 = 'f9881100-0000-4000-8000-000000000001';
    private const M2 = 'f9881100-0000-4000-8000-000000000002';
    private const M3 = 'f9881100-0000-4000-8000-000000000003';
    private const ORDER = 'f9881200-0000-4000-8000-000000000001';
    private const P = 'f9881400-0000-4000-8000-00000000000';

    private SeasonMembershipsTable $memberships;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipePayments('f9881400-');
        /** @var \App\Model\Table\SeasonMembershipsTable $memberships */
        $memberships = TableRegistry::getTableLocator()->get('SeasonMemberships');
        $this->memberships = $memberships;

        $this->payment(self::P . '1', 'inbound', 120.00, null, '2026-02-01 15:00:00');
        $this->item(self::P . '1', 'SeasonMemberships', self::M1, 100.00);
        $this->item(self::P . '1', 'StoreOrders', self::ORDER, 20.00);
        $this->payment(self::P . '2', 'outbound', 30.00, null, '2026-02-02 15:00:00');
        $this->item(self::P . '2', 'SeasonMemberships', self::M1, 30.00);
        $this->payment(self::P . '3', 'inbound', 50.00, null, '2026-02-03 15:00:00', ['status' => 'failed']);
        $this->item(self::P . '3', 'SeasonMemberships', self::M1, 50.00);
        $this->payment(self::P . '4', 'inbound', 45.50, null, '2026-02-04 15:00:00', ['status' => 'pending']);
        $this->item(self::P . '4', 'SeasonMemberships', self::M2, 45.50);
        $this->payment(self::P . '5', 'inbound', 20.25, null, '2026-02-05 15:00:00');
        $this->item(self::P . '5', 'SeasonMemberships', self::M2, 20.25);
        $this->payment(self::P . '6', 'outbound', 5.00, null, '2026-02-06 15:00:00');
        $this->item(self::P . '6', 'StoreOrders', self::ORDER, 5.00);
    }

    protected function tearDown(): void
    {
        $this->wipePayments('f9881400-');
        parent::tearDown();
    }

    public function testAmountPaid(): void
    {
        $this->assertSame(70.0, $this->memberships->amountPaid(self::M1));
        $this->assertSame(20.25, $this->memberships->amountPaid(self::M2));
        $this->assertSame(0.0, $this->memberships->amountPaid(self::M3));
    }

    public function testAmountDue(): void
    {
        $membership = new SeasonMembership(['id' => self::M1, 'total_cost' => '100.00']);
        $this->assertSame(30.0, $this->memberships->amountDue($membership));

        $overpaid = new SeasonMembership(['id' => self::M2, 'total_cost' => '10.00']);
        $this->assertSame(0.0, $this->memberships->amountDue($overpaid));
    }

    public function testAmountPaidForMany(): void
    {
        $paid = $this->memberships->amountPaidForMany([self::M1, self::M2, self::M3]);
        ksort($paid);

        $this->assertSame([self::M1 => 70.0, self::M2 => 20.25], $paid);
        $this->assertSame([], $this->memberships->amountPaidForMany([]));
    }

    public function testStoreOrdersNetPaid(): void
    {
        $method = new ReflectionMethod(StoreStockService::class, 'netPaidByOrder');

        $this->assertSame([self::ORDER => 15.0], $method->invoke(new StoreStockService(), [self::ORDER]));
        $this->assertSame([], $method->invoke(new StoreStockService(), []));
    }
}
