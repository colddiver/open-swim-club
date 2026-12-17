<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\StoreCostingService;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;

/**
 * What the store sold, what the processor kept and what restocking cost, since it opened. For one season
 * the figures are the season's own: SeasonFinanceFiguresTest.
 */
class StoreCostingTotalsTest extends AppTestCase
{
    use FinanceFixtureTrait;

    private const S = 'f9879400-0000-4000-8000-00000000000';

    private StoreCostingService $costing;

    /**
     * The whole ledger before this class adds to it.
     *
     * @var array<string, float>
     */
    private array $before;

    protected function setUp(): void
    {
        parent::setUp();
        $this->costing = new StoreCostingService();
        $this->wipe();
        $this->useClubTimezone();
        $this->before = $this->costing->totals();

        // $100 by card, fee $3.20: $60 of it a store order, $40 a membership.
        $this->payment(self::S . '1', 'inbound', 100.00, 3.20, '2026-03-01 15:00:00');
        $this->item(self::S . '1', 'StoreOrders', 'so-1', 60.00);
        $this->item(self::S . '1', 'SeasonMemberships', 'sm-1', 40.00);
        // 23:30 on 31 March in Halifax (UTC-3 once DST starts on the 8th).
        $this->payment(self::S . '2', 'inbound', 20.00, 0.88, '2026-04-01 02:30:00');
        $this->item(self::S . '2', 'StoreProductVariants', '501', 20.00);
        $this->payment(self::S . '3', 'outbound', 10.00, null, '2026-03-15 15:00:00');
        $this->item(self::S . '3', 'StoreProductVariants', '501', 10.00);
        $this->payment(self::S . '4', 'inbound', 50.00, 1.75, '2026-03-15 15:00:00', ['status' => 'failed']);
        $this->item(self::S . '4', 'StoreGroupOrders', 'sgo-1', 50.00);
        // 23:30 on 28 February in Halifax (UTC-4 before DST).
        $this->payment(self::S . '5', 'inbound', 30.00, 1.00, '2026-03-01 03:30:00');
        $this->item(self::S . '5', 'StoreProductVariants', '502', 30.00);
        $this->payment(self::S . '6', 'inbound', 12.00, 0.50, '2026-03-12 15:00:00');
        $this->item(self::S . '6', 'StoreGroupOrders', 'sgo-2', 12.00);

        $conn = ConnectionManager::get('test');
        foreach ([['2026-03-10', 40.00], ['2026-04-02', 99.00]] as $i => [$date, $amount]) {
            $conn->insert('club_expenses', [
                'id' => 98791 + $i, 'model' => 'Store', 'foreign_key' => 'po-' . $i,
                'club_expense_type_id' => 1, 'amount' => $amount, 'date' => $date,
            ]);
        }
        $conn->insert('club_expenses', [
            'id' => 98793, 'model' => 'Meets', 'foreign_key' => '1',
            'club_expense_type_id' => 1, 'amount' => 500.00, 'date' => '2026-03-10',
        ]);
        $conn->insert('club_revenues', [
            'id' => 98791, 'model' => 'Store', 'foreign_key' => null,
            'club_revenue_type_id' => 1, 'amount' => 15.00, 'date' => '2026-03-20',
        ]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        $this->forgetClubTimezone();
        parent::tearDown();
    }

    public function testAllTime(): void
    {
        $after = $this->costing->totals();
        $added = array_map(fn($k) => round($after[$k] - $this->before[$k], 2), array_combine(array_keys($after), array_keys($after)));

        $this->assertSame([
            'sales' => 112.0,
            'fees' => 4.3,
            'expenses' => 139.0,
            'manual_revenue' => 15.0,
            'net' => -16.3,
        ], $added);
    }

    /** Bug: merchandise bought at a test meet, with the sandbox's money, was among the store's sales. */
    public function testATestMeetsMoneyIsNotTheStores(): void
    {
        $before = $this->costing->totals();
        $this->payment(self::S . '7', 'inbound', 70.00, 2.00, '2026-03-12 15:00:00', ['is_test' => true]);
        $this->item(self::S . '7', 'StoreProductVariants', '501', 70.00);

        $this->assertSame($before, $this->costing->totals());
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $this->wipePayments('f9879400-');
        $conn->execute('DELETE FROM club_expenses WHERE id BETWEEN 98791 AND 98799');
        $conn->execute('DELETE FROM club_revenues WHERE id BETWEEN 98791 AND 98799');
    }
}
