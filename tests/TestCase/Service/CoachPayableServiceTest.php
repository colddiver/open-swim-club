<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\CoachPayableService;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use DateTimeImmutable;
use DateTimeZone;

/**
 * What a coach can be paid for, and when they last were.
 */
class CoachPayableServiceTest extends AppTestCase
{
    use FinanceFixtureTrait;

    private const COACH = '98821';
    private const P = 'f9882400-0000-4000-8000-00000000000';

    private ?string $timezoneBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        foreach (
            [
                // practice, date, cancelled
                [98821, '2026-01-10', 0],
                [98822, '2026-01-17', 0],
                [98823, '2026-01-24', 0],
                [98824, '2099-01-10', 0],
                [98825, '2026-01-31', 1],
            ] as [$id, $date, $cancelled]
        ) {
            $conn->insert('season_practices', [
                'id' => $id, 'season_id' => 98821, 'date' => $date,
                'start_time' => '18:00:00', 'end_time' => '19:00:00', 'is_cancelled' => $cancelled,
            ]);
            $conn->insert('club_coaches_season_practices', [
                'id' => $id, 'season_practice_id' => $id, 'club_coach_id' => (int)self::COACH,
                'is_paid' => $id === 98823 ? 1 : 0,
            ]);
        }

        // The payout for the third practice: 22:30 on 28 February in Halifax, 02:30 on 1 March in
        // UTC, which is how `created` stores it.
        $this->payment(self::P . '1', 'outbound', 45.00, null, '2026-03-01 02:30:00');
        $this->item(self::P . '1', 'ClubCoachesSeasonPractices', '98823', 45.00);
        // An earlier payout, and one that failed later on: neither is the last payment.
        $this->payment(self::P . '2', 'outbound', 45.00, null, '2026-02-01 15:00:00');
        $this->item(self::P . '2', 'ClubCoachesSeasonPractices', '98823', 45.00);
        $this->payment(self::P . '3', 'outbound', 45.00, null, '2026-03-05 15:00:00', ['status' => 'failed']);
        $this->item(self::P . '3', 'ClubCoachesSeasonPractices', '98823', 45.00);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        if ($this->timezoneBefore !== null) {
            date_default_timezone_set($this->timezoneBefore);
        }
        parent::tearDown();
    }

    public function testCountsOnlyPastUnpaidPracticesThatTookPlace(): void
    {
        $this->assertSame([(int)self::COACH => 2], (new CoachPayableService())->countsFor([self::COACH]));
        $this->assertSame([], (new CoachPayableService())->countsFor([]));
    }

    /**
     * Bug: MAX(Payments.created) came back as the bare UTC text of the column and was parsed as
     * club time, so "last paid" read three or four hours later than the payout -- and a payout
     * made in the evening showed as the next day.
     */
    public function testLastPaidIsTheInstantThePayoutWasMade(): void
    {
        // As in production: PHP runs in the club's timezone, not in UTC.
        $this->timezoneBefore = date_default_timezone_get();
        date_default_timezone_set('America/Halifax');

        $lastPaid = (new CoachPayableService())->lastPaidFor([self::COACH]);

        $this->assertSame([(int)self::COACH], array_keys($lastPaid));
        $this->assertSame(
            (new DateTimeImmutable('2026-03-01 02:30:00', new DateTimeZone('UTC')))->getTimestamp(),
            $lastPaid[(int)self::COACH]->getTimestamp(),
        );
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $this->wipePayments('f9882400-');
        $conn->execute('DELETE FROM club_coaches_season_practices WHERE id BETWEEN 98821 AND 98829');
        $conn->execute('DELETE FROM season_practices WHERE id BETWEEN 98821 AND 98829');
    }
}
