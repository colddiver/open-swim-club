<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\SeasonFinanceService;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;

/**
 * What a season collected, and what it handed back.
 *
 * Revenue is read from the payment ledger rather than from the paid flag on a membership, so the
 * arithmetic here decides what every finance screen shows. It is raw SQL against MariaDB -- hence
 * a MariaDB test database, not SQLite.
 *
 * The case worth protecting: paying a coach is an *outbound* payment, and its items are the
 * practices it paid for. netReceived() used to count every outbound item that was not a meet
 * entry as money handed back, so coaching came off revenue *and* was counted again as the expense
 * the payout writes. A season that paid its coaches $5,500 came out $5,500 worse than it was, in
 * both directions at once, and nothing showed it because no season in the database had ever
 * recorded a payout until three of them were imported from the club's budget workbooks.
 */
class SeasonFinanceServiceTest extends AppTestCase
{
    private const SEASON_ID = 9001;
    private const MEMBERSHIP = 'aaaaaaaa-0000-4000-8000-000000000001';
    private const USER = 'bbbbbbbb-0000-4000-8000-000000000001';

    private SeasonFinanceService $finance;

    protected function setUp(): void
    {
        parent::setUp();
        $this->finance = new SeasonFinanceService();
        $this->wipe();

        $conn = ConnectionManager::get('test');
        $conn->insert('payment_types', ['id' => 4, 'code' => 'etransfer', 'is_system_type' => 1]);
        $conn->insert('seasons', [
            'id' => self::SEASON_ID,
            'start_date' => '2026-01-01',
            'end_date' => '2026-06-30',
        ]);
        $conn->insert('season_memberships', [
            'id' => self::MEMBERSHIP,
            'user_id' => self::USER,
            'season_id' => self::SEASON_ID,
            'total_cost' => 300.00,
            'is_paid' => 1,
        ]);

        // $300 in from a member.
        $this->payment('p0000001-0000-4000-8000-000000000001', 'inbound', 300.00, '2026-02-01');
        $this->item('p0000001-0000-4000-8000-000000000001', 'SeasonMemberships', self::MEMBERSHIP, 300.00);

        // $50 of it handed back.
        $this->payment('p0000002-0000-4000-8000-000000000002', 'outbound', 50.00, '2026-03-01');
        $this->item('p0000002-0000-4000-8000-000000000002', 'SeasonMemberships', self::MEMBERSHIP, 50.00);

        // $240 paid to a coach. Outbound, like a refund, and nothing like one.
        $this->payment('p0000003-0000-4000-8000-000000000003', 'outbound', 240.00, '2026-04-01');
        $this->item(
            'p0000003-0000-4000-8000-000000000003',
            'ClubCoachesSeasonPractices',
            'cccccccc-0000-4000-8000-000000000001',
            240.00,
        );
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testAStaffPayoutIsNotMoneyHandedBackToAMember(): void
    {
        $ledger = $this->finance->netReceived(self::SEASON_ID);

        $this->assertSame(50.0, $ledger['refunded'], 'Only the $50 returned to the member is a '
            . 'refund. Counting the $240 coach payout here takes it off revenue as well as '
            . 'booking it as an expense, so the season loses it twice.');
        $this->assertSame(300.0, $ledger['received']);
        $this->assertSame(250.0, $ledger['memberships']);
    }

    public function testRefundsCountsOnlyMoneyReturnedToMembers(): void
    {
        $this->assertSame(50.0, $this->finance->refunds(self::SEASON_ID));
    }

    public function testStoreAndMeetBucketsAreEmptyWhenNothingWasSold(): void
    {
        $ledger = $this->finance->netReceived(self::SEASON_ID);
        $this->assertSame(0.0, $ledger['store']);
        $this->assertSame(0.0, $ledger['meets']);
    }

    // ── fixture helpers ───────────────────────────────────────────────────────

    private function payment(string $id, string $direction, float $amount, string $date): void
    {
        ConnectionManager::get('test')->insert('payments', [
            'id' => $id,
            'payment_type_id' => 4,
            'user_id' => self::USER,
            'direction' => $direction,
            'amount' => $amount,
            'fee' => 0,
            'provider' => 'etransfer',
            'provider_transaction_id' => 'test',
            'status' => 'succeeded',
            'created' => $date . ' 12:00:00',
        ]);
    }

    private function item(string $paymentId, string $model, string $foreignKey, float $amount): void
    {
        ConnectionManager::get('test')->insert('payment_items', [
            'payment_id' => $paymentId,
            'model' => $model,
            'foreign_key' => $foreignKey,
            'amount' => $amount,
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM payment_items');
        $conn->execute('DELETE FROM payments');
        $conn->execute('DELETE FROM season_memberships WHERE season_id = ' . self::SEASON_ID);
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON_ID);
        $conn->execute('DELETE FROM payment_types WHERE id = 4');
    }
}
