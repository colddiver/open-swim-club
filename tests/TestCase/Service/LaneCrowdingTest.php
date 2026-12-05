<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\LaneCrowding;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;

/**
 * Lane crowding: who was in which lane, and which weekly slots run over.
 *
 * The club asked, by way of hand-written SQL, where and how often a lane holds more swimmers than
 * it should. These pin the answers the screens now give in its place: guests count (they take a
 * place in the water), somebody with no lane counts towards the practice but no lane, the number a
 * lane holds is the practice's own or its pool's (never a constant), and the season summary leaves
 * out what has not happened, was cancelled, or had nobody's attendance taken -- an evening without
 * a register is not an empty evening.
 */
class LaneCrowdingTest extends AppTestCase
{
    private const SEASON = 9461;
    private const PLACE = 9461;
    /** Two weeks ago: lane 5 holds six members and a guest, lane 3 two, one swimmer with no lane. */
    private const CROWDED = 9461;
    /** A week ago, same slot: five in lane 5. */
    private const ROOMY = 9462;
    /** Same slot, cancelled, yet with attendance on it from before it was called off. */
    private const CANCELLED = 9463;
    /** Next week, same slot, with lanes already pencilled in. */
    private const UPCOMING = 9464;
    /** Three weeks ago, same slot, nobody took attendance. */
    private const UNRECORDED = 9465;
    /** A Thursday, no lanes recorded on the practice. */
    private const NO_LANES = 9466;
    /** A Saturday at another pool, which has no usual number: counted, never flagged. */
    private const NOT_SET = 9467;
    private const OTHER_PLACE = 9462;

    private const USER_PREFIX = '9b461000-0000-4000-8000-0000000000';
    private const MEMBERSHIP_PREFIX = '9b461000-0000-4000-8000-0000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $today = Date::now();

        // The pool's usual number is 8; the season's evening slot says 6, and wins.
        $conn->insert('places', [
            'id' => self::PLACE, 'lane_capacity' => 8,
            'is_used_for_season_practices' => 1, 'is_used_for_club_events' => 0,
        ]);
        $conn->insert('places', [
            'id' => self::OTHER_PLACE, 'is_used_for_season_practices' => 1, 'is_used_for_club_events' => 0,
        ]);
        $conn->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => $today->subDays(60)->format('Y-m-d'),
            'end_date' => $today->addDays(60)->format('Y-m-d'),
        ]);
        for ($n = 10; $n <= 19; $n++) {
            $conn->insert('users', [
                'id' => self::USER_PREFIX . $n, 'username' => 'crowding-' . $n,
                'email' => 'crowding-' . $n . '@example.test', 'password' => 'x',
                'role' => 'user', 'is_superuser' => 0, 'active' => 1,
                'first_name' => 'Swimmer', 'last_name' => 'N' . $n,
                'date_of_birth' => '1980-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
            $conn->insert('season_memberships', [
                'id' => self::MEMBERSHIP_PREFIX . $n, 'user_id' => self::USER_PREFIX . $n,
                'season_id' => self::SEASON, 'total_cost' => 100.00, 'is_cancelled' => 0, 'is_paid' => 1,
            ]);
        }

        // Every slot practice on the same weekday as the crowded one, so they share a slot.
        $base = $today->subDays(14);
        $this->practice(self::CROWDED, $base, lanes: [1, 2, 3, 4, 5, 6]);
        $this->practice(self::ROOMY, $base->addDays(7), lanes: [1, 2, 3, 4, 5, 6]);
        $this->practice(self::CANCELLED, $base->subDays(14), lanes: [1, 2, 3, 4, 5, 6], cancelled: true);
        $this->practice(self::UPCOMING, $base->addDays(21), lanes: [1, 2, 3, 4, 5, 6]);
        $this->practice(self::UNRECORDED, $base->subDays(7), lanes: [1, 2, 3, 4, 5, 6]);
        $this->practice(self::NO_LANES, $base->addDays(2), lanes: null, start: '19:30:00', capacity: null);
        $this->practice(self::NOT_SET, $base->addDays(4), lanes: [1, 2, 3, 4], start: '08:00:00', capacity: null, place: self::OTHER_PLACE);

        $this->attend(self::CROWDED, [10, 11, 12, 13, 14, 15], 5);
        $this->guest(self::CROWDED, 5);
        $this->attend(self::CROWDED, [16, 17], 3);
        $this->attend(self::CROWDED, [18], null);

        $this->attend(self::ROOMY, [10, 11, 12, 13, 14], 5);
        $this->attend(self::CANCELLED, [10, 11, 12, 13, 14, 15, 16], 5);
        $this->attend(self::UPCOMING, [10, 11, 12, 13, 14, 15, 16, 17], 5);
        $this->attend(self::NO_LANES, [10, 11], 2);
        $this->attend(self::NOT_SET, [10, 11, 12, 13, 14, 15, 16, 17, 18], 1);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        TableRegistry::getTableLocator()->clear();
        parent::tearDown();
    }

    public function testALaneCountsGuestsAndThePracticeCountsTheSwimmerWithNoLane(): void
    {
        $counts = (new LaneCrowding())->countsFor([self::CROWDED]);

        $this->assertSame(
            ['total' => 10, 'lanes' => [3 => 2, 5 => 7], 'no_lane' => 1],
            $counts[self::CROWDED],
            'Six members and a guest in lane 5: the guest takes a place in the water too.',
        );
    }

    public function testAPracticeNobodyAttendedIsAbsent(): void
    {
        $counts = (new LaneCrowding())->countsFor([self::UNRECORDED, self::ROOMY]);

        $this->assertArrayNotHasKey(self::UNRECORDED, $counts);
        $this->assertSame(5, $counts[self::ROOMY]['total']);
        $this->assertSame([], (new LaneCrowding())->countsFor([]));
    }

    public function testOnlyLanesAboveTheCapacityAreOver(): void
    {
        $this->assertSame([5 => 7], LaneCrowding::overCapacity([3 => 2, 4 => 6, 5 => 7], 6));
        $this->assertSame([], LaneCrowding::overCapacity([4 => 6], 6), 'Six in a lane of six is full, not over.');
        $this->assertSame([4 => 6, 5 => 7], LaneCrowding::overCapacity([3 => 2, 4 => 6, 5 => 7], 5));
        $this->assertSame([], LaneCrowding::overCapacity([5 => 40], null), 'No number set: nothing is flagged.');
    }

    public function testThePracticeHoldsItsLanesTimesTheLaneCapacity(): void
    {
        $this->assertSame(36, LaneCrowding::practiceCapacity('[1,2,3,4,5,6]', 6));
        $this->assertSame(40, LaneCrowding::practiceCapacity([3, 4, 5, 6], 10), 'A long-course pool holds more per lane.');
        $this->assertNull(LaneCrowding::practiceCapacity(null, 6), 'No lanes recorded: no capacity to show.');
        $this->assertNull(LaneCrowding::practiceCapacity('[]', 6));
        $this->assertNull(LaneCrowding::practiceCapacity('[1,2]', null), 'No number per lane: no capacity either.');
    }

    public function testAPracticeTakesItsOwnNumberThenItsPoolsThenNone(): void
    {
        $practices = TableRegistry::getTableLocator()->get('SeasonPractices');
        $get = fn(int $id) => $practices->get($id, contain: ['Places']);

        $this->assertSame(6, LaneCrowding::laneCapacityOf($get(self::CROWDED)), 'The slot\'s 6 beats the pool\'s 8.');
        $this->assertSame(8, LaneCrowding::laneCapacityOf($get(self::NO_LANES)), 'No number of its own: the pool\'s.');
        $this->assertNull(LaneCrowding::laneCapacityOf($get(self::NOT_SET)), 'Neither: unknown, not a default.');
    }

    public function testTheSeasonSummaryCountsOnlyPracticesThatRanWithAttendanceTaken(): void
    {
        $crowding = new LaneCrowding();
        $practices = TableRegistry::getTableLocator()->get('SeasonPractices')->find()
            ->where(['SeasonPractices.season_id' => self::SEASON])
            ->contain(['Places'])
            ->orderBy(['SeasonPractices.date' => 'ASC'])
            ->all();
        $ids = $practices->extract('id')->toList();

        $summary = $crowding->slotSummary($practices, $crowding->countsFor($ids), Date::now());

        $this->assertCount(3, $summary, 'One row per weekly slot.');
        $byStart = [];
        foreach ($summary as $row) {
            $byStart[$row['start']->format('H:i')] = $row;
        }
        [$evening, $thursday, $notSet] = [$byStart['19:00'], $byStart['19:30'], $byStart['08:00']];

        // The crowded and the roomy week only: not the cancelled one, not next week's pencilled-in
        // lanes, not the week nobody took attendance.
        $this->assertSame(2, $evening['practices']);
        $this->assertSame(7.5, $evening['average']);
        $this->assertSame(10, $evening['most']);
        $this->assertSame(6, $evening['lane_capacity']);
        $this->assertSame(36, $evening['capacity']);
        $this->assertSame(0, $evening['over_capacity']);
        $this->assertSame(1, $evening['crowded']);
        $this->assertSame([5 => 1], $evening['lanes_over']);

        $this->assertSame(1, $thursday['practices']);
        $this->assertSame(8, $thursday['lane_capacity'], 'The pool\'s usual number.');
        $this->assertNull($thursday['capacity'], 'A practice without lanes has no capacity to compare with.');
        $this->assertSame(0, $thursday['crowded']);

        // Nine in lane 1 and nobody knows how many it holds: counted, and not flagged.
        $this->assertNull($notSet['lane_capacity']);
        $this->assertSame(9, $notSet['most']);
        $this->assertSame(0, $notSet['crowded']);
        $this->assertSame([], $notSet['lanes_over']);
    }

    /** @param list<int>|null $lanes */
    private function practice(
        int $id,
        Date $date,
        ?array $lanes,
        bool $cancelled = false,
        string $start = '19:00:00',
        ?int $capacity = 6,
        int $place = self::PLACE,
    ): void {
        ConnectionManager::get('test')->insert('season_practices', [
            'id' => $id, 'season_id' => self::SEASON, 'place_id' => $place,
            'lane_capacity' => $capacity,
            'date' => $date->format('Y-m-d'),
            'start_time' => $start, 'end_time' => $start === '08:00:00' ? '09:00:00' : '21:00:00',
            'lanes' => $lanes === null ? null : json_encode($lanes),
            'is_cancelled' => $cancelled ? 1 : 0, 'is_not_regular_datetime' => 0,
        ]);
    }

    /** @param list<int> $swimmers */
    private function attend(int $practiceId, array $swimmers, ?int $lane): void
    {
        foreach ($swimmers as $n) {
            ConnectionManager::get('test')->insert('season_practices_season_memberships', [
                'season_practice_id' => $practiceId,
                'season_membership_id' => self::MEMBERSHIP_PREFIX . $n,
                'lane' => $lane,
            ]);
        }
    }

    private function guest(int $practiceId, ?int $lane): void
    {
        ConnectionManager::get('test')->insert('season_practice_guests', [
            'season_practice_id' => $practiceId, 'name' => 'Visiting Swimmer', 'lane' => $lane,
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $practices = implode(',', [
            self::CROWDED, self::ROOMY, self::CANCELLED, self::UPCOMING, self::UNRECORDED, self::NO_LANES, self::NOT_SET,
        ]);
        $conn->execute("DELETE FROM season_practice_guests WHERE season_practice_id IN ($practices)");
        $conn->execute("DELETE FROM season_practices_season_memberships WHERE season_practice_id IN ($practices)");
        $conn->execute('DELETE FROM season_practices WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM season_memberships WHERE season_id = ' . self::SEASON);
        $conn->execute("DELETE FROM users WHERE id LIKE '" . self::USER_PREFIX . "%'");
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute('DELETE FROM places WHERE id IN (' . self::PLACE . ',' . self::OTHER_PLACE . ')');
    }
}
