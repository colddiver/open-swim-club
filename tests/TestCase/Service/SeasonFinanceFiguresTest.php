<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\SeasonFinanceService;
use App\Service\StoreCostingService;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;

/**
 * Every figure on a season's finances tab, worked out by hand for one small season.
 *
 * The smoke test only proves these screens do not return a 500, which is how a doubled pool rental
 * went unnoticed. So each figure here is asserted to the cent, against a ledger small enough to
 * check on paper:
 *
 *  - Season A runs January to June 2026, season B July to December. Both share one
 *    governing-body year, so the club's own registration belongs to A, the first of them.
 *  - P1: $300 by card, fee $9 -- a $200 membership (A) and a $100 store variant, which names no
 *    season and follows the membership. P2: $80, fee never recorded -- a store order and a group
 *    order, both A. P3: a $40 meet entry, fee $1.46, placed by its date. P5: $100 in June for a
 *    membership in B: the season named wins over the date. P6: $20 of P1's variant refunded.
 *  - Practices in February and March at two pools, one named in English and French, one named in
 *    French only; March's coaching already invoiced.
 */
class SeasonFinanceFiguresTest extends AppTestCase
{
    use FinanceFixtureTrait;

    private const A = 98771;
    private const B = 98772;
    private const YEAR = 98771;

    private const MEMBER = 'f9877000-0000-4000-8000-000000000001';
    private const COACH_1 = 'f9877000-0000-4000-8000-000000000002';
    private const COACH_2 = 'f9877000-0000-4000-8000-000000000003';

    private const M1 = 'f9877100-0000-4000-8000-000000000001';
    private const M2 = 'f9877100-0000-4000-8000-000000000002';
    private const M3 = 'f9877100-0000-4000-8000-000000000003';
    private const M5 = 'f9877100-0000-4000-8000-000000000005';
    private const M6 = 'f9877100-0000-4000-8000-000000000006';
    private const M7 = 'f9877100-0000-4000-8000-000000000007';

    private const STORE_ORDER = 'f9877200-0000-4000-8000-000000000001';
    private const GROUP_ORDER = 'f9877200-0000-4000-8000-000000000002';
    private const REGISTRATION = 'f9877300-0000-4000-8000-000000000001';

    private const P = 'f9877400-0000-4000-8000-00000000000';

    private SeasonFinanceService $finance;

    protected function setUp(): void
    {
        parent::setUp();
        $this->finance = new SeasonFinanceService();
        $this->wipe();
        $this->useClubTimezone();
        $this->useLocale('en');

        $conn = ConnectionManager::get('test');

        $conn->insert('club_governing_body_years', [
            'id' => self::YEAR, 'club_governing_body_id' => 98771, 'year_label' => '2026',
            'start_date' => '2026-01-01', 'end_date' => '2026-12-31',
        ]);
        $conn->insert('seasons', [
            'id' => self::A, 'start_date' => '2026-01-01', 'end_date' => '2026-06-30',
            'club_governing_body_year_id' => self::YEAR,
        ]);
        $conn->insert('seasons', [
            'id' => self::B, 'start_date' => '2026-07-01', 'end_date' => '2026-12-31',
            'club_governing_body_year_id' => self::YEAR,
        ]);

        foreach ([[self::COACH_1, 'Ingrid', 'Solberg'], [self::COACH_2, 'Neil', 'Corbin']] as [$id, $first, $last]) {
            $conn->insert('users', [
                'id' => $id, 'username' => 'fin-' . $id, 'password' => 'x',
                'first_name' => $first, 'last_name' => $last,
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }

        // ── governing-body fees ──────────────────────────────────────────────
        // Package 1 carries two governing-body fees (31 + 31) and a club fee that is not one;
        // package 2 carries one.
        foreach (
            [
                [98771, 'fin_gb_swimmer', 'swimmer', 1],
                [98772, 'fin_club_fee', 'swimmer', 0],
                [98773, 'fin_gb_coach', 'coach', 1],
                [98774, 'fin_gb_club', 'club', 1],
            ] as [$id, $code, $appliesTo, $gb]
        ) {
            $conn->insert('club_fee_types', [
                'id' => $id, 'code' => $code, 'applies_to' => $appliesTo, 'is_governing_body_fee' => $gb,
            ]);
        }
        foreach (
            [
                [98771, 98771, 31.00, null],
                [98772, 98771, 31.00, null],
                [98773, 98772, 100.00, null],
                [98774, 98773, 25.00, self::YEAR],
                [98775, 98774, 150.00, self::YEAR],
            ] as [$id, $type, $amount, $year]
        ) {
            $conn->insert('club_fee_schedules', [
                'id' => $id, 'club_fee_type_id' => $type, 'amount' => $amount,
                'club_governing_body_year_id' => $year,
            ]);
        }
        foreach ([[98771, self::A], [98772, self::A], [98773, self::B]] as [$id, $season]) {
            $conn->insert('season_membership_packages', [
                'id' => $id, 'season_id' => $season,
                'available_start_date' => '2026-01-01', 'available_end_date' => '2026-12-31',
            ]);
        }
        foreach ([[98771, 98771], [98771, 98772], [98771, 98773], [98772, 98771]] as [$package, $schedule]) {
            $conn->insert('season_membership_package_fees', [
                'season_membership_package_id' => $package, 'club_fee_schedule_id' => $schedule,
            ]);
        }

        // ── memberships ──────────────────────────────────────────────────────
        foreach (
            [
                // id, season, package, total, paid, filed, cancelled
                [self::M1, self::A, 98771, 250.00, 1, 1, 0],
                [self::M2, self::A, 98771, 100.00, 1, 1, 0],
                [self::M3, self::A, 98771, 400.00, 1, 0, 1],
                [self::M6, self::A, 98772, 90.00, 0, 1, 0],
                [self::M7, self::A, 98772, 90.00, 0, 0, 0],
                [self::M5, self::B, 98773, 100.00, 1, 0, 0],
            ] as [$id, $season, $package, $total, $paid, $filed, $cancelled]
        ) {
            $conn->insert('season_memberships', [
                'id' => $id, 'user_id' => self::MEMBER, 'season_id' => $season,
                'season_membership_package_id' => $package, 'total_cost' => $total,
                'is_paid' => $paid, 'is_registered_with_governing_body' => $filed,
                'is_cancelled' => $cancelled,
            ]);
        }

        // ── coaches ──────────────────────────────────────────────────────────
        $conn->insert('club_coaches', [
            'id' => 98771, 'user_id' => self::COACH_1, 'season_id' => self::A, 'fee' => 45.00, 'fee_type' => 'per_practice',
        ]);
        $conn->insert('club_coaches', [
            'id' => 98772, 'user_id' => self::COACH_2, 'season_id' => self::A, 'fee' => 30.50, 'fee_type' => 'hourly',
        ]);
        $conn->insert('club_governing_body_registrations', [
            'id' => 98771, 'user_id' => self::COACH_1, 'club_governing_body_year_id' => self::YEAR,
            'registered_on' => '2026-01-15',
        ]);

        // ── store and meets ──────────────────────────────────────────────────
        $conn->insert('store_orders', ['id' => self::STORE_ORDER, 'season_id' => self::A]);
        $conn->insert('store_group_orders', [
            'id' => self::GROUP_ORDER, 'season_id' => self::A, 'deadline' => '2026-02-01 12:00:00',
            'store_order_status_id' => 1,
        ]);
        $conn->insert('meets', ['id' => 98771, 'start_datetime' => '2026-03-10 09:00:00', 'per_swimmer_fee' => 5.00]);
        $conn->insert('meets', ['id' => 98772, 'start_datetime' => '2026-08-01 09:00:00', 'per_swimmer_fee' => 7.00]);
        foreach (['1' => 98771, '2' => 98771, '3' => 98772] as $n => $meet) {
            $conn->insert('meet_swimmers', [
                'id' => 'f9877500-0000-4000-8000-00000000000' . $n, 'meet_id' => $meet,
                'first_name' => 'Swimmer', 'last_name' => $n,
            ]);
        }
        foreach (
            [
                [self::REGISTRATION, '1', 'registered'],
                ['f9877300-0000-4000-8000-000000000002', '2', ''],
                ['f9877300-0000-4000-8000-000000000003', '2', 'cancelled'],
                ['f9877300-0000-4000-8000-000000000004', '3', 'registered'],
            ] as [$id, $swimmer, $status]
        ) {
            $conn->insert('meet_swimmer_registrations', [
                'id' => $id, 'meet_swimmer_id' => 'f9877500-0000-4000-8000-00000000000' . $swimmer,
                'registration_status' => $status,
            ]);
        }

        // ── expenses and revenues ────────────────────────────────────────────
        $conn->insert('club_expense_types', ['id' => 98771, 'code' => 'coaching_fees']);
        $conn->insert('club_expense_types', ['id' => 98772, 'code' => 'pool_rental']);
        foreach (
            [
                // model, foreign key, type, amount, date, covers from, covers to
                ['Meets', '98771', 98773, 120.00, '2026-03-10', null, null],
                ['Meets', '98772', 98773, 999.00, '2026-08-01', null, null],
                ['Store', 'po-1', 98773, 75.50, '2026-05-01', null, null],
                ['Store', 'po-2', 98773, 10.00, '2026-07-02', null, null],
                ['Seasons', (string)self::A, 98771, 60.00, '2026-04-02', '2026-03-01', '2026-03-31'],
            ] as $i => [$model, $key, $type, $amount, $date, $from, $to]
        ) {
            $conn->insert('club_expenses', [
                'id' => 98771 + $i, 'model' => $model, 'foreign_key' => $key, 'club_expense_type_id' => $type,
                'amount' => $amount, 'date' => $date, 'covers_from' => $from, 'covers_to' => $to,
            ]);
        }
        $conn->insert('club_revenues', [
            'id' => 98771, 'model' => 'Meets', 'foreign_key' => '98771', 'club_revenue_type_id' => 1,
            'amount' => 40.00, 'date' => '2026-03-10',
        ]);

        // ── practices ────────────────────────────────────────────────────────
        $conn->insert('places', ['id' => 98771, 'hourly_rental_rate' => 80.00]);
        $conn->insert('places', ['id' => 98772, 'hourly_rental_rate' => null]);
        $conn->insert('places', ['id' => 98773, 'hourly_rental_rate' => 60.00]);
        foreach (
            [
                [98771, 'en', 'Lakeside Pool'],
                [98771, 'fr', 'Piscine Lakeside'],
                [98772, 'en', 'School Gym'],
                [98773, 'fr', 'Piscine du Vieux-Moulin'],
            ] as [$place, $locale, $name]
        ) {
            $conn->insert('content_translations', [
                'locale' => $locale, 'model' => 'Places', 'foreign_key' => $place, 'field' => 'name', 'content' => $name,
            ]);
        }
        foreach (
            [
                // id, date, start, end, place, cancelled
                [98771, '2026-02-03', '18:00:00', '19:30:00', 98771, 0],
                [98772, '2026-02-10', '18:00:00', '19:30:00', 98771, 0],
                [98773, '2026-02-17', '18:00:00', '19:00:00', 98771, 0],
                [98774, '2026-02-24', '18:00:00', '19:00:00', 98771, 0],
                [98775, '2026-02-26', '18:00:00', '19:15:00', 98772, 0],
                [98776, '2026-03-03', '18:00:00', '19:00:00', 98771, 0],
                [98777, '2026-03-05', '18:00:00', '19:00:00', 98773, 0],
                [98778, '2026-03-10', '18:00:00', '19:00:00', 98771, 1],
            ] as [$id, $date, $start, $end, $place, $cancelled]
        ) {
            $conn->insert('season_practices', [
                'id' => $id, 'season_id' => self::A, 'date' => $date, 'start_time' => $start,
                'end_time' => $end, 'place_id' => $place, 'is_cancelled' => $cancelled,
            ]);
        }
        foreach (
            [
                // practice, coach, agreed fee, paid
                [98771, 98771, null, 0],
                [98772, 98772, null, 0],
                [98773, 98771, 50.00, 0],
                [98774, 98771, null, 1],
                [98776, 98771, null, 0],
                [98777, 98772, null, 0],
                [98778, 98771, null, 0],
            ] as [$practice, $coach, $fee, $paid]
        ) {
            $conn->insert('club_coaches_season_practices', [
                'season_practice_id' => $practice, 'club_coach_id' => $coach, 'coach_fee' => $fee, 'is_paid' => $paid,
            ]);
        }

        // ── the ledger ───────────────────────────────────────────────────────
        $this->payment(self::P . '1', 'inbound', 300.00, 9.00, '2026-02-01 15:00:00');
        $this->item(self::P . '1', 'SeasonMemberships', self::M1, 200.00);
        $this->item(self::P . '1', 'StoreProductVariants', '501', 100.00);

        $this->payment(self::P . '2', 'inbound', 80.00, null, '2026-03-01 15:00:00');
        $this->item(self::P . '2', 'StoreOrders', self::STORE_ORDER, 50.00);
        $this->item(self::P . '2', 'StoreGroupOrders', self::GROUP_ORDER, 30.00);

        $this->payment(self::P . '3', 'inbound', 40.00, 1.46, '2026-04-10 15:00:00');
        $this->item(self::P . '3', 'MeetSwimmerRegistrations', self::REGISTRATION, 40.00);

        $this->payment(self::P . '5', 'inbound', 100.00, 3.20, '2026-06-15 15:00:00');
        $this->item(self::P . '5', 'SeasonMemberships', self::M5, 100.00);

        $this->payment(self::P . '6', 'outbound', 20.00, null, '2026-03-05 15:00:00', [
            'refunded_payment_id' => self::P . '1',
        ]);
        $this->item(self::P . '6', 'StoreProductVariants', '501', 20.00);

        // Not succeeded, so in no figure at all.
        $this->payment(self::P . '7', 'inbound', 500.00, 15.00, '2026-02-01 15:00:00', ['status' => 'failed']);
        $this->item(self::P . '7', 'SeasonMemberships', self::M6, 500.00);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        $this->forgetClubTimezone();
        $this->restoreLocale();
        parent::tearDown();
    }

    public function testProcessorFeesAreSharedAcrossAPaymentsItems(): void
    {
        $this->assertSame([
            'memberships' => 6.0,
            'store' => 3.0,
            'meets' => 1.46,
            'total' => 10.46,
            'uncosted_count' => 1,
            'uncosted_amount' => 80.0,
        ], $this->finance->processorFees(self::A));

        $this->assertSame([
            'memberships' => 3.2,
            'store' => 0.0,
            'meets' => 0.0,
            'total' => 3.2,
            'uncosted_count' => 0,
            'uncosted_amount' => 0.0,
        ], $this->finance->processorFees(self::B), 'A membership names its season even when paid in another.');
    }

    public function testStoreRevenueCountsEveryShapeOfStorePurchase(): void
    {
        $this->assertSame(160.0, $this->finance->netReceived(self::A)['store']);
        $this->assertSame(0.0, $this->finance->netReceived(self::B)['store']);
    }

    public function testNetReceivedAndRefunds(): void
    {
        $this->assertSame([
            'memberships' => 200.0,
            'store' => 160.0,
            'meets' => 40.0,
            'received' => 380.0,
            'refunded' => 20.0,
        ], $this->finance->netReceived(self::A));
        $this->assertSame(20.0, $this->finance->refunds(self::A));
        $this->assertSame(100.0, $this->finance->netReceived(self::B)['memberships']);
    }

    public function testPaidButUnrecorded(): void
    {
        $this->assertSame(['count' => 2, 'amount' => 150.0], $this->finance->paidButUnrecorded(self::A));
        $this->assertEqualsCanonicalizing([self::M1, self::M2], $this->finance->paidButUnrecordedIds(self::A));
        $this->assertSame(['count' => 0, 'amount' => 0.0], $this->finance->paidButUnrecorded(self::B));
        $this->assertSame([], $this->finance->paidButUnrecordedIds(self::B));
    }

    public function testGoverningBodyCosts(): void
    {
        $this->assertSame([
            'season' => 155.0,
            'season_swimmers' => 3,
            'season_rate' => null,
            'meets' => 10.0,
            'meet_swimmers' => 2,
            'meet_rate' => 5.0,
            'coaches' => 25.0,
            'coach_count' => 1,
            'coach_rate' => 25.0,
            'club' => 0.0,
            'club_year' => null,
            'body_name' => null,
            'total' => 190.0,
        ], $this->finance->governingBodyCosts(self::A));
    }

    public function testProjectedGoverningBodyCosts(): void
    {
        $this->assertSame([
            'swimmers' => ['count' => 1, 'rate' => 31.0, 'total' => 31.0],
            'coaches' => ['count' => 1, 'rate' => 25.0, 'total' => 25.0],
            'club' => ['total' => 150.0, 'year' => '2026'],
            'body' => null,
            'total' => 206.0,
        ], $this->finance->projectedGoverningBodyCosts(self::A));
    }

    public function testTheClubsOwnRegistrationIsBookedOnceTheFirstSeasonOnTheYear(): void
    {
        ConnectionManager::get('test')->update(
            'club_governing_body_years',
            ['club_registered_on' => '2026-01-10'],
            ['id' => self::YEAR],
        );

        $a = $this->finance->governingBodyCosts(self::A);
        $this->assertSame([150.0, '2026', 340.0], [$a['club'], $a['club_year'], $a['total']]);
        $this->assertSame(0.0, $this->finance->governingBodyCosts(self::B)['club']);
        $this->assertSame(
            ['total' => 0.0, 'year' => null],
            $this->finance->projectedGoverningBodyCosts(self::A)['club'],
        );
    }

    public function testMeetTotalsAndStoreCosts(): void
    {
        $this->assertSame(['expenses' => 120.0, 'revenues' => 40.0, 'meets' => 1], $this->finance->meetTotals(self::A));
        $this->assertSame(['expenses' => 75.5, 'revenues' => 0.0, 'orders' => 1], $this->finance->storeCosts(self::A));
        $this->assertSame(['expenses' => 10.0, 'revenues' => 0.0, 'orders' => 1], $this->finance->storeCosts(self::B));
    }

    public function testProjectedCoaching(): void
    {
        $projected = $this->finance->projectedCosts(self::A);

        $this->assertSame(['2026-02', '2026-03'], array_column($projected['months'], 'month'));
        [$february, $march] = $projected['months'];

        // 45 for Ingrid's practice, 50 agreed for her next, Neil's 1.5 hours at 30.50, and the
        // unassigned 1¼ hours at the season's average for that length: (45 + 1.25 × 30.50) / 2.
        $this->assertSame(182.31, $february['coaching']);
        $this->assertSame(41.56, $february['estimated']);
        $this->assertSame(4, $february['coaching_practices']);
        $this->assertEqualsCanonicalizing([
            ['who' => 'Ingrid Solberg', 'practices' => 2, 'total' => 95.0, 'rate' => null],
            ['who' => 'Neil Corbin', 'practices' => 1, 'total' => 45.75, 'rate' => 45.75],
            ['who' => null, 'practices' => 1, 'total' => 41.56, 'rate' => 41.56],
        ], $february['coaching_groups']);

        // March's coaching is invoiced: the recorded expense takes the projection's place.
        $this->assertSame(0.0, $march['coaching']);
        $this->assertSame([], $march['coaching_groups']);
        $this->assertSame(182.31, $projected['coaching']);
    }

    /**
     * Bug: the place-name join had no locale condition, so every practice at a pool named in two
     * languages came back twice -- once per name -- and the pool's rental was projected double.
     */
    public function testProjectedPoolRentalCountsEachPracticeOnce(): void
    {
        $projected = $this->finance->projectedCosts(self::A);
        [$february, $march] = $projected['months'];

        // 1.5 h + 1.5 h + 1 h + 1 h at $80. The gym has no rate and costs nothing.
        $this->assertSame(400.0, $february['pool']);
        $this->assertSame(4, $february['pool_practices']);
        $this->assertSame([
            ['who' => 'Lakeside Pool', 'practices' => 4, 'total' => 400.0, 'rate' => 80.0],
        ], $february['pool_groups']);

        // A pool named only in French is still named, rather than left blank.
        $this->assertSame(140.0, $march['pool']);
        $this->assertEqualsCanonicalizing([
            ['who' => 'Lakeside Pool', 'practices' => 1, 'total' => 80.0, 'rate' => 80.0],
            ['who' => 'Piscine du Vieux-Moulin', 'practices' => 1, 'total' => 60.0, 'rate' => 60.0],
        ], $march['pool_groups']);

        $this->assertSame(540.0, $projected['pool']);
        $this->assertSame(722.31, $projected['total']);

        $this->useLocale('fr');
        $this->assertSame(
            'Piscine Lakeside',
            $this->finance->projectedCosts(self::A)['months'][0]['pool_groups'][0]['who'],
        );
    }

    /**
     * Bug: a payment was placed in a season by DATE(created), and `created` is UTC. A store sale
     * at 23:30 on the last evening of season A is 02:30 the next morning in UTC, so it was filed
     * under season B -- revenue and fee both.
     */
    public function testAnEveningPaymentOnASeasonsLastDayStaysInThatSeason(): void
    {
        // 2026-06-30 23:30 in Halifax (UTC-3 in summer).
        $this->payment(self::P . '8', 'inbound', 25.00, 1.00, '2026-07-01 02:30:00');
        $this->item(self::P . '8', 'StoreProductVariants', '502', 25.00);
        // And 00:30 on B's first morning, which is the 1st in Halifax as well as in UTC.
        $this->payment(self::P . '9', 'inbound', 10.00, 0.50, '2026-07-01 03:30:00');
        $this->item(self::P . '9', 'StoreProductVariants', '503', 10.00);

        $this->assertSame(185.0, $this->finance->netReceived(self::A)['store']);
        $this->assertSame(4.0, $this->finance->processorFees(self::A)['store']);
        $this->assertSame(10.0, $this->finance->netReceived(self::B)['store']);
        $this->assertSame(0.5, $this->finance->processorFees(self::B)['store']);
    }

    /**
     * Bug: where two seasons overlap, a restock and a meet counted in both, and a payment in whichever
     * had been created first. Every other screen gives the day to the season that started last.
     */
    public function testADayTwoSeasonsShareBelongsToOne(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('seasons', ['id' => 98773, 'start_date' => '2026-06-01', 'end_date' => '2026-06-30']);
        $conn->insert('club_expenses', [
            'id' => 98779, 'model' => 'Store', 'foreign_key' => 'po-9', 'club_expense_type_id' => 98773,
            'amount' => 33.00, 'date' => '2026-06-30',
        ]);
        $conn->insert('meets', ['id' => 98779, 'start_datetime' => '2026-06-30 19:00:00']);
        $this->payment(self::P . '8', 'inbound', 25.00, 1.00, '2026-06-20 15:00:00');
        $this->item(self::P . '8', 'StoreProductVariants', '502', 25.00);
        $of = fn(int $season): array => [
            $this->finance->storeCosts($season)['expenses'],
            $this->finance->meetTotals($season)['meets'],
            $this->finance->netReceived($season)['store'],
        ];
        $this->assertSame([33.0, 1, 25.0], $of(98773));
        $this->assertSame([75.5, 1, 160.0], $of(self::A));
    }

    /** Bug: what the store took in by hand was in the store's own figures, and in no season's. */
    public function testWhatTheStoreTookInByHandIsTheSeasons(): void
    {
        $before = $this->finance->summary(self::A);
        ConnectionManager::get('test')->insert('club_revenues', [
            'id' => 98779, 'model' => 'Store', 'foreign_key' => null, 'club_revenue_type_id' => 1,
            'amount' => 15.00, 'date' => '2026-05-20',
        ]);
        $after = $this->finance->summary(self::A);

        foreach (['revenueGross', 'revenueActual', 'revenueProjected', 'surplusActual', 'surplusProjected'] as $figure) {
            $this->assertSame(15.0, round($after[$figure] - $before[$figure], 2), $figure);
        }
    }

    /**
     * Bug: the store's page took the payments dated within the season, and the season's page those that
     * belong to it: two figures for the same thing.
     */
    public function testTheStoresPageAndTheSeasonsSayTheSame(): void
    {
        // Paid in July for an order of season A.
        $this->payment(self::P . '8', 'inbound', 25.00, 1.00, '2026-07-10 15:00:00');
        $this->item(self::P . '8', 'StoreOrders', self::STORE_ORDER, 25.00);
        $season = $this->finance->summary(self::A);
        $store = (new StoreCostingService())->totals(self::A);

        $this->assertSame($season['revenueStore'], $store['sales']);
        $this->assertSame($season['processorFees']['store'], $store['fees']);
        $this->assertSame($season['storeCosts']['expenses'], $store['expenses']);
    }

    /**
     * Bug: payments were joined to a membership's items only when they had succeeded, but every
     * item was then summed -- so a line whose payment failed still counted as money received,
     * and a membership whose only card payment failed was hidden from the list.
     */
    public function testAFailedPaymentDoesNotCountAsPaid(): void
    {
        $member = 'f9877100-0000-4000-8000-000000000008';
        ConnectionManager::get('test')->insert('season_memberships', [
            'id' => $member, 'user_id' => self::MEMBER, 'season_id' => self::A,
            'total_cost' => 60.00, 'is_paid' => 1, 'is_cancelled' => 0,
        ]);
        $this->payment(self::P . '8', 'inbound', 60.00, null, '2026-02-01 15:00:00', ['status' => 'failed']);
        $this->item(self::P . '8', 'SeasonMemberships', $member, 60.00);

        $this->assertSame(['count' => 3, 'amount' => 210.0], $this->finance->paidButUnrecorded(self::A));
        $this->assertEqualsCanonicalizing(
            [self::M1, self::M2, $member],
            $this->finance->paidButUnrecordedIds(self::A),
        );
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $this->wipePayments('f9877400-');
        $conn->execute("DELETE FROM content_translations WHERE model = 'Places' AND foreign_key BETWEEN 98771 AND 98779");
        $conn->execute('DELETE FROM club_coaches_season_practices WHERE season_practice_id BETWEEN 98771 AND 98779');
        $conn->execute('DELETE FROM season_practices WHERE id BETWEEN 98771 AND 98779');
        $conn->execute('DELETE FROM places WHERE id BETWEEN 98771 AND 98779');
        $conn->execute('DELETE FROM club_expenses WHERE id BETWEEN 98771 AND 98779');
        $conn->execute('DELETE FROM club_expense_types WHERE id BETWEEN 98771 AND 98779');
        $conn->execute('DELETE FROM club_revenues WHERE id BETWEEN 98771 AND 98779');
        $conn->execute("DELETE FROM meet_swimmer_registrations WHERE id LIKE 'f9877300-%'");
        $conn->execute("DELETE FROM meet_swimmers WHERE id LIKE 'f9877500-%'");
        $conn->execute('DELETE FROM meets WHERE id BETWEEN 98771 AND 98779');
        $conn->execute("DELETE FROM store_orders WHERE id LIKE 'f9877200-%'");
        $conn->execute("DELETE FROM store_group_orders WHERE id LIKE 'f9877200-%'");
        $conn->execute('DELETE FROM club_governing_body_registrations WHERE id BETWEEN 98771 AND 98779');
        $conn->execute('DELETE FROM club_coaches WHERE id BETWEEN 98771 AND 98779');
        $conn->execute("DELETE FROM season_memberships WHERE id LIKE 'f9877100-%'");
        $conn->execute('DELETE FROM season_membership_package_fees WHERE season_membership_package_id BETWEEN 98771 AND 98779');
        $conn->execute('DELETE FROM season_membership_packages WHERE id BETWEEN 98771 AND 98779');
        $conn->execute('DELETE FROM club_fee_schedules WHERE id BETWEEN 98771 AND 98779');
        $conn->execute('DELETE FROM club_fee_types WHERE id BETWEEN 98771 AND 98779');
        $conn->execute("DELETE FROM users WHERE id LIKE 'f9877000-%'");
        $conn->execute('DELETE FROM seasons WHERE id BETWEEN 98771 AND 98779');
        $conn->execute('DELETE FROM club_governing_body_years WHERE id BETWEEN 98771 AND 98779');
    }
}
