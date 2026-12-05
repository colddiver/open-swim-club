<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\MembershipMarginService;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;

/**
 * What one registration left the club with, once the processor and the governing body are paid.
 */
class MembershipMarginServiceTest extends AppTestCase
{
    use FinanceFixtureTrait;

    private const MEMBERSHIP = 'f9880100-0000-4000-8000-000000000001';
    private const UNTOUCHED = 'f9880100-0000-4000-8000-000000000002';
    private const T = 'f9880400-0000-4000-8000-00000000000';

    private MembershipMarginService $margin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->margin = new MembershipMarginService();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        // The package carries a governing-body fee of $31 and a club fee that is not one.
        $conn->insert('club_fee_types', ['id' => 98801, 'code' => 'fin_m_gb', 'is_governing_body_fee' => 1]);
        $conn->insert('club_fee_types', ['id' => 98802, 'code' => 'fin_m_club', 'is_governing_body_fee' => 0]);
        $conn->insert('club_fee_schedules', ['id' => 98801, 'club_fee_type_id' => 98801, 'amount' => 31.00]);
        $conn->insert('club_fee_schedules', ['id' => 98802, 'club_fee_type_id' => 98802, 'amount' => 100.00]);
        $conn->insert('season_membership_packages', [
            'id' => 98801, 'season_id' => 98801,
            'available_start_date' => '2026-01-01', 'available_end_date' => '2026-12-31',
        ]);
        foreach ([98801, 98802] as $schedule) {
            $conn->insert('season_membership_package_fees', [
                'season_membership_package_id' => 98801, 'club_fee_schedule_id' => $schedule,
            ]);
        }
        foreach ([self::MEMBERSHIP, self::UNTOUCHED] as $id) {
            $conn->insert('season_memberships', [
                'id' => $id, 'user_id' => 'f9880000-0000-4000-8000-000000000001', 'season_id' => 98801,
                'season_membership_package_id' => 98801, 'total_cost' => 250.00,
            ]);
        }

        // $300 by card, fee $9, two thirds of it this membership.
        $this->payment(self::T . '1', 'inbound', 300.00, 9.00, '2026-02-01 15:00:00');
        $this->item(self::T . '1', 'SeasonMemberships', self::MEMBERSHIP, 200.00);
        $this->item(self::T . '1', 'StoreOrders', 'so-1', 100.00);
        // $50 more, in one payment whose fee was never fetched, split over two lines.
        $this->payment(self::T . '2', 'inbound', 50.00, null, '2026-02-02 15:00:00');
        $this->item(self::T . '2', 'SeasonMemberships', self::MEMBERSHIP, 30.00);
        $this->item(self::T . '2', 'SeasonMemberships', self::MEMBERSHIP, 20.00);
        $this->payment(self::T . '3', 'outbound', 25.00, null, '2026-02-03 15:00:00');
        $this->item(self::T . '3', 'SeasonMemberships', self::MEMBERSHIP, 25.00);
        $this->payment(self::T . '4', 'inbound', 100.00, 3.20, '2026-02-04 15:00:00', ['status' => 'failed']);
        $this->item(self::T . '4', 'SeasonMemberships', self::MEMBERSHIP, 100.00);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testMarginOfAFiledMembership(): void
    {
        $margin = $this->margin->for(self::MEMBERSHIP, 250.00, true);
        unset($margin['uncostedPayments']);

        $this->assertSame([
            'charged' => 250.0,
            'received' => 250.0,
            'refunded' => 25.0,
            'netReceived' => 225.0,
            'processorFees' => 6.0,
            'governingBody' => 31.0,
            'net' => 188.0,
            'hasActivity' => true,
        ], $margin);
    }

    public function testAnUnfiledSwimmerOwesTheGoverningBodyNothingYet(): void
    {
        $margin = $this->margin->for(self::MEMBERSHIP, 250.00, false);

        $this->assertSame(0.0, $margin['governingBody']);
        $this->assertSame(219.0, $margin['net']);
    }

    public function testNoActivity(): void
    {
        $this->assertSame([
            'charged' => 250.0,
            'received' => 0.0,
            'refunded' => 0.0,
            'netReceived' => 0.0,
            'processorFees' => 0.0,
            'governingBody' => 31.0,
            'net' => -31.0,
            'hasActivity' => false,
            'uncostedPayments' => 0,
        ], $this->margin->for(self::UNTOUCHED, 250.00, true));
    }

    /**
     * Bug: `uncostedPayments` counted payment *items*, so one uncosted payment split over two lines
     * for the same membership read as two.
     */
    public function testUncostedPaymentsCountsPaymentsNotTheirLines(): void
    {
        $this->assertSame(1, $this->margin->for(self::MEMBERSHIP, 250.00, true)['uncostedPayments']);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $this->wipePayments('f9880400-');
        $conn->execute("DELETE FROM season_memberships WHERE id LIKE 'f9880100-%'");
        $conn->execute('DELETE FROM season_membership_package_fees WHERE season_membership_package_id = 98801');
        $conn->execute('DELETE FROM season_membership_packages WHERE id = 98801');
        $conn->execute('DELETE FROM club_fee_schedules WHERE id BETWEEN 98801 AND 98809');
        $conn->execute('DELETE FROM club_fee_types WHERE id BETWEEN 98801 AND 98809');
    }
}
