<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\ScheduleDeleteGuard;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;

/**
 * What is attached to a practice, an event or a meet, before a committee member may delete it.
 */
class ScheduleDeleteGuardTest extends AppTestCase
{
    private const ID = 8711;
    private const OTHER = 8712;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testCountsWhatIsAttachedAndLeavesOutTheEmptyTables(): void
    {
        $conn = ConnectionManager::get('test');
        foreach (['8b871000-0000-4000-8000-0000000000a1', '8b871000-0000-4000-8000-0000000000a2'] as $membership) {
            $conn->insert('season_practices_season_memberships', [
                'season_practice_id' => self::ID, 'season_membership_id' => $membership,
            ]);
        }
        $conn->insert('club_event_participants', [
            'user_id' => '8b871000-0000-4000-8000-000000000001', 'club_event_id' => self::ID,
        ]);
        // Somebody else's: not counted.
        $conn->insert('club_event_participants', [
            'user_id' => '8b871000-0000-4000-8000-000000000001', 'club_event_id' => self::OTHER,
        ]);

        $found = (new ScheduleDeleteGuard())->dependents([
            'season_practices_season_memberships' => 'season_practice_id',
            'club_event_participants' => 'club_event_id',
            'meet_volunteers' => 'meet_id',
        ], self::ID);

        $this->assertSame([
            'season_practices_season_memberships' => 2,
            'club_event_participants' => 1,
        ], $found);
    }

    public function testNothingAttachedIsAnEmptyList(): void
    {
        $this->assertSame([], (new ScheduleDeleteGuard())->dependents([
            'meet_swimmers' => 'meet_id',
            'swim_time_entries' => 'meet_id',
        ], self::ID));
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute(
            'DELETE FROM season_practices_season_memberships WHERE season_practice_id IN (?, ?)',
            [self::ID, self::OTHER],
        );
        $conn->execute('DELETE FROM club_event_participants WHERE club_event_id IN (?, ?)', [self::ID, self::OTHER]);
    }
}
