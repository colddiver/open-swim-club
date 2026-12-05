<?php
declare(strict_types=1);

namespace App\Test\TestCase\Lib;

use App\Lib\SwimmerStats;
use App\Model\Entity\Season;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\SwimResultsFixtureTrait;
use Cake\Chronos\ChronosDate;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\I18n;
use Cake\ORM\TableRegistry;

/**
 * A swimmer's meet statistics, personal bests and practice attendance, as their profile and a
 * coach's view of them show it.
 */
class SwimmerStatsTest extends AppTestCase
{
    use SwimResultsFixtureTrait;

    private const SEASON = 8721;
    private const PLACE = 8721;
    private const MEMBERSHIP = '8b872000-0000-4000-8000-0000000000a1';

    protected function setUp(): void
    {
        parent::setUp();
        // The stroke names are labels in the reader's language; this reader reads English.
        I18n::setLocale('en');
        $this->wipePractices();
        $this->seedSwimResults();
    }

    protected function tearDown(): void
    {
        $this->wipePractices();
        $this->wipeSwimResults();
        parent::tearDown();
    }

    public function testMeetStatsCountEveryValidMeetEntry(): void
    {
        $stats = SwimmerStats::loadMeetStats(self::ALEX);

        // Ten valid entries at four meets: the relay leg counts, the disqualified swim and the
        // practice time do not. Short and long course are by course id, and the meet without a
        // course is neither.
        $this->assertSame([
            'total_entries' => 10,
            'total_meets' => 4,
            'swimming_since' => '2025',
            'scm_entries' => 6,
            'lcm_entries' => 3,
            'fav_stroke' => 'Freestyle',
        ], $stats);
    }

    public function testMeetStatsForSomebodyWhoHasNeverRaced(): void
    {
        $this->assertSame([
            'total_entries' => 0,
            'total_meets' => 0,
            'swimming_since' => null,
            'scm_entries' => 0,
            'lcm_entries' => 0,
            'fav_stroke' => null,
        ], SwimmerStats::loadMeetStats('8b872000-0000-4000-8000-0000000000ff'));
    }

    public function testPersonalBestsHoldTheBestTheLatestAndTheCount(): void
    {
        $bests = SwimmerStats::loadPersonalBests(self::ALEX);

        // Swims on the same day come back in no particular order, so neither do these keys.
        $this->assertEqualsCanonicalizing(['FR', 'BK', 'IM'], array_keys($bests));
        $this->assertEqualsCanonicalizing([50, 100], array_keys($bests['FR']));
        $this->assertSame([self::LC, self::SC], array_keys($bests['FR'][50]), 'newest first');
        $this->assertSame(
            [
                'best_time' => 3050, 'pb_date' => '2025-11-15',
                'recent_time' => 3200, 'recent_date' => '2026-01-20', 'count' => 2,
            ],
            $this->datesAsText($bests['FR'][50][self::SC]),
        );
        $this->assertSame(
            [
                'best_time' => 3100, 'pb_date' => '2026-03-07',
                'recent_time' => 3100, 'recent_date' => '2026-03-07', 'count' => 1,
            ],
            $this->datesAsText($bests['FR'][50][self::LC]),
        );
        $this->assertSame(6800, $bests['FR'][100][self::LC]['best_time']);
        $this->assertSame(3500, $bests['BK'][50][self::SC]['best_time']);
        $this->assertSame(16000, $bests['IM'][200][self::SC]['best_time']);
        // Nothing for 25 m (off the grid), and the meet with no course is nowhere.
        $this->assertArrayNotHasKey(25, $bests['FR']);
    }

    public function testPracticeStatsMeasureTheWindowThatHasPassed(): void
    {
        $season = $this->seedPractices();

        $stats = SwimmerStats::loadPracticeStats(self::ALEX, $season);

        // Three practices over a fifteen-week season that is over; Tuesdays twice, Thursday once.
        $this->assertSame([
            'total_attended' => 3,
            'avg_per_week' => 0.2,
            'typical_days' => ['Tuesday', 'Thursday'],
            'typical_lane' => 3,
        ], $stats);
    }

    /**
     * @param array<string, mixed> $cell
     * @return array<string, mixed>
     */
    private function datesAsText(array $cell): array
    {
        foreach (['pb_date', 'recent_date'] as $key) {
            if ($cell[$key] instanceof ChronosDate) {
                $cell[$key] = $cell[$key]->format('Y-m-d');
            }
        }

        return $cell;
    }

    private function seedPractices(): Season
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('places', ['id' => self::PLACE, 'is_used_for_season_practices' => 1, 'is_used_for_club_events' => 0]);
        $conn->insert('seasons', ['id' => self::SEASON, 'start_date' => '2025-09-01', 'end_date' => '2025-12-15']);
        $practices = [
            8721 => ['2025-09-02', 0, 3],  // Tuesday
            8722 => ['2025-09-04', 0, 3],  // Thursday
            8723 => ['2025-09-09', 0, 4],  // Tuesday
            8724 => ['2025-09-16', 1, 3],  // Tuesday, cancelled
            8725 => ['2025-12-20', 0, 3],  // after the season's window
        ];
        $conn->insert('season_memberships', [
            'id' => self::MEMBERSHIP, 'user_id' => self::ALEX, 'season_id' => self::SEASON,
            'total_cost' => 100.00, 'is_cancelled' => 0, 'is_paid' => 1, 'created' => '2025-08-01 12:00:00',
        ]);
        foreach ($practices as $id => [$date, $cancelled, $lane]) {
            $conn->insert('season_practices', [
                'id' => $id, 'season_id' => self::SEASON, 'place_id' => self::PLACE, 'date' => $date,
                'start_time' => '07:00:00', 'end_time' => '08:00:00',
                'is_cancelled' => $cancelled, 'is_not_regular_datetime' => 0,
            ]);
            $conn->insert('season_practices_season_memberships', [
                'season_practice_id' => $id, 'season_membership_id' => self::MEMBERSHIP, 'lane' => $lane,
            ]);
        }

        $season = TableRegistry::getTableLocator()->get('Seasons')->get(self::SEASON);
        assert($season instanceof Season);

        return $season;
    }

    private function wipePractices(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM season_practices_season_memberships WHERE season_membership_id = ?', [self::MEMBERSHIP]);
        $conn->execute('DELETE FROM season_practices WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM season_memberships WHERE id = ?', [self::MEMBERSHIP]);
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute('DELETE FROM places WHERE id = ' . self::PLACE);
    }
}
