<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\MeetFinanceService;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\Entity;

/**
 * A meet's own books: what was entered against it, what the entries cost the club, and what the
 * entrants paid, net of refunds.
 */
class MeetFinanceServiceTest extends AppTestCase
{
    use FinanceFixtureTrait;

    private const MEET = 98781;
    private const OTHER_MEET = 98782;
    private const R1 = 'f9878300-0000-4000-8000-000000000001';
    private const R2 = 'f9878300-0000-4000-8000-000000000002';
    private const R3 = 'f9878300-0000-4000-8000-000000000003';
    private const R4 = 'f9878300-0000-4000-8000-000000000004';
    private const Q = 'f9878400-0000-4000-8000-00000000000';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        $conn->insert('meets', ['id' => self::MEET, 'start_datetime' => '2026-03-10 09:00:00']);
        $conn->insert('meets', ['id' => self::OTHER_MEET, 'start_datetime' => '2026-04-10 09:00:00']);
        foreach (['1' => self::MEET, '2' => self::MEET, '3' => self::OTHER_MEET] as $n => $meet) {
            $conn->insert('meet_swimmers', [
                'id' => 'f9878500-0000-4000-8000-00000000000' . $n, 'meet_id' => $meet,
                'first_name' => 'Swimmer', 'last_name' => $n,
            ]);
        }
        foreach ([[self::R1, '1', 'registered'], [self::R2, '2', ''], [self::R3, '2', 'cancelled'], [self::R4, '3', 'registered']] as [$id, $swimmer, $status]) {
            $conn->insert('meet_swimmer_registrations', [
                'id' => $id, 'meet_swimmer_id' => 'f9878500-0000-4000-8000-00000000000' . $swimmer,
                'registration_status' => $status,
            ]);
        }

        // The sanction fee is a real expense row, written by syncSanctionFeeExpense().
        foreach ([[self::MEET, 120.00], [self::MEET, 50.00], [self::OTHER_MEET, 999.00]] as $i => [$meet, $amount]) {
            $conn->insert('club_expenses', [
                'id' => 98781 + $i, 'model' => 'Meets', 'foreign_key' => (string)$meet,
                'club_expense_type_id' => 1, 'amount' => $amount, 'date' => '2026-03-10',
            ]);
        }
        $conn->insert('club_revenues', [
            'id' => 98781, 'model' => 'Meets', 'foreign_key' => (string)self::MEET,
            'club_revenue_type_id' => 1, 'amount' => 40.00, 'date' => '2026-03-10',
        ]);

        $this->payment(self::Q . '1', 'inbound', 40.00, 1.46, '2026-03-01 15:00:00');
        $this->item(self::Q . '1', 'MeetSwimmerRegistrations', self::R1, 40.00);
        $this->payment(self::Q . '2', 'inbound', 30.00, null, '2026-03-01 15:00:00', ['status' => 'failed']);
        $this->item(self::Q . '2', 'MeetSwimmerRegistrations', self::R2, 30.00);
        $this->payment(self::Q . '3', 'outbound', 10.00, null, '2026-03-05 15:00:00');
        $this->item(self::Q . '3', 'MeetSwimmerRegistrations', self::R1, 10.00);
        $this->payment(self::Q . '4', 'inbound', 25.00, null, '2026-03-01 15:00:00');
        $this->item(self::Q . '4', 'MeetSwimmerRegistrations', self::R4, 25.00);
        $this->payment(self::Q . '5', 'inbound', 15.00, null, '2026-03-02 15:00:00');
        $this->item(self::Q . '5', 'MeetSwimmerRegistrations', self::R2, 15.00);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testSummary(): void
    {
        $meet = new Entity(['id' => self::MEET, 'per_swimmer_fee' => '5.00', 'per_meet_sanction_fee' => '50.00']);

        $this->assertSame([
            'expenses' => 180.0,
            'revenues' => 85.0,
            'registrations' => 45.0,
            'manual_revenue' => 40.0,
            'entered' => 170.0,
            'per_swimmer' => 10.0,
            'swimmers' => 2,
            'sanction' => 50.0,
            'net' => -95.0,
        ], (new MeetFinanceService())->summary($meet));
    }

    public function testAMeetWithNothingAgainstItIsAllZeroes(): void
    {
        $meet = new Entity(['id' => 98789]);

        $this->assertSame([
            'expenses' => 0.0,
            'revenues' => 0.0,
            'registrations' => 0.0,
            'manual_revenue' => 0.0,
            'entered' => 0.0,
            'per_swimmer' => 0.0,
            'swimmers' => 0,
            'sanction' => 0.0,
            'net' => 0.0,
        ], (new MeetFinanceService())->summary($meet));
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $this->wipePayments('f9878400-');
        $conn->execute('DELETE FROM club_expenses WHERE id BETWEEN 98781 AND 98789');
        $conn->execute('DELETE FROM club_revenues WHERE id BETWEEN 98781 AND 98789');
        $conn->execute("DELETE FROM meet_swimmer_registrations WHERE id LIKE 'f9878300-%'");
        $conn->execute("DELETE FROM meet_swimmers WHERE id LIKE 'f9878500-%'");
        $conn->execute('DELETE FROM meets WHERE id BETWEEN 98781 AND 98789');
    }
}
