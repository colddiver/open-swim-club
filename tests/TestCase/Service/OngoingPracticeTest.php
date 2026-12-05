<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\OngoingPractice;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\Datasource\EntityInterface;
use Cake\ORM\TableRegistry;
use DateTimeImmutable;

/**
 * The practice somebody is signing in for.
 *
 * The window has to be the one the practice screen itself enforces, or the site offers a shortcut
 * to a page that will then refuse to do the thing it was offered for. Note that attendance stays
 * open indefinitely *after* a practice by design — so the obvious test, "can this person take
 * attendance", would send a coach to a session from three weeks ago every time they signed in.
 */
class OngoingPracticeTest extends AppTestCase
{
    private const SEASON = 9801;
    private const PLACE = 9801;
    private const RUNNING = 9801;
    private const LATER_TODAY = 9802;
    private const CANCELLED = 9803;
    private const COACH = '9b801000-0000-4000-8000-000000000001';
    private const SWIMMER = '9b801000-0000-4000-8000-000000000002';
    private const STRANGER = '9b801000-0000-4000-8000-000000000003';

    private OngoingPractice $ongoing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ongoing = new OngoingPractice();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        $conn->insert('places', [
            'id' => self::PLACE,
            'is_used_for_season_practices' => 1,
            'is_used_for_club_events' => 0,
        ]);
        $conn->insert('seasons', [
            'id' => self::SEASON, 'start_date' => '2026-01-01', 'end_date' => '2036-12-31',
        ]);

        $this->person(self::COACH, 'Coach');
        $this->person(self::SWIMMER, 'Swimmer');
        $this->person(self::STRANGER, 'Stranger');
        $conn->insert('club_coaches', ['user_id' => self::COACH, 'season_id' => self::SEASON]);
        $conn->insert('season_memberships', [
            'id' => '9b801000-0000-4000-8000-0000000000a1', 'user_id' => self::SWIMMER,
            'season_id' => self::SEASON, 'total_cost' => 0, 'is_cancelled' => 0, 'is_paid' => 1,
            'created' => '2026-01-02 00:00:00',
        ]);

        // A practice wrapped around this moment, in the club's own timezone.
        $now = $this->clubNow();
        $this->practice(self::RUNNING, $now->modify('-20 minutes'), $now->modify('+40 minutes'));
        // And one later on, so "closest to now" has something to beat.
        $this->practice(
            self::LATER_TODAY,
            $now->modify('+4 hours'),
            $now->modify('+5 hours'),
        );
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testACoachIsSentToThePracticeRunningNow(): void
    {
        $found = $this->ongoing->forUser($this->user(self::COACH));

        $this->assertNotNull($found);
        $this->assertSame(self::RUNNING, (int)$found->get('id'));
    }

    public function testASeasonMemberIsTooAndSoIsNobodyElse(): void
    {
        $this->assertSame(
            self::RUNNING,
            (int)$this->ongoing->forUser($this->user(self::SWIMMER))?->get('id'),
        );

        // Somebody with no membership and no club role has nothing to do there, and the stopwatch
        // would refuse them if they arrived.
        $this->assertNull($this->ongoing->forUser($this->user(self::STRANGER)));
    }

    public function testAPracticeThatIsOverIsNotOffered(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM season_practices WHERE id = ' . self::RUNNING);
        $now = $this->clubNow();
        $this->practice(self::RUNNING, $now->modify('-3 hours'), $now->modify('-2 hours'));

        // Attendance is still open on it -- that is deliberate and is exactly why this cannot be
        // decided by asking whether attendance is available.
        $this->assertNull($this->ongoing->forUser($this->user(self::COACH)));
    }

    public function testAPracticeStillHoursAwayIsNotOffered(): void
    {
        ConnectionManager::get('test')
            ->execute('DELETE FROM season_practices WHERE id = ' . self::RUNNING);

        $this->assertNull($this->ongoing->forUser($this->user(self::COACH)));
    }

    public function testACancelledPracticeIsNotOffered(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM season_practices WHERE id = ' . self::RUNNING);
        $now = $this->clubNow();
        $this->practice(self::CANCELLED, $now->modify('-20 minutes'), $now->modify('+40 minutes'));
        $conn->execute('UPDATE season_practices SET is_cancelled = 1 WHERE id = ' . self::CANCELLED);

        $this->assertNull($this->ongoing->forUser($this->user(self::COACH)));
    }

    public function testACoachIsOfferedItBeforeTheHourStarts(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM season_practices WHERE id = ' . self::RUNNING);
        $now = $this->clubNow();
        // Inside the attendance window (15 minutes) but outside the stopwatch's (5).
        $this->practice(
            self::RUNNING,
            $now->modify('+10 minutes'),
            $now->modify('+70 minutes'),
        );

        // The coach arrives early to set up; that is what the attendance window is for.
        $this->assertSame(
            self::RUNNING,
            (int)$this->ongoing->forUser($this->user(self::COACH))?->get('id'),
        );
        // The swimmer has nothing to record yet.
        $this->assertNull($this->ongoing->forUser($this->user(self::SWIMMER)));
    }

    public function testNobodyIsOfferedAnythingWhenNotSignedIn(): void
    {
        $this->assertNull($this->ongoing->forUser(null));
    }

    private function clubNow(): DateTimeImmutable
    {
        return new DateTimeImmutable(
            'now',
            TableRegistry::getTableLocator()->get('SiteSettings')->timezone(),
        );
    }

    private function user(string $id): EntityInterface
    {
        return TableRegistry::getTableLocator()->get('Users')->get($id);
    }

    private function practice(int $id, DateTimeImmutable $start, DateTimeImmutable $end): void
    {
        ConnectionManager::get('test')->insert('season_practices', [
            'id' => $id, 'season_id' => self::SEASON, 'place_id' => self::PLACE,
            'date' => $start->format('Y-m-d'),
            'start_time' => $start->format('H:i:s'),
            'end_time' => $end->format('H:i:s'),
            'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
        ]);
    }

    private function person(string $id, string $first): void
    {
        ConnectionManager::get('test')->insert('users', [
            'id' => $id, 'username' => strtolower($first) . '-ongoing',
            'email' => strtolower($first) . '@example.test', 'password' => 'x', 'role' => 'user',
            'is_superuser' => 0, 'active' => 1,
            'first_name' => $first, 'last_name' => 'Person',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM season_practices WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM club_coaches WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM season_memberships WHERE season_id = ' . self::SEASON);
        $conn->execute("DELETE FROM users WHERE id LIKE '9b801000-%'");
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute('DELETE FROM places WHERE id = ' . self::PLACE);
    }
}
