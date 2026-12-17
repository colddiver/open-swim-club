<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\GuestAttendanceMatches;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\QueryLogTrait;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Guest attendance that belongs to one of the season's members.
 *
 * What a coach types at the side of a pool is whatever they need to recognise somebody by, which
 * is usually a first name: of twenty-five guest rows in one real season, thirteen were a bare
 * first name and one was "Odette B". Matching on full names alone found none of them.
 *
 * There used to be a rule that the membership had to be created *after* the practice. It excluded
 * a swimmer who registered the same afternoon and a member whose name a coach had shortened —
 * exactly the rows somebody wants to fix — so it is a reason shown beside a candidate now, not a
 * filter.
 */
class GuestAttendanceMatchesTest extends AppTestCase
{
    use QueryLogTrait;

    private const SEASON = 9601;
    private const PRACTICE = 9601;
    private const PLACE = 9601;
    private const JOINED_LATER = '9b601000-0000-4000-8000-000000000001';
    private const ALREADY_MEMBER = '9b601000-0000-4000-8000-000000000002';
    private const DAVID_ONE = '9b601000-0000-4000-8000-000000000003';
    private const DAVID_TWO = '9b601000-0000-4000-8000-000000000004';
    private const MEMBERSHIP_LATER = '9b601000-0000-4000-8000-0000000000a1';
    private const MEMBERSHIP_EARLY = '9b601000-0000-4000-8000-0000000000a2';

    private GuestAttendanceMatches $matches;

    protected function setUp(): void
    {
        parent::setUp();
        $this->matches = new GuestAttendanceMatches();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        $conn->insert('places', [
            'id' => self::PLACE,
            'is_used_for_season_practices' => 1,
            'is_used_for_club_events' => 0,
        ]);
        $conn->insert('seasons', [
            'id' => self::SEASON, 'start_date' => '2026-09-01', 'end_date' => '2026-12-15',
        ]);
        $conn->insert('season_practices', [
            'id' => self::PRACTICE, 'season_id' => self::SEASON, 'place_id' => self::PLACE,
            'date' => '2026-09-10', 'start_time' => '07:10:00', 'end_time' => '08:10:00',
            'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
        ]);

        // Registered a week after the practice: the swimmer who tried the club first.
        $this->member(self::JOINED_LATER, self::MEMBERSHIP_LATER, 'Renée', 'Tolliver', '2026-09-17 09:00:00');
        // Already a member on the day.
        $this->member(self::ALREADY_MEMBER, self::MEMBERSHIP_EARLY, 'Gwendolyn', 'Marsh', '2026-08-20 09:00:00');
    }

    protected function tearDown(): void
    {
        $this->wipe();
        TableRegistry::getTableLocator()->clear();
        parent::tearDown();
    }

    public function testAGuestWhoRegisteredAfterwardsIsOffered(): void
    {
        $this->guest('Renée Tolliver', lane: 4);

        $found = $this->matches->forSeason(self::SEASON);

        $this->assertCount(1, $found);
        $this->assertSame(4, $found[0]['lane']);
        $this->assertCount(1, $found[0]['candidates']);
        $this->assertSame(self::MEMBERSHIP_LATER, $found[0]['candidates'][0]['membership_id']);
        $this->assertSame('exact', $found[0]['candidates'][0]['level']);
        $this->assertTrue($found[0]['candidates'][0]['registered_after']);
    }

    public function testAFirstNameOnTheirOwnIsEnough(): void
    {
        // The reported case: a first name on the whiteboard, the full name in the registrations.
        $this->guest('Renée');

        $found = $this->matches->forSeason(self::SEASON);

        $this->assertCount(1, $found);
        $this->assertSame('first_exact', $found[0]['candidates'][0]['level']);
        $this->assertSame(self::MEMBERSHIP_LATER, $found[0]['candidates'][0]['membership_id']);
    }

    public function testAShortenedFirstNameIsOffered(): void
    {
        $this->guest('Gwen');

        $found = $this->matches->forSeason(self::SEASON);

        $this->assertCount(1, $found);
        $this->assertSame('first_prefix', $found[0]['candidates'][0]['level']);
        $this->assertSame(self::MEMBERSHIP_EARLY, $found[0]['candidates'][0]['membership_id']);
    }

    public function testTwoLettersAreNotEnoughToGoOn(): void
    {
        // "St" would reach half a club. Three characters is the floor.
        $this->guest('St');

        $this->assertSame([], $this->matches->forSeason(self::SEASON));
    }

    public function testAFirstNameAndAnInitial(): void
    {
        $this->guest('Renée T');

        $found = $this->matches->forSeason(self::SEASON);

        $this->assertCount(1, $found);
        $this->assertSame('first_initial', $found[0]['candidates'][0]['level']);
    }

    public function testAMemberWhoWasAlreadyRegisteredIsStillOffered(): void
    {
        $this->guest('Gwendolyn Marsh');

        $found = $this->matches->forSeason(self::SEASON);

        // A coach writing a member down as a guest is exactly the row somebody wants to fix. It is
        // offered, and told apart from the "tried the club, then joined" story by this flag.
        $this->assertCount(1, $found);
        $this->assertFalse($found[0]['candidates'][0]['registered_after']);
    }

    public function testAccentsAndCasingDoNotHideTheMatch(): void
    {
        $this->guest('renee tolliver');

        // A coach types what they hear, on a phone, without accents.
        $this->assertCount(1, $this->matches->forSeason(self::SEASON));
    }

    public function testOneFirstNameSharedByTwoMembersOffersBoth(): void
    {
        $this->member(self::DAVID_ONE, '9b601000-0000-4000-8000-0000000000a3', 'Callum', 'Hargrove', '2026-08-01 09:00:00');
        $this->member(self::DAVID_TWO, '9b601000-0000-4000-8000-0000000000a4', 'Callum', 'Pryce', '2026-08-01 09:00:00');
        $this->guest('Callum');

        $found = $this->matches->forSeason(self::SEASON);

        // Guessing between them is the one thing this must not do.
        $this->assertCount(1, $found);
        $this->assertSame(
            ['Callum Hargrove', 'Callum Pryce'],
            array_column($found[0]['candidates'], 'member_name'),
        );
    }

    public function testAnExactMatchIsOfferedAheadOfAFirstName(): void
    {
        $this->member(self::DAVID_ONE, '9b601000-0000-4000-8000-0000000000a3', 'Renée', 'Arbour', '2026-08-01 09:00:00');
        $this->guest('Renée Tolliver');

        $found = $this->matches->forSeason(self::SEASON);

        $this->assertSame('exact', $found[0]['candidates'][0]['level']);
        $this->assertSame('Renée Tolliver', $found[0]['candidates'][0]['member_name']);
    }

    public function testADifferentPersonIsNotOffered(): void
    {
        $this->guest('Mireille Vance');

        $this->assertSame([], $this->matches->forSeason(self::SEASON));
    }

    public function testTheAttendanceLandsOnTheRegistrationHeldOnTheDay(): void
    {
        // A season sold as two sessions: one swimmer, two registrations. The practice belongs to
        // the one that existed when it was swum.
        ConnectionManager::get('test')->insert('season_memberships', [
            'id' => '9b601000-0000-4000-8000-0000000000b1', 'user_id' => self::ALREADY_MEMBER,
            'season_id' => self::SEASON, 'total_cost' => 100.00, 'is_cancelled' => 0,
            'is_paid' => 1, 'created' => '2026-11-01 09:00:00',
        ]);
        $this->guest('Gwendolyn Marsh');

        $found = $this->matches->forSeason(self::SEASON);

        // One row for the person, not one per registration.
        $this->assertCount(1, $found[0]['candidates']);
        $this->assertSame(self::MEMBERSHIP_EARLY, $found[0]['candidates'][0]['membership_id']);
    }

    public function testMovingItAcrossMarksTheMemberPresentAndRemovesTheGuest(): void
    {
        $guestId = $this->guest('Renée Tolliver', lane: 4);
        $conn = ConnectionManager::get('test');

        $this->assertTrue($this->matches->convert($guestId, self::MEMBERSHIP_LATER));

        $row = $conn->execute(
            'SELECT lane FROM season_practices_season_memberships '
            . 'WHERE season_practice_id = ? AND season_membership_id = ?',
            [self::PRACTICE, self::MEMBERSHIP_LATER],
        )->fetch('assoc');

        // The lane is a fact about the practice, not about how the swimmer was written down.
        $this->assertSame(4, (int)$row['lane']);
        $this->assertNull(
            $conn->execute('SELECT id FROM season_practice_guests WHERE id = ?', [$guestId])
                ->fetch('assoc') ?: null,
        );
        $this->assertSame([], $this->matches->forSeason(self::SEASON));
    }

    public function testAMemberAlreadyMarkedPresentIsNotDuplicated(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('season_practices_season_memberships', [
            'season_practice_id' => self::PRACTICE,
            'season_membership_id' => self::MEMBERSHIP_LATER,
            'lane' => 2,
        ]);
        $guestId = $this->guest('Renée Tolliver', lane: 4);

        $this->matches->convert($guestId, self::MEMBERSHIP_LATER);

        $rows = $conn->execute(
            'SELECT lane FROM season_practices_season_memberships WHERE season_practice_id = ?',
            [self::PRACTICE],
        )->fetchAll('assoc');

        // Somebody added them by hand in the meantime; the guest row goes, the lane they were
        // actually given stays.
        $this->assertCount(1, $rows);
        $this->assertSame(2, (int)$rows[0]['lane']);
    }

    public function testDismissingClearsEveryNameOfferedForThatGuest(): void
    {
        $this->member(self::DAVID_ONE, '9b601000-0000-4000-8000-0000000000a3', 'Callum', 'Hargrove', '2026-08-01 09:00:00');
        $this->member(self::DAVID_TWO, '9b601000-0000-4000-8000-0000000000a4', 'Callum', 'Pryce', '2026-08-01 09:00:00');
        $guestId = $this->guest('Callum');

        $this->matches->dismiss($guestId, [self::DAVID_ONE, self::DAVID_TWO], null);

        // Answering "none of these" about one name would bring the row back tomorrow under the
        // other; the answer is about the guest.
        $this->assertSame([], $this->matches->forSeason(self::SEASON));
    }

    public function testOnlyAnOfferedPairingCanBeActedOn(): void
    {
        $guestId = $this->guest('Renée Tolliver');

        $this->assertNotNull($this->matches->offered(self::SEASON, $guestId, self::MEMBERSHIP_LATER));
        // The ids arrive from a form; an arbitrary pairing is not something the screen can do.
        $this->assertNull($this->matches->offered(self::SEASON, $guestId, self::MEMBERSHIP_EARLY));
    }

    public function testTheGuestRowIsDescribedInPlainValues(): void
    {
        $guestId = $this->guest('Renée Tolliver', lane: 4);

        $found = $this->matches->forSeason(self::SEASON);

        // The card prints these as they are; the date is the practice's own, as typed.
        $this->assertSame($guestId, $found[0]['guest_id']);
        $this->assertSame('Renée Tolliver', $found[0]['guest_name']);
        $this->assertSame(self::PRACTICE, $found[0]['practice_id']);
        $this->assertSame('2026-09-10', $found[0]['date']);
        $this->assertSame(
            [
                'membership_id' => self::MEMBERSHIP_LATER,
                'user_id' => self::JOINED_LATER,
                'member_name' => 'Renée Tolliver',
                'level' => 'exact',
                'registered_after' => true,
                'other_attendances' => 0,
            ],
            $found[0]['candidates'][0],
        );
    }

    public function testOtherAttendancesCountEveryRegistrationThePersonHolds(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('season_practices_season_memberships', [
            'season_practice_id' => self::PRACTICE, 'season_membership_id' => self::MEMBERSHIP_EARLY, 'lane' => 1,
        ]);
        $this->guest('Gwendolyn Marsh');

        $found = $this->matches->forSeason(self::SEASON);

        $this->assertSame(1, $found[0]['candidates'][0]['other_attendances']);
    }

    public function testACancelledRegistrationIsNotOffered(): void
    {
        ConnectionManager::get('test')->update(
            'season_memberships',
            ['is_cancelled' => 1],
            ['id' => self::MEMBERSHIP_LATER],
        );
        $this->guest('Renée Tolliver');

        $this->assertSame([], $this->matches->forSeason(self::SEASON));
    }

    /**
     * Bug 7 of the raw SQL audit: `created` is an instant, stored in UTC, and the practice date is
     * the club's wall clock. Compared as text, a registration made at nine in the evening in Halifax
     * is dated the next day, so it read as made after a practice swum that same day.
     */
    public function testAnEveningRegistrationIsDatedInTheClubsTime(): void
    {
        $created = $this->utcFor('2026-09-10 21:30:00');
        $this->member(self::DAVID_ONE, '9b601000-0000-4000-8000-0000000000a3', 'Callum', 'Hargrove', $created);
        $this->guest('Callum Hargrove');

        $found = $this->matches->forSeason(self::SEASON);

        $this->assertFalse(
            $found[0]['candidates'][0]['registered_after'],
            'Registered at 21:30 on the evening of the practice: that is not "afterwards".',
        );
    }

    public function testTheRegistrationHeldOnTheDayIsChosenInTheClubsTime(): void
    {
        // Two registrations: one from August, and one made the evening of the practice.
        $this->member(self::DAVID_ONE, '9b601000-0000-4000-8000-0000000000a3', 'Callum', 'Hargrove', '2026-08-01 09:00:00');
        ConnectionManager::get('test')->insert('season_memberships', [
            'id' => '9b601000-0000-4000-8000-0000000000b2', 'user_id' => self::DAVID_ONE,
            'season_id' => self::SEASON, 'total_cost' => 100.00, 'is_cancelled' => 0,
            'is_paid' => 1, 'created' => $this->utcFor('2026-09-10 21:30:00'),
        ]);
        $this->guest('Callum Hargrove');

        $found = $this->matches->forSeason(self::SEASON);

        $this->assertSame('9b601000-0000-4000-8000-0000000000b2', $found[0]['candidates'][0]['membership_id']);
    }

    public function testMovingItAcrossAndDismissingAreInTheChangeHistory(): void
    {
        $this->member(self::DAVID_ONE, '9b601000-0000-4000-8000-0000000000a3', 'Callum', 'Hargrove', '2026-08-01 09:00:00');
        $moved = $this->guest('Renée Tolliver', lane: 4);
        $dismissed = $this->guest('Callum');

        $this->matches->convert($moved, self::MEMBERSHIP_LATER);
        $this->matches->dismiss($dismissed, [self::DAVID_ONE], self::ALREADY_MEMBER);

        $conn = ConnectionManager::get('test');
        $sources = array_column($conn->execute(
            "SELECT CONCAT(source, ':', type) AS what FROM audit_logs WHERE source IN "
            . "('season_practices_season_memberships', 'season_practice_guests', 'season_practice_guest_dismissals') "
            . 'ORDER BY id',
        )->fetchAll('assoc'), 'what');

        $this->assertSame([
            'season_practices_season_memberships:create',
            'season_practice_guests:delete',
            'season_practice_guest_dismissals:create',
        ], $sources);
    }

    public function testADismissalRecordsWhoAndWhenAndMayBeRepeated(): void
    {
        $this->member(self::DAVID_ONE, '9b601000-0000-4000-8000-0000000000a3', 'Callum', 'Hargrove', '2026-08-01 09:00:00');
        $guestId = $this->guest('Callum');

        $this->matches->dismiss($guestId, [self::DAVID_ONE, self::DAVID_ONE], self::ALREADY_MEMBER);
        // Two people answering the same card: the second answer is not an error.
        $this->matches->dismiss($guestId, [self::DAVID_ONE], null);

        $rows = ConnectionManager::get('test')->execute(
            'SELECT user_id, created, created_by FROM season_practice_guest_dismissals WHERE season_practice_guest_id = ?',
            [$guestId],
        )->fetchAll('assoc');

        $this->assertCount(1, $rows);
        $this->assertSame(self::DAVID_ONE, $rows[0]['user_id']);
        $this->assertSame(self::ALREADY_MEMBER, $rows[0]['created_by']);
        // An instant, so UTC.
        $this->assertEqualsWithDelta(time(), strtotime($rows[0]['created'] . ' UTC'), 120);
    }

    /** What was dismissed in every season there has been was read for this one's. */
    public function testOnlyThisSeasonsDismissalsAreRead(): void
    {
        $this->guest('Gwen');

        $queries = $this->queriesDuring(fn() => $this->matches->forSeason(self::SEASON));

        $reads = $this->readsOf('season_practice_guest_dismissals', $queries);
        $this->assertCount(1, $reads);
        $this->assertMatchesRegularExpression('/season_id`? = ' . self::SEASON . '\b/', $reads[0]);
    }

    private function utcFor(string $clubWallClock): string
    {
        $local = new DateTimeImmutable($clubWallClock, new DateTimeZone(date_default_timezone_get()));
        $utc = $local->setTimezone(new DateTimeZone('UTC'));
        if ($utc->format('Y-m-d') === $local->format('Y-m-d')) {
            $this->markTestSkipped('The club keeps UTC, so its evening is the same date in both.');
        }

        return $utc->format('Y-m-d H:i:s');
    }

    private function guest(string $name, ?int $lane = null): int
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('season_practice_guests', [
            'season_practice_id' => self::PRACTICE, 'name' => $name, 'lane' => $lane,
        ]);

        return (int)$conn->execute('SELECT LAST_INSERT_ID() AS id')->fetch('assoc')['id'];
    }

    private function member(
        string $userId,
        string $membershipId,
        string $first,
        string $last,
        string $created,
    ): void {
        $conn = ConnectionManager::get('test');
        $conn->insert('users', [
            'id' => $userId, 'username' => strtolower($last) . '-guest-test',
            'email' => strtolower($last) . '@example.test', 'password' => 'x', 'role' => 'user',
            'is_superuser' => 0, 'active' => 1,
            'first_name' => $first, 'last_name' => $last,
            'date_of_birth' => '2010-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $conn->insert('season_memberships', [
            'id' => $membershipId, 'user_id' => $userId, 'season_id' => self::SEASON,
            'total_cost' => 100.00, 'is_cancelled' => 0, 'is_paid' => 1, 'created' => $created,
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM season_practice_guest_dismissals');
        $conn->execute(
            "DELETE FROM audit_logs WHERE source IN ('season_practices_season_memberships', "
            . "'season_practice_guests', 'season_practice_guest_dismissals')",
        );
        $conn->execute('DELETE FROM season_practice_guests WHERE season_practice_id = ' . self::PRACTICE);
        $conn->execute(
            'DELETE FROM season_practices_season_memberships WHERE season_practice_id = ' . self::PRACTICE,
        );
        $conn->execute('DELETE FROM season_practices WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM season_memberships WHERE season_id = ' . self::SEASON);
        $conn->execute("DELETE FROM users WHERE id LIKE '9b601000-%'");
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute('DELETE FROM places WHERE id = ' . self::PLACE);
    }
}
