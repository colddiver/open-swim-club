<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\SeasonWarnings;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use DateTimeImmutable;
use DateTimeZone;

/**
 * What the overview warns a registrar about.
 *
 * The case this exists for: a swimmer refunded in full whose price was never reduced. The
 * registration still says they owe what they were charged, so it reads as unpaid for ever and
 * turns up in every chase — and nothing on the season anywhere said so. A refund moves the money;
 * a rebate is what says the club no longer expects it, and the two are easy to confuse.
 *
 * The other half of that test matters as much: a refund that *was* rebated must not be flagged, or
 * the warning becomes noise and gets ignored along with everything beside it.
 */
class SeasonWarningsTest extends AppTestCase
{
    private const SEASON = 9401;
    private const REFUNDED = '9b401000-0000-4000-8000-000000000001';
    private const REBATED = '9b401000-0000-4000-8000-000000000002';
    private const SETTLED = '9b401000-0000-4000-8000-000000000003';
    private const COACH = '9b401000-0000-4000-8000-000000000004';
    private const FILED_COACH = '9b401000-0000-4000-8000-000000000005';
    private const BODY = 9401;
    private const YEAR = 9401;
    private const PLACE = 9401;

    private SeasonWarnings $warnings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->warnings = new SeasonWarnings();
        $this->wipe();

        $conn = ConnectionManager::get('test');
        $conn->insert('seasons', [
            'id' => self::SEASON, 'start_date' => '2026-09-01', 'end_date' => '2026-12-15',
        ]);
        $conn->insert('payment_types', ['id' => 94, 'code' => 'sw-test', 'is_system_type' => 1]);
        $conn->insert('places', [
            'id' => self::PLACE, 'is_used_for_season_practices' => 1, 'is_used_for_club_events' => 0,
        ]);

        $people = [
            self::REFUNDED => 'Refunded',
            self::REBATED => 'Rebated',
            self::SETTLED => 'Settled',
            self::COACH => 'Coach',
            self::FILED_COACH => 'Filed',
        ];
        foreach ($people as $id => $name) {
            $conn->insert('users', [
                'id' => $id, 'username' => strtolower($name) . '-sw',
                'email' => strtolower($name) . '@example.test', 'password' => 'x', 'role' => 'user',
                'is_superuser' => 0, 'active' => 1, 'first_name' => $name, 'last_name' => 'Swimmer',
                'date_of_birth' => '1990-01-01',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testARefundWithoutARebateIsFlagged(): void
    {
        // Charged 300, paid 300, refunded 300 — and the price left at 300.
        $this->membership(self::REFUNDED, 'a1', 300.00);
        $this->payment(self::REFUNDED, 'a1', 'p1', 300.00, 'inbound');
        $this->payment(self::REFUNDED, 'a1', 'p2', 300.00, 'outbound');

        $warning = $this->warningKeyed('refunded-without-rebate');

        $this->assertNotNull($warning, 'A registration refunded in full with its price untouched '
            . 'still says the swimmer owes 300, and nothing else on the season says otherwise.');
        $this->assertSame(1, $warning['count']);
        $this->assertSame(['Refunded Swimmer'], $warning['names']);
        $this->assertSame(SeasonWarnings::PROBLEM, $warning['severity']);
        $this->assertNotEmpty($warning['action'], 'A warning without an action is a complaint.');
    }

    public function testARefundThatWasRebatedIsNotFlagged(): void
    {
        // Same money out, but the price was brought down to match, which is the correct fix.
        $this->membership(self::REBATED, 'b1', 0.00);
        $this->payment(self::REBATED, 'b1', 'q1', 300.00, 'inbound');
        $this->payment(self::REBATED, 'b1', 'q2', 300.00, 'outbound');

        $this->assertNull(
            $this->warningKeyed('refunded-without-rebate'),
            'Flagging a refund that was properly rebated turns the warning into noise.',
        );
    }

    public function testAnOrdinaryPaidUpRegistrationRaisesNothing(): void
    {
        $this->membership(self::SETTLED, 'c1', 300.00);
        $this->payment(self::SETTLED, 'c1', 'r1', 300.00, 'inbound');

        $this->assertNull($this->warningKeyed('refunded-without-rebate'));
        $this->assertNull($this->warningKeyed('paid-without-payment'));
    }

    public function testWithoutAGoverningBodyYearThereIsNothingToFile(): void
    {
        $this->membership(self::SETTLED, 'c1', 300.00);
        $this->payment(self::SETTLED, 'c1', 'r1', 300.00, 'inbound');

        // The season names no governing-body year, so "register them" is not an action anybody
        // could take and must not be offered.
        $this->assertNull($this->warningKeyed('swimmers-to-file'));
        $this->assertNull($this->warningKeyed('coaches-to-file'));
    }

    public function testTheProblemIsAttachedToTheRegistrationItIsAbout(): void
    {
        $this->membership(self::REFUNDED, 'd1', 300.00);
        $this->payment(self::REFUNDED, 'd1', 's1', 300.00, 'inbound');
        $this->payment(self::REFUNDED, 'd1', 's2', 120.00, 'outbound');
        $this->membership(self::SETTLED, 'd2', 300.00);
        $this->payment(self::SETTLED, 'd2', 's3', 300.00, 'inbound');

        $season = TableRegistry::getTableLocator()->get('Seasons')->get(self::SEASON);
        $byMembership = $this->warnings->forMemberships(
            $season,
            $season->club_governing_body_year_id,
        );

        // The overview counts; this says which one, or the reader is left comparing two screens
        // by hand to find the name the warning meant.
        $this->assertArrayHasKey('sw-d1', $byMembership);
        // Two findings on one registration: the refund never became a rebate, which also leaves it
        // ticked as paid while holding less than it is charged. Both belong on the same row.
        $this->assertSame(
            ['refunded-without-rebate', 'paid-without-payment'],
            array_column($byMembership['sw-d1'], 'key'),
        );
        $this->assertArrayNotHasKey(
            'sw-d2',
            $byMembership,
            'A registration that paid what it owes must carry no flag.',
        );
    }

    public function testAClubNotYetRegisteredForTheYearIsAProblem(): void
    {
        $this->governingBodyYear(registeredOn: null);

        $warning = $this->warningKeyed('club-not-registered');

        $this->assertNotNull($warning);
        $this->assertSame(SeasonWarnings::PROBLEM, $warning['severity']);
        $this->assertSame(1, $warning['count']);
        $this->assertStringContainsString('2026-27', $warning['detail']);
        $this->assertNull($this->warningKeyed('club-not-registered', registered: true));
    }

    public function testFiledButNotPaidNamesTheBodyAndTheShortfall(): void
    {
        $this->governingBodyYear();
        // Charged 300, paid 100, filed: 200 short.
        $this->membership(self::REFUNDED, 'e1', 300.00);
        $this->payment(self::REFUNDED, 'e1', 't1', 100.00, 'inbound');
        $this->filed(self::REFUNDED);
        // Charged 300, paid 300, filed: nothing owed.
        $this->membership(self::SETTLED, 'e2', 300.00);
        $this->payment(self::SETTLED, 'e2', 't2', 300.00, 'inbound');
        $this->filed(self::SETTLED);

        $warning = $this->warningKeyed('filed-but-not-paid');

        $this->assertNotNull($warning);
        $this->assertSame('Registered with Swim Test Body before payment arrived', $warning['title']);
        $this->assertSame(1, $warning['count']);
        $this->assertSame(['Refunded Swimmer'], $warning['names']);
        $this->assertStringContainsString('$200.00', $warning['detail']);
        $this->assertSame(['sw-e1'], $warning['ids']);
    }

    public function testPaidUpSwimmersAreSplitByWhetherTheFormCanBeFilled(): void
    {
        $this->governingBodyYear();
        // Paid, complete.
        $this->membership(self::SETTLED, 'f1', 300.00);
        $this->payment(self::SETTLED, 'f1', 'u1', 300.00, 'inbound');
        ConnectionManager::get('test')->update('users', ['location_id' => 1], ['id' => self::SETTLED]);
        // Paid, no address.
        $this->membership(self::REBATED, 'f2', 300.00);
        $this->payment(self::REBATED, 'f2', 'u2', 300.00, 'inbound');
        // Not paid: on neither list.
        $this->membership(self::REFUNDED, 'f3', 300.00);
        // Paid and already filed: on neither list.
        $this->membership(self::COACH, 'f4', 0.00);
        $this->filed(self::COACH);

        $ready = $this->warningKeyed('swimmers-to-file');
        $missing = $this->warningKeyed('missing-details');

        $this->assertSame(['Settled Swimmer'], $ready['names']);
        $this->assertSame(['sw-f1'], $ready['ids']);
        $this->assertSame(SeasonWarnings::TASK, $ready['severity']);
        $this->assertSame(['Rebated Swimmer'], $missing['names']);
        $this->assertSame(['sw-f2'], $missing['ids']);
        $this->assertSame(SeasonWarnings::PROBLEM, $missing['severity']);
    }

    public function testCoachesNotYetFiledAreListed(): void
    {
        $this->governingBodyYear();
        $conn = ConnectionManager::get('test');
        $conn->insert('club_coaches', ['id' => 9401, 'user_id' => self::COACH, 'season_id' => self::SEASON]);
        $conn->insert('club_coaches', ['id' => 9402, 'user_id' => self::FILED_COACH, 'season_id' => self::SEASON]);
        $this->filed(self::FILED_COACH);

        $warning = $this->warningKeyed('coaches-to-file');

        $this->assertSame(1, $warning['count']);
        $this->assertSame(['Coach Swimmer'], $warning['names']);
        $this->assertSame([], $warning['ids']);
    }

    public function testPracticesStillToComeWithNoCoachAreCounted(): void
    {
        $today = TableRegistry::getTableLocator()->get('SiteSettings')->now();
        $this->practice(9401, $today->modify('+1 day'));
        $this->practice(9402, $today->modify('+2 days'));
        // Past, cancelled, or coached: none of them is waiting on anybody.
        $this->practice(9403, $today->modify('-2 days'));
        $this->practice(9404, $today->modify('+3 days'), cancelled: true);
        $this->practice(9405, $today->modify('+4 days'));
        ConnectionManager::get('test')->insert('club_coaches', [
            'id' => 9401, 'user_id' => self::COACH, 'season_id' => self::SEASON,
        ]);
        ConnectionManager::get('test')->insert('club_coaches_season_practices', [
            'club_coach_id' => 9401, 'season_practice_id' => 9405,
        ]);

        $warning = $this->warningKeyed('practices-without-coach');

        $this->assertSame(2, $warning['count']);
        $this->assertSame(SeasonWarnings::TASK, $warning['severity']);
    }

    /**
     * Bug 8 of the raw SQL audit: "still to come" was measured against CURDATE(), the database
     * server's date, which is UTC -- not the club's. For hours every evening (or morning, east of
     * Greenwich) the two disagree about which day it is.
     */
    public function testStillToComeIsMeasuredOnTheClubsCalendar(): void
    {
        $conn = ConnectionManager::get('test');
        $dbToday = (string)$conn->execute('SELECT CURDATE() AS d')->fetch('assoc')['d'];
        // A zone whose date differs from the database's right now, whatever the hour.
        foreach (['Pacific/Kiritimati', 'Etc/GMT+12'] as $zone) {
            $clubToday = (new DateTimeImmutable('now', new DateTimeZone($zone)))->format('Y-m-d');
            if ($clubToday !== $dbToday) {
                break;
            }
        }
        $conn->insert('site_settings', ['setting_key' => 'timezone', 'setting_value' => $zone]);
        $clubDay = new DateTimeImmutable($clubToday);

        // Today for the club, so still to come; and yesterday for the club, so past.
        $this->practice(9401, $clubDay);
        $this->practice(9402, $clubDay->modify('-1 day'));

        $this->assertSame(1, $this->warningKeyed('practices-without-coach')['count'] ?? 0);
    }

    /** @return array<string, mixed>|null */
    private function warningKeyed(string $key, bool $registered = false): ?array
    {
        $season = TableRegistry::getTableLocator()->get('Seasons')->get(self::SEASON);
        if ($registered) {
            ConnectionManager::get('test')->update(
                'club_governing_body_years',
                ['club_registered_on' => '2026-09-01'],
                ['id' => self::YEAR],
            );
        }
        foreach ($this->warnings->forSeason($season, $season->club_governing_body_year_id) as $w) {
            if ($w['key'] === $key) {
                return $w;
            }
        }

        return null;
    }

    private function membership(string $userId, string $suffix, float $cost): void
    {
        ConnectionManager::get('test')->insert('season_memberships', [
            'id' => 'sw-' . $suffix, 'user_id' => $userId, 'season_id' => self::SEASON,
            'total_cost' => $cost, 'is_cancelled' => 0, 'is_paid' => 1,
        ]);
    }

    private function payment(
        string $userId,
        string $membershipSuffix,
        string $suffix,
        float $amount,
        string $direction,
    ): void {
        $conn = ConnectionManager::get('test');
        $conn->insert('payments', [
            'id' => 'sw-' . $suffix, 'payment_type_id' => 94, 'user_id' => $userId,
            'direction' => $direction, 'amount' => $amount, 'fee' => 0,
            'provider' => 'test', 'provider_transaction_id' => 'test', 'status' => 'succeeded',
            'created' => '2026-09-05 12:00:00',
        ]);
        $conn->insert('payment_items', [
            'payment_id' => 'sw-' . $suffix, 'model' => 'SeasonMemberships',
            'foreign_key' => 'sw-' . $membershipSuffix, 'amount' => $amount,
        ]);
    }

    private function governingBodyYear(?string $registeredOn = '2026-09-01'): void
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('club_governing_bodies', ['id' => self::BODY]);
        $conn->insert('content_translations', [
            'model' => 'ClubGoverningBodies', 'foreign_key' => self::BODY, 'field' => 'name',
            'locale' => 'en', 'content' => 'Swim Test Body',
        ]);
        $conn->insert('club_governing_body_years', [
            'id' => self::YEAR, 'club_governing_body_id' => self::BODY, 'year_label' => '2026-27',
            'start_date' => '2026-09-01', 'end_date' => '2027-08-31', 'club_registered_on' => $registeredOn,
        ]);
        $conn->update('seasons', ['club_governing_body_year_id' => self::YEAR], ['id' => self::SEASON]);
    }

    private function filed(string $userId): void
    {
        ConnectionManager::get('test')->insert('club_governing_body_registrations', [
            'user_id' => $userId, 'club_governing_body_year_id' => self::YEAR, 'registered_on' => '2026-09-10',
        ]);
    }

    private function practice(int $id, DateTimeImmutable $day, bool $cancelled = false): void
    {
        ConnectionManager::get('test')->insert('season_practices', [
            'id' => $id, 'season_id' => self::SEASON, 'place_id' => self::PLACE,
            'date' => $day->format('Y-m-d'), 'start_time' => '07:00:00', 'end_time' => '08:00:00',
            'is_cancelled' => (int)$cancelled, 'is_not_regular_datetime' => 0,
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM club_coaches_season_practices WHERE club_coach_id IN (9401, 9402)');
        $conn->execute('DELETE FROM club_coaches WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM season_practices WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM places WHERE id = ' . self::PLACE);
        $conn->execute('DELETE FROM club_governing_body_registrations WHERE club_governing_body_year_id = ' . self::YEAR);
        $conn->execute(
            "DELETE FROM site_settings WHERE setting_key = 'timezone' "
            . "AND setting_value IN ('Pacific/Kiritimati', 'Etc/GMT+12')",
        );
        $conn->execute("DELETE FROM payment_items WHERE payment_id LIKE 'sw-%'");
        $conn->execute("DELETE FROM payments WHERE id LIKE 'sw-%'");
        $conn->execute('DELETE FROM payment_types WHERE id = 94');
        $conn->execute('DELETE FROM season_memberships WHERE season_id = ' . self::SEASON);
        $conn->execute("DELETE FROM users WHERE id LIKE '9b401000-%'");
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute('DELETE FROM club_governing_body_years WHERE id = ' . self::YEAR);
        $conn->execute(
            "DELETE FROM content_translations WHERE model = 'ClubGoverningBodies' AND foreign_key = " . self::BODY,
        );
        $conn->execute('DELETE FROM club_governing_bodies WHERE id = ' . self::BODY);
    }
}
