<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Table\PaymentItemsTable;
use Cake\Database\Expression\FunctionExpression;
use Cake\Database\Expression\QueryExpression;
use Cake\Database\Expression\UnaryExpression;
use Cake\Database\ExpressionInterface;
use Cake\I18n\I18n;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\TableRegistry;
use Locale;

/**
 * What a season actually took in, after the processor's cut.
 *
 * The club is never paid the sticker price. Stripe keeps roughly 2.9% + 30¢ of
 * every card payment, and a season's books showed the gross -- so a $625
 * membership read as $625 of revenue when $606 reached the bank. Over a season
 * of card payments that is a real number the treasurer was never shown.
 *
 * The fee belongs to a payment, not to a season, so it has to be attributed.
 * A payment reaches a season through its payment_items: a membership names its
 * season, a store order names its season, a meet has only dates and is placed by
 * them. One payment can cover several of these at once (a membership and a
 * team jacket on the same card), so its fee is split across its items in
 * proportion to what each item cost.
 *
 * A fee of NULL means nobody ever asked Stripe -- see BackfillStripeFeesCommand.
 * Those are counted separately rather than treated as free, so a total that is
 * still incomplete can say so instead of quietly reading low.
 */
class SeasonFinanceService
{
    /**
     * The season's books as the Finances tab shows them: what came in, what went out, and what
     * is still expected. Shared by that tab and the assistant (season_finances), so the two can
     * never disagree.
     *
     * @return array<string, mixed> Keyed as the tab's view variables
     */
    public function summary(int $seasonId): array
    {
        $locator = TableRegistry::getTableLocator();
        $sum = function (string $alias) use ($locator, $seasonId): float {
            $table = $locator->get($alias);
            $query = $table->unhydratedFind('forOwner', model: 'Seasons', foreignKey: $seasonId);
            $row = $query->select(['s' => $query->func()->sum($table->aliasField('amount'))])->first();

            return (float)($row['s'] ?? 0);
        };
        $expenseTotal  = $sum('ClubExpenses');
        $revenueManual = $sum('ClubRevenues');

        // What the club expects to collect across the season. Driven by the price on each
        // membership, which is what a rebate restates -- comp somebody and the season stops
        // expecting their fee.
        $memberships = $locator->get('SeasonMemberships')->unhydratedFind();
        $row = $memberships
            ->select(['s' => $memberships->func()->sum('SeasonMemberships.total_cost')])
            ->where(['SeasonMemberships.season_id' => $seasonId, 'SeasonMemberships.is_cancelled' => false])
            ->first();
        $projectedMemberships = (float)($row['s'] ?? 0);

        // What the club charged is not what the club kept. Two things stand
        // between the two: money handed back, and the card processor's cut.
        $processorFees = $this->processorFees($seasonId);
        $refundsTotal  = $this->refunds($seasonId);
        // Owed to the governing body per swimmer, counted rather than entered.
        $govCosts      = $this->governingBodyCosts($seasonId);
        // Coaching and pool time the club can see coming but has not been
        // invoiced for; kept apart from the expenses it has actually recorded.
        $projected     = $this->projectedCosts($seasonId);
        // Fees the governing body will charge for everybody not filed yet.
        $projectedGov  = $this->projectedGoverningBodyCosts($seasonId);
        // Meets falling inside the season bring their own books with them.
        $meetTotals    = $this->meetTotals($seasonId);
        // Restocking the store is a cost of the season it falls in.
        $storeCosts    = $this->storeCosts($seasonId);

        /*
         * Revenue comes from the ledger: money in, less money back out, per source.
         *
         * It used to be inferred -- the price of every membership flagged paid, plus money the
         * store took in -- and then a separate refunds total was subtracted from the result. Two
         * adjustments for one event. Refunding a member in full removed the whole membership price
         * from revenue *and* subtracted the refund, so the season lost twice what it handed back,
         * and a partial refund was worse still: the price leaving revenue had nothing to do with
         * the amount returned, so $50 given back cost the books $780.
         *
         * Nothing is subtracted after this. The subtraction already happened, once, where the
         * money moved.
         */
        $fromLedger         = $this->netReceived($seasonId);
        $revenueMemberships = $fromLedger['memberships'];
        $revenueStore       = $fromLedger['store'];

        // Memberships the club calls paid but holds no payment for. While revenue was counted from
        // the paid flag this could not show up, because the flag was the revenue.
        $paidUnrecorded = $this->paidButUnrecorded($seasonId);

        // Before anything was handed back, for a screen that shows the subtraction rather than
        // only its result.
        $revenueGross     = round($revenueManual + $fromLedger['received'] + $meetTotals['revenues'], 2);
        $refundsCounted   = round($fromLedger['refunded'], 2);
        $revenueActual    = round($revenueGross - $refundsCounted, 2);
        $revenueProjected = round(
            $revenueManual + $projectedMemberships + $revenueStore + $meetTotals['revenues'],
            2,
        );

        // Fees are counted once, as an expense. The revenue figures stay gross of
        // them so the surplus cannot subtract the same money twice; `netReceived`
        // is the same arithmetic seen from the bank's side, for reading only.
        $feeTotal         = $processorFees['total'];
        $govTotal         = $govCosts['total'];
        $expenseWithFees  = round(
            $expenseTotal + $feeTotal + $govTotal + $meetTotals['expenses'] + $storeCosts['expenses'],
            2,
        );
        $netReceived      = round($revenueActual - $feeTotal, 2);
        $surplusActual    = round($revenueActual - $expenseWithFees, 2);
        $surplusProjected = round(
            $revenueProjected - $expenseWithFees - $projected['total'] - $projectedGov['total'],
            2,
        );

        return compact(
            'expenseTotal',
            'revenueManual',
            'revenueMemberships',
            'revenueStore',
            'revenueActual',
            'revenueProjected',
            'revenueGross',
            'refundsCounted',
            'refundsTotal',
            'surplusActual',
            'surplusProjected',
            'processorFees',
            'feeTotal',
            'expenseWithFees',
            'netReceived',
            'govCosts',
            'govTotal',
            'meetTotals',
            'storeCosts',
            'projected',
            'projectedGov',
            'paidUnrecorded',
        );
    }

    /**
     * Processor fees attributable to a season, broken down by what they were
     * charged on.
     *
     * @return array{
     *   memberships: float, store: float, meets: float, total: float,
     *   uncosted_count: int, uncosted_amount: float
     * }
     */
    public function processorFees(int $seasonId): array
    {
        $items = $this->paymentItems();
        $query = $items->unhydratedFind();
        $share = $items->feeShare($query);
        $inBucket = fn(array $models) => $query->func()->sum(
            $query->expr()->case()
                ->when(['PaymentItems.model IN' => $models])
                ->then($share)
                ->else(0, 'integer'),
        );

        // One payment's fee is divided by that payment's own item total and re-summed per source.
        $row = $query
            ->select([
                'memberships' => $inBucket(['SeasonMemberships']),
                'store'       => $inBucket(PaymentItemsTable::STORE_MODELS),
                'meets'       => $inBucket(['MeetSwimmerRegistrations']),
                'total'       => $query->func()->sum($share),
            ])
            ->innerJoin(['p' => 'payments'], ['p.id' => $query->identifier('PaymentItems.payment_id')])
            ->innerJoin(['t' => $items->unhydratedFind('itemTotals')], [
                't.payment_id' => $query->identifier('PaymentItems.payment_id'),
            ])
            ->innerJoin(['ps' => $items->unhydratedFind('paymentSeasons')], [
                'ps.payment_id' => $query->identifier('p.id'),
            ])
            ->where([
                'p.direction' => 'inbound',
                'p.status'    => 'succeeded',
                'p.fee IS NOT' => null,
                'ps.season_id' => $seasonId,
            ], ['ps.season_id' => 'integer'])
            ->first() ?? [];

        return [
            'memberships' => round((float)($row['memberships'] ?? 0), 2),
            'store'       => round((float)($row['store'] ?? 0), 2),
            'meets'       => round((float)($row['meets'] ?? 0), 2),
            'total'       => round((float)($row['total'] ?? 0), 2),
        ] + $this->uncosted($seasonId);
    }

    /**
     * Stripe payments touching this season whose fee was never recorded. They are
     * the gap between this screen and the truth, so the screen can say so.
     *
     * @return array{uncosted_count: int, uncosted_amount: float}
     */
    private function uncosted(int $seasonId): array
    {
        $payments = TableRegistry::getTableLocator()->get('Payments');
        $query    = $payments->unhydratedFind();

        // One row per payment: the season finder resolves each payment once.
        $row = $query
            ->select([
                'n'   => $query->func()->count('*'),
                'amt' => $query->func()->sum('Payments.amount'),
            ])
            ->innerJoin(['ps' => $this->paymentItems()->unhydratedFind('paymentSeasons')], [
                'ps.payment_id' => $query->identifier('Payments.id'),
            ])
            ->where([
                'Payments.direction' => 'inbound',
                'Payments.status'    => 'succeeded',
                'Payments.fee IS'    => null,
                'ps.season_id'       => $seasonId,
            ], ['ps.season_id' => 'integer'])
            ->first() ?? [];

        return [
            'uncosted_count'  => (int)($row['n'] ?? 0),
            'uncosted_amount' => round((float)($row['amt'] ?? 0), 2),
        ];
    }

    /**
     * What the season's two big running costs will come to, month by month.
     *
     * Coaching and pool time are invoiced late and in lumps, so a season's books
     * sit understated for months and then lurch. Both are knowable from the
     * schedule long before the invoice arrives: every practice a coach is
     * assigned to carries the fee for it, and a pool with an hourly rate charges
     * by the hours the club booked.
     *
     * A month is projected once it has ended -- what is owed for practices that
     * have not happened yet is not yet owed -- and stops being projected the
     * moment a real expense of that kind is recorded against the season with a
     * date inside it. Nothing is written: a projection is arithmetic over the
     * schedule, so it follows the schedule, and a recorded expense simply takes
     * its place, with no draft row left behind to reconcile or delete.
     *
     * @return array{months: list<array{month: string, coaching: float, pool: float, estimated: float,
     *                                    coaching_practices: int, coaching_groups: list<array>,
     *                                    pool_practices: int, pool_groups: list<array>}>,
     *               coaching: float, pool: float, total: float}
     */
    public function projectedCosts(int $seasonId): array
    {
        $locator = TableRegistry::getTableLocator();

        // Coaching, priced the way the payout screen prices it: the fee agreed
        // for the assignment where one has been set, otherwise the coach's rate
        // -- once per practice, or by the hour scaled to how long it runs, with
        // a missing window counting as an hour rather than as free.
        //
        // Read per practice rather than per month so the screens can say "10
        // practices at $52.50" where every practice costs the same, and fall
        // back to a plain count where they do not.
        //
        // Assignments already paid are left out: that money has gone, and the
        // payout books it as a real expense.
        // One row per coach per practice, so a month can say who it is paying and
        // at what -- "Ingrid Solberg: 7 practices at $52.50" tells a treasurer
        // something the same figure as a lump sum does not.
        //
        // Coaches are translated, so they are joined by table name.
        $query = $locator->get('ClubCoachesSeasonPractices')->unhydratedFind();
        $assigned = $query
            ->select([
                'month'      => $this->month($query, 'SeasonPractices.date'),
                'first_name' => 'u.first_name',
                'last_name'  => 'u.last_name',
                'cost'       => $this->coalesceDecimal([
                    'ClubCoachesSeasonPractices.coach_fee' => 'identifier',
                    $query->expr()->case()
                        ->when(['cc.fee_type' => 'hourly'])
                        ->then($query->expr()
                            ->add([$query->identifier('cc.fee'), $this->practiceHours($query)])
                            ->setConjunction('*'))
                        ->else($query->identifier('cc.fee')),
                    0,
                ], [1 => 'integer']),
            ])
            ->innerJoin(['SeasonPractices' => 'season_practices'], [
                'SeasonPractices.id' => $query->identifier('ClubCoachesSeasonPractices.season_practice_id'),
            ])
            ->leftJoin(['cc' => 'club_coaches'], [
                'cc.id' => $query->identifier('ClubCoachesSeasonPractices.club_coach_id'),
            ])
            ->leftJoin(['u' => 'users'], ['u.id' => $query->identifier('cc.user_id')])
            ->where(['SeasonPractices.season_id' => $seasonId], ['SeasonPractices.season_id' => 'integer'])
            ->where($this->isOff($query, 'SeasonPractices.is_cancelled'))
            ->where($this->isOff($query, 'ClubCoachesSeasonPractices.is_paid'))
            ->toArray();

        // Practices nobody is assigned to yet still cost the club a coach. There
        // is no rate to read, so one coach is assumed at what the season's
        // coaches average for a practice of that length.
        $query = $locator->get('SeasonPractices')->unhydratedFind();
        $anyCoach = $locator->get('ClubCoachesSeasonPractices')->unhydratedFind()
            ->select(['ClubCoachesSeasonPractices.id'])
            ->where(['ClubCoachesSeasonPractices.season_practice_id' => $query->identifier('SeasonPractices.id')]);
        $unassigned = $query
            ->select([
                'month' => $this->month($query, 'SeasonPractices.date'),
                'hours' => $this->practiceHours($query),
            ])
            ->where(['SeasonPractices.season_id' => $seasonId])
            ->where($this->isOff($query, 'SeasonPractices.is_cancelled'))
            ->where(fn(QueryExpression $exp) => $exp->notExists($anyCoach))
            ->toArray();

        $rates = $locator->get('ClubCoaches')->unhydratedFind()
            ->select(['ClubCoaches.fee', 'ClubCoaches.fee_type'])
            ->where([
                'ClubCoaches.season_id' => $seasonId,
                'ClubCoaches.fee IS NOT' => null,
                'ClubCoaches.fee >' => 0,
            ])
            ->toArray();

        // The average is taken over what each coach would cost for that
        // practice, not over their raw rates: an hourly rate and a per-practice
        // rate are not comparable numbers until a practice length is applied.
        $averageFor = function (float $hours) use ($rates): float {
            if (!$rates) {
                return 0.0;
            }
            $total = 0.0;
            foreach ($rates as $rate) {
                $total += ($rate['fee_type'] ?? 'hourly') === 'hourly'
                    ? (float)$rate['fee'] * $hours
                    : (float)$rate['fee'];
            }

            return round($total / count($rates), 2);
        };

        // Pool time: the hours booked, at what the pool charges for an hour. One row per practice;
        // the pool's name comes from a second query, because places are translated and a join to
        // their names returned each practice once per language the pool was named in.
        $pool = $locator->get('SeasonPractices')->unhydratedFind();
        $poolPractices = $pool
            ->select([
                'month'    => $this->month($pool, 'SeasonPractices.date'),
                'place_id' => 'p.id',
                'rate'     => 'p.hourly_rental_rate',
                'cost'     => $pool->expr()
                    ->add([$this->practiceHours($pool), $pool->identifier('p.hourly_rental_rate')])
                    ->setConjunction('*'),
            ])
            ->innerJoin(['p' => 'places'], [
                'p.id' => $pool->identifier('SeasonPractices.place_id'),
                'p.hourly_rental_rate IS NOT' => null,
            ])
            ->where(['SeasonPractices.season_id' => $seasonId])
            ->where($this->isOff($pool, 'SeasonPractices.is_cancelled'))
            ->toArray();
        $placeNames = $this->placeNames(array_column($poolPractices, 'place_id'));

        // Months the club has already accounted for, by kind.
        //
        // An expense covers the month it is dated in, unless it says otherwise:
        // one cheque for a season of pool time covers every month between the
        // dates it names. Without that, paying for June, July and August in
        // August took August off the list and left June and July projected.
        $recorded = [];
        $query = $locator->get('ClubExpenses')->unhydratedFind();
        $expenses = $query
            ->select([
                'code'        => 'ft.code',
                'date'        => 'ClubExpenses.date',
                'covers_from' => 'ClubExpenses.covers_from',
                'covers_to'   => 'ClubExpenses.covers_to',
            ])
            // Expense types are translated, so they are joined by table name.
            ->innerJoin(['ft' => 'club_expense_types'], [
                'ft.id' => $query->identifier('ClubExpenses.club_expense_type_id'),
            ])
            ->where([
                'ClubExpenses.model'       => 'Seasons',
                'ClubExpenses.foreign_key' => (string)$seasonId,
                'ft.code IN'               => ['coaching_fees', 'pool_rental'],
            ])
            ->toArray();
        foreach ($expenses as $row) {
            $first = $row['covers_from'] ?? $row['date'];
            $last  = $row['covers_to'] ?? $row['covers_from'] ?? $row['date'];
            if ($first === null) {
                continue;
            }
            $month = $first->format('Y-m');
            $last  = max($month, $last->format('Y-m'));

            // Bounded: a covered period is a season at the outside, and a
            // reversed one should mark its own month rather than spin.
            for ($step = 0; $month <= $last && $step < 36; $step++) {
                $recorded[$row['code']][$month] = true;
                $month = date('Y-m', (int)strtotime($month . '-01 +1 month'));
            }
        }

        // Per practice, per month: one cost each, so a month can be summarised
        // as a count and -- when they agree -- a single rate.
        $coachingCosts = [];
        $estimated     = [];
        foreach ($assigned as $row) {
            $who = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));
            $coachingCosts[(string)$row['month']][] = [
                'who'  => $who !== '' ? $who : null,
                'cost' => round((float)$row['cost'], 2),
            ];
        }
        foreach ($unassigned as $row) {
            $month = (string)$row['month'];
            $cost  = $averageFor((float)$row['hours']);
            $coachingCosts[$month][] = ['who' => null, 'cost' => $cost];
            $estimated[$month] = round(($estimated[$month] ?? 0) + $cost, 2);
        }

        $poolCosts = [];
        foreach ($poolPractices as $row) {
            $poolCosts[(string)$row['month']][] = [
                'who'  => $placeNames[(int)$row['place_id']] ?? null,
                'cost' => round((float)$row['cost'], 2),
                'rate' => round((float)$row['rate'], 2),
            ];
        }

        $byMonth = [];
        foreach ([['coaching_fees', 'coaching', $coachingCosts], ['pool_rental', 'pool', $poolCosts]] as [$code, $key, $costsByMonth]) {
            foreach ($costsByMonth as $month => $entries) {
                $entries = array_values(array_filter($entries, fn(array $e) => $e['cost'] > 0));
                $owed    = round(array_sum(array_column($entries, 'cost')), 2);
                // Already invoiced: the real expense has taken its place.
                if (isset($recorded[$code][$month]) || $owed <= 0) {
                    continue;
                }

                // Grouped by who is being paid, or where the time was booked --
                // one entry per coach, one per pool, each with its own count and
                // rate where every practice in it carries the same one.
                $groups = [];
                foreach ($entries as $entry) {
                    $name = $entry['who'];
                    $groups[$name ?? ''] ??= ['who' => $name, 'practices' => 0, 'total' => 0.0, 'costs' => []];
                    $groups[$name ?? '']['practices']++;
                    $groups[$name ?? '']['total'] = round($groups[$name ?? '']['total'] + $entry['cost'], 2);
                    $groups[$name ?? '']['costs'][] = $entry['rate'] ?? $entry['cost'];
                }
                foreach ($groups as &$group) {
                    $group['rate'] = count(array_unique($group['costs'])) === 1 ? $group['costs'][0] : null;
                    unset($group['costs']);
                }
                unset($group);

                $byMonth[$month] ??= [
                    'month' => $month, 'coaching' => 0.0, 'pool' => 0.0, 'estimated' => 0.0,
                    'coaching_practices' => 0, 'coaching_groups' => [],
                    'pool_practices' => 0, 'pool_groups' => [],
                ];
                $byMonth[$month][$key]                = $owed;
                $byMonth[$month][$key . '_practices'] = count($entries);
                $byMonth[$month][$key . '_groups']    = array_values($groups);
                if ($key === 'coaching') {
                    $byMonth[$month]['estimated'] = round($estimated[$month] ?? 0, 2);
                }
            }
        }

        ksort($byMonth);
        $months = array_values($byMonth);

        return [
            'months'   => $months,
            'coaching' => round(array_sum(array_column($months, 'coaching')), 2),
            'pool'     => round(array_sum(array_column($months, 'pool')), 2),
            'total'    => round(array_sum(array_map(
                fn(array $m) => $m['coaching'] + $m['pool'],
                $months
            )), 2),
        ];
    }

    /**
     * What the governing body will charge that the club has not filed yet.
     *
     * The fees in governingBodyCosts() are the ones the club has committed to:
     * a swimmer filed, a coach filed, the club's own registration recorded.
     * Every swimmer on the roster who has not been filed is a fee coming, and
     * the season's books should say so before the invoice does -- which is what
     * "still to come" is for.
     *
     * @return array{swimmers: array{count: int, rate: ?float, total: float},
     *               coaches: array{count: int, rate: ?float, total: float},
     *               club: array{total: float, year: ?string},
     *               body: ?string, total: float}
     */
    public function projectedGoverningBodyCosts(int $seasonId): array
    {
        // Swimmers on the roster with no filing against them, at whatever their
        // package's governing-body fee comes to.
        $memberships = TableRegistry::getTableLocator()->get('SeasonMemberships');
        $query = $memberships->unhydratedFind('governingBodyFees');
        $swimmers = $this->perHead($query
            ->where(['SeasonMemberships.season_id' => $seasonId])
            ->where($this->isOff($query, 'SeasonMemberships.is_registered_with_governing_body'))
            ->where($this->isOff($query, 'SeasonMemberships.is_cancelled'))
            ->all()
            ->extract('owed')
            ->toList());

        // Coaches the club puts on deck but has not filed.
        $coaches = $this->coachFees($seasonId, filed: false);

        // The club's own registration, until the day it is recorded.
        $club = $this->clubFee($seasonId, registered: false);

        $swimmerHeads = $swimmers['heads'];
        $swimmerOwed  = $swimmers['owed'];
        $coachHeads   = $coaches['heads'];
        $coachRate    = $coaches['rate'];
        $coachOwed    = round($coachHeads * $coachRate, 2);
        $clubOwed     = round((float)($club['amount'] ?? 0), 2);

        return [
            'swimmers' => [
                'count' => $swimmerHeads,
                // One rate is only worth naming when every swimmer carries it.
                'rate'  => $swimmers['rate'],
                'total' => $swimmerOwed,
            ],
            'coaches' => [
                'count' => $coachHeads,
                'rate'  => $coachRate > 0 ? $coachRate : null,
                'total' => $coachOwed,
            ],
            'club' => ['total' => $clubOwed, 'year' => $club['year_label'] ?? null],
            'body' => $this->governingBodyName($seasonId),
            'total' => round($swimmerOwed + $coachOwed + $clubOwed, 2),
        ];
    }

    /**
     * The governing body's own name, so a screen can say "Swimming New
     * Brunswick" rather than "governing body". Translated, so it is read with
     * contain() as an entity rather than joined by table name like the fees.
     */
    private function governingBodyName(int $seasonId): ?string
    {
        $name = TableRegistry::getTableLocator()->get('Seasons')->find()
            ->contain(['ClubGoverningBodyYears' => ['ClubGoverningBodies']])
            ->where(['Seasons.id' => $seasonId])
            ->first()
            ?->club_governing_body_year?->club_governing_body?->name;

        return $name !== null && $name !== '' ? (string)$name : null;
    }

    /**
     * What the club owes the governing body for a season, counted by heads.
     *
     * These are real costs with no invoice to enter: the club pays a fee for
     * every swimmer it registers, and the amount is a consequence of how many
     * registered rather than a number anyone decides. So they are computed the
     * way the previous site computed them -- from the count of live
     * registrations -- rather than stored, which also means they cannot drift
     * out of date when a registration is added or cancelled.
     *
     * Four things the club owes its governing body:
     *  - Season registrations, which become owed the moment a swimmer is marked
     *    as registered with the governing body. Before that the club has not
     *    filed anything and owes nothing.
     *  - Meets falling inside the season that carry a per-swimmer fee, counted
     *    across their live registrations.
     *  - Coaches, on the same footing as swimmers: the club files each coach it
     *    puts on deck, and owes the year's coach fee for each one recorded as
     *    registered.
     *  - The club's own annual registration, a flat amount owed once for the
     *    governing-body year, counted from the moment the club's registration is
     *    recorded on that year. Where several seasons share a year it is
     *    attributed to the first of them, so it is not paid for twice on paper.
     *
     * The per-meet sanction fee is deliberately absent: it is a fixed amount
     * known when the meet is set up, so it belongs in club_expenses as a real
     * row rather than being recomputed here -- and counting it in both places
     * would double it.
     *
     * @return array{season: float, season_swimmers: int, season_rate: ?float,
     *               meets: float, meet_swimmers: int, meet_rate: ?float,
     *               coaches: float, coach_count: int, coach_rate: ?float,
     *               club: float, club_year: ?string, body_name: ?string, total: float}
     */
    public function governingBodyCosts(int $seasonId): array
    {
        $locator = TableRegistry::getTableLocator();

        // A package reaches its governing-body fee through the fee schedules
        // attached to it, so the amount can differ per package within a season.
        // Grouped per membership first, so a package carrying more than one
        // governing-body fee counts as one swimmer owing their sum -- and so the
        // screens can say what each of them costs when they all cost the same.
        $query = $locator->get('SeasonMemberships')->unhydratedFind('governingBodyFees');
        $season = $this->perHead($query
            ->where([
                'SeasonMemberships.season_id' => $seasonId,
                'SeasonMemberships.is_registered_with_governing_body' => true,
            ])
            ->where($this->isOff($query, 'SeasonMemberships.is_cancelled'))
            ->all()
            ->extract('owed')
            ->toList());

        // A meet belongs to the season its start date falls inside; a cancelled
        // registration costs the club nothing. Counted per fee, so a season whose
        // meets all charge the same can name it.
        $query = $locator->get('MeetSwimmerRegistrations')->unhydratedFind();
        $byFee = $query
            ->select([
                'fee'      => 'm.per_swimmer_fee',
                'swimmers' => $query->func()->count('MeetSwimmerRegistrations.id'),
                'owed'     => $query->func()->sum('m.per_swimmer_fee'),
            ])
            ->innerJoin(['ms' => 'meet_swimmers'], [
                'ms.id' => $query->identifier('MeetSwimmerRegistrations.meet_swimmer_id'),
            ])
            ->innerJoin(['m' => 'meets'], ['m.id' => $query->identifier('ms.meet_id')])
            ->innerJoin(['s' => 'seasons'], $this->meetInSeason($query, 'm'))
            ->where(
                ['s.id' => $seasonId, 'm.per_swimmer_fee IS NOT' => null, 'm.is_test' => false],
                ['s.id' => 'integer', 'm.is_test' => 'boolean'],
            )
            ->where(fn(QueryExpression $exp) => $exp->notEq(
                $query->func()->coalesce(['MeetSwimmerRegistrations.registration_status' => 'identifier', '']),
                'cancelled',
            ))
            ->groupBy(['m.per_swimmer_fee'])
            ->toArray();

        $meetSwimmers = (int)array_sum(array_column($byFee, 'swimmers'));
        $meetOwed     = round(array_sum(array_column($byFee, 'owed')), 2);
        $meetRate     = count($byFee) === 1 ? round((float)$byFee[0]['fee'], 2) : null;

        $seasonOwed = $season['owed'];

        // Coaches the club has filed for this year, at the year's coach rate.
        $coaches = $this->coachFees($seasonId, filed: true);

        // The club's own registration: one flat fee for the year, owed once the
        // club has actually filed it, and booked against the first season on
        // that year so two seasons sharing one do not each carry it.
        $club = $this->clubFee($seasonId, registered: true);

        $bodyName = $this->governingBodyName($seasonId);

        $coachCount = $coaches['heads'];
        $coachRate  = $coaches['rate'];
        $coachOwed  = round($coachCount * $coachRate, 2);
        $clubOwed   = round((float)($club['amount'] ?? 0), 2);

        return [
            'season'          => $seasonOwed,
            'season_swimmers' => $season['heads'],
            'season_rate'     => $season['rate'],
            'meets'           => $meetOwed,
            'meet_swimmers'   => $meetSwimmers,
            'meet_rate'       => $meetRate,
            'coaches'         => $coachOwed,
            'coach_count'     => $coachCount,
            'coach_rate'      => $coachRate > 0 ? $coachRate : null,
            'club'            => $clubOwed,
            'club_year'       => $club['year_label'] ?? null,
            'body_name'       => $bodyName !== null && $bodyName !== '' ? (string)$bodyName : null,
            'total'           => round($seasonOwed + $meetOwed + $coachOwed + $clubOwed, 2),
        ];
    }

    /**
     * Money actually received for store purchases in a season.
     *
     * Read from the payment ledger rather than from store_orders.total, for two
     * reasons: it counts what was paid rather than what was ordered, and it
     * catches all three shapes a store purchase takes -- an individual order, a
     * group order, and the loose variants bought alongside a meet registration --
     * under the same season rule that attributes their fees.
     *
     * This exists because the finances tab counted memberships and manual
     * revenue only. Once card fees became an expense, a jacket sale was
     * contributing its processing fee to the season's costs while its revenue
     * was counted nowhere, which made every season with a store look worse than
     * it was.
     */
    public function storeRevenue(int $seasonId): float
    {
        $items = $this->paymentItems();
        $query = $items->unhydratedFind();

        $row = $query
            ->select(['received' => $query->func()->sum('PaymentItems.amount')])
            ->innerJoin(['p' => 'payments'], ['p.id' => $query->identifier('PaymentItems.payment_id')])
            ->innerJoin(['ps' => $items->unhydratedFind('paymentSeasons')], [
                'ps.payment_id' => $query->identifier('p.id'),
            ])
            ->where([
                'p.direction' => 'inbound',
                'p.status' => 'succeeded',
                'PaymentItems.model IN' => PaymentItemsTable::STORE_MODELS,
                'ps.season_id' => $seasonId,
            ], ['ps.season_id' => 'integer'])
            ->first() ?? [];

        return round((float)($row['received'] ?? 0), 2);
    }

    /**
     * What the meets inside a season spent and took in.
     *
     * A meet belongs to the season its start date falls inside -- there is no
     * column saying so, deliberately, because that is what lets an off-season
     * one-off meet keep books of its own without disturbing the seasons either
     * side of it. A meet outside every season simply rolls up nowhere.
     *
     * Entry money is not counted here: it reaches the season through the payment
     * ledger like every other payment, and counting it again would double it.
     *
     * @return array{expenses: float, revenues: float, meets: int}
     */
    public function meetTotals(int $seasonId): array
    {
        $locator = TableRegistry::getTableLocator();

        $owned = function (string $tableName) use ($locator, $seasonId): float {
            $query = $locator->get($tableName)->unhydratedFind();
            $row = $query
                ->select(['total' => $query->func()->sum($tableName . '.amount')])
                ->innerJoin(['m' => 'meets'], [
                    $tableName . '.model' => MeetFinanceService::MODEL,
                    'm.id' => $query->identifier($tableName . '.foreign_key'),
                ])
                ->innerJoin(['s' => 'seasons'], $this->meetInSeason($query, 'm'))
                ->where(['s.id' => $seasonId, 'm.is_test' => false], ['s.id' => 'integer', 'm.is_test' => 'boolean'])
                ->first() ?? [];

            return round((float)($row['total'] ?? 0), 2);
        };

        return [
            'expenses' => $owned('ClubExpenses'),
            'revenues' => $owned('ClubRevenues'),
            'meets'    => $this->meetsInSeason($seasonId),
        ];
    }

    /**
     * What the club actually kept, per source, straight from the ledger.
     *
     * Revenue used to be inferred: memberships counted the price of every membership flagged paid,
     * the store counted money coming in, and a single refunds total was then subtracted from the
     * result. Two adjustments for one event, and they overlapped. Refunding a member in full took
     * the whole membership price out of revenue *and* subtracted the refund, so a season lost twice
     * what it gave back -- and a partial refund was worse, because the price leaving revenue had
     * nothing to do with the amount handed back. A $50 refund on a $730 membership cost the books
     * $780.
     *
     * Asking the ledger removes the inference. Money in, less money back out, per source. There is
     * nothing left to subtract afterwards because the subtraction already happened, and a refund
     * can no longer cost the club more than the refund.
     *
     * Also hands back the two halves it is made of, because a screen that shows money in, money
     * back out and the result has to be able to show all three and have them add up.
     *
     * `received` and `refunded` cover only what the season counts as its own revenue, so the two
     * halves and the total always agree with one another.
     *
     * @return array{memberships: float, store: float, meets: float, received: float, refunded: float}
     */
    public function netReceived(int $seasonId): array
    {
        $items  = $this->paymentItems();
        $query  = $items->unhydratedFind();
        $signed = $items->signedAmount($query);

        // Revenue is money from members, so only the models that carry it count.
        //
        // Naming what is in rather than what is out matters here. This used to
        // exclude meet entries and count everything else, which made a staff payout
        // -- an outbound payment whose items are coached practices -- read as a
        // refund. The season then lost the coaching twice: once off revenue here,
        // and again as the expense the payout writes. A season that paid its
        // coaches $5,500 came out $5,500 worse than it was.
        //
        // Meet entries stay out for their own reason: a meet keeps its own books,
        // and the season would be counting money it never claimed. Both halves of
        // the total leave them out together, so no refund is subtracted for income
        // that was never added.
        $counted = ['PaymentItems.model IN' => PaymentItemsTable::MEMBER_REVENUE_MODELS];
        $sumWhen = fn(array|QueryExpression $when, ExpressionInterface $value) => $query->func()->sum(
            $query->expr()->case()->when($when)->then($value)->else(0, 'integer'),
        );

        $row = $this->seasonOrRefundedSeason($query, $seasonId)
            ->select([
                'memberships' => $sumWhen(['PaymentItems.model' => 'SeasonMemberships'], $signed),
                'store'       => $sumWhen(['PaymentItems.model IN' => PaymentItemsTable::STORE_MODELS], $signed),
                'meets'       => $sumWhen(['PaymentItems.model' => 'MeetSwimmerRegistrations'], $signed),
                'received'    => $sumWhen(
                    $query->expr()->add($counted)->gt($signed, 0, 'integer'),
                    $signed,
                ),
                'refunded'    => $sumWhen(
                    $query->expr()->add($counted)->lt($signed, 0, 'integer'),
                    new UnaryExpression('-', $signed),
                ),
            ])
            ->first() ?? [];

        return [
            'memberships' => round((float)($row['memberships'] ?? 0), 2),
            'store'       => round((float)($row['store'] ?? 0), 2),
            'meets'       => round((float)($row['meets'] ?? 0), 2),
            'received'    => round((float)($row['received'] ?? 0), 2),
            'refunded'    => round((float)($row['refunded'] ?? 0), 2),
        ];
    }

    /**
     * Memberships the club believes are paid but has no record of being paid for.
     *
     * Marking one paid and recording the money are two separate acts, and the first can happen
     * without the second -- a cheque taken at the pool, a fee waived without saying so, an offline
     * payment requested and then settled in person. While revenue was counted from the paid flag
     * this was invisible, because the flag *was* the revenue.
     *
     * Counting from the ledger makes it visible, and visible is the point: either money arrived
     * and nobody wrote it down, or the membership was given away and nobody said so. Both are worth
     * a treasurer's attention and neither should be settled by quietly picking one.
     *
     * @return array{count: int, amount: float}
     */
    public function paidButUnrecorded(int $seasonId): array
    {
        $shortfalls = $this->paidButUnrecordedRows($seasonId);

        return [
            'count'  => count($shortfalls),
            'amount' => round(array_sum(array_map(floatval(...), array_column($shortfalls, 'shortfall'))), 2),
        ];
    }

    /**
     * Which registrations those are.
     *
     * Same query as the count above, so the overview's figure and the flag beside a name can never
     * disagree about who is affected.
     *
     * @return array<int, string>
     */
    public function paidButUnrecordedIds(int $seasonId): array
    {
        return array_map(strval(...), array_column($this->paidButUnrecordedRows($seasonId), 'id'));
    }

    /**
     * The registrations both of the above are about, so the overview's figure and the flag beside
     * a name are read from one definition -- SeasonMembershipsTable::findPaidButUnrecorded().
     *
     * @return list<array{id: string, shortfall: string}>
     */
    private function paidButUnrecordedRows(int $seasonId): array
    {
        return TableRegistry::getTableLocator()->get('SeasonMemberships')
            ->unhydratedFind('paidButUnrecorded', seasonId: $seasonId)
            ->toArray();
    }

    /**
     * What the store spent inside a season -- restocking, mostly.
     *
     * Store expenses belong to the store rather than to any season, so they roll
     * up by their own date the way a meet's do. Store *revenue* is not here: it
     * reaches the season through the payment ledger, and storeRevenue() reads it.
     *
     * @return array{expenses: float, orders: int}
     */
    public function storeCosts(int $seasonId): array
    {
        $query = TableRegistry::getTableLocator()->get('ClubExpenses')->unhydratedFind();

        $row = $query
            ->select([
                'expenses' => $query->func()->sum('ClubExpenses.amount'),
                'orders'   => $query->func()->count('*'),
            ])
            ->innerJoin(['s' => 'seasons'], [
                $query->expr()->between(
                    'ClubExpenses.date',
                    $query->identifier('s.start_date'),
                    $query->identifier('s.end_date'),
                ),
            ])
            ->where(['ClubExpenses.model' => 'Store', 's.id' => $seasonId], ['s.id' => 'integer'])
            ->first() ?? [];

        return [
            'expenses' => round((float)($row['expenses'] ?? 0), 2),
            'orders'   => (int)($row['orders'] ?? 0),
        ];
    }

    /**
     * Money handed back during a season: refunds are outbound payments, and a
     * season whose books ignore them overstates what it kept.
     *
     * Stripe does not return its fee when a payment is refunded, so a refunded
     * card payment still cost the club its processing fee. That is why refunds
     * reduce revenue here but never reduce the fee total.
     */
    public function refunds(int $seasonId): float
    {
        $query = $this->paymentItems()->unhydratedFind();

        // A refund's own items may name no season at all -- a refunded store
        // variant is a catalogue row -- so it falls back to the season of the
        // payment it reverses, which is what it is really giving back.
        //
        // Only money going back to a member is a refund. Paying a coach is also an outbound
        // payment, and counting it here made a season's refunds jump by everything it paid its
        // staff. The models are named for the same reason as in netReceived().
        $row = $this->seasonOrRefundedSeason($query, $seasonId)
            ->select(['refunded' => $query->func()->sum('PaymentItems.amount')])
            ->where([
                'p.direction' => 'outbound',
                'PaymentItems.model IN' => PaymentItemsTable::MEMBER_REVENUE_MODELS,
            ])
            ->first() ?? [];

        return round((float)($row['refunded'] ?? 0), 2);
    }

    private function paymentItems(): PaymentItemsTable
    {
        /** @var \App\Model\Table\PaymentItemsTable */
        return TableRegistry::getTableLocator()->get('PaymentItems');
    }

    /**
     * Succeeded payment items that belong to the season: by their own payment's season, or --
     * when that names none -- by the season of the payment they reverse.
     *
     * An outbound item may name no season of its own -- a refunded store variant is a catalogue
     * row -- so it falls back to the season of the payment it reverses, which is the season it is
     * really taking money out of.
     */
    private function seasonOrRefundedSeason(SelectQuery $query, int $seasonId): SelectQuery
    {
        $items = $this->paymentItems();

        return $query
            ->innerJoin(['p' => 'payments'], ['p.id' => $query->identifier('PaymentItems.payment_id')])
            ->leftJoin(['ps' => $items->unhydratedFind('paymentSeasons')], [
                'ps.payment_id' => $query->identifier('p.id'),
            ])
            ->leftJoin(['orig' => $items->unhydratedFind('paymentSeasons')], [
                'orig.payment_id' => $query->identifier('p.refunded_payment_id'),
            ])
            ->where(['p.status' => 'succeeded'])
            ->where(fn(QueryExpression $exp) => $exp->eq(
                $query->func()->coalesce(['ps.season_id' => 'identifier', 'orig.season_id' => 'identifier']),
                $seasonId,
                'integer',
            ));
    }

    /**
     * What each head costs, from one amount per head: how many, their total, and the one rate
     * they all pay -- or null where they pay different ones, since naming a rate then would be a
     * lie. "12 × $57.00" says more than a total.
     *
     * @param list<string|float|null> $amounts
     * @return array{heads: int, owed: float, rate: ?float}
     */
    private function perHead(array $amounts): array
    {
        $amounts = array_map(fn($amount) => round((float)$amount, 2), $amounts);
        $rates   = array_unique($amounts, SORT_REGULAR);

        return [
            'heads' => count($amounts),
            'owed'  => round(array_sum($amounts), 2),
            'rate'  => count($rates) === 1 ? reset($rates) : null,
        ];
    }

    /**
     * The season's coaches, filed with the governing body for the season's year or not yet, and
     * the year's coach fee.
     *
     * @return array{heads: int, rate: float}
     */
    private function coachFees(int $seasonId, bool $filed): array
    {
        $locator = TableRegistry::getTableLocator();
        $query   = $locator->get('ClubCoaches')->unhydratedFind();

        $registration = $locator->get('ClubGoverningBodyRegistrations')->unhydratedFind()
            ->select(['ClubGoverningBodyRegistrations.id'])
            ->where([
                'ClubGoverningBodyRegistrations.user_id' => $query->identifier('ClubCoaches.user_id'),
                'ClubGoverningBodyRegistrations.club_governing_body_year_id' =>
                    $query->identifier('s.club_governing_body_year_id'),
            ]);

        // One row per coach, so a coach on deck twice in a season is filed -- and paid for -- once.
        $perCoach = $query
            ->select(['rate' => $query->func()->min('fs.amount')])
            ->innerJoin(['s' => 'seasons'], ['s.id' => $query->identifier('ClubCoaches.season_id')])
            ->innerJoin(['fs' => 'club_fee_schedules'], [
                'fs.club_governing_body_year_id' => $query->identifier('s.club_governing_body_year_id'),
            ])
            ->innerJoin(['ft' => 'club_fee_types'], [
                'ft.id' => $query->identifier('fs.club_fee_type_id'),
                'ft.is_governing_body_fee' => true,
                'ft.applies_to' => 'coach',
            ], ['ft.is_governing_body_fee' => 'boolean'])
            ->where(['ClubCoaches.season_id' => $seasonId])
            ->where(fn(QueryExpression $exp) => $filed ? $exp->exists($registration) : $exp->notExists($registration))
            ->groupBy(['ClubCoaches.user_id'])
            ->toArray();

        $rates = array_map(fn(array $row) => (float)$row['rate'], $perCoach);

        return [
            'heads' => count($perCoach),
            'rate'  => $rates === [] ? 0.0 : round(min($rates), 2),
        ];
    }

    /**
     * The club's own registration fee for the season's governing-body year, booked against the
     * first season on that year only -- once the club's registration is recorded, or until it is.
     *
     * @return array{amount: float, year_label: ?string}
     */
    private function clubFee(int $seasonId, bool $registered): array
    {
        $locator = TableRegistry::getTableLocator();
        $query   = $locator->get('ClubGoverningBodyYears')->unhydratedFind();

        $firstSeason = $locator->get('Seasons')->unhydratedFind();
        $firstSeason
            ->select(['first' => $firstSeason->func()->min('Seasons.id')])
            ->where(['Seasons.club_governing_body_year_id' => $query->identifier('ClubGoverningBodyYears.id')]);

        $row = $query
            ->select(['amount' => 'fs.amount', 'year_label' => 'ClubGoverningBodyYears.year_label'])
            ->innerJoin(['s' => 'seasons'], [
                's.club_governing_body_year_id' => $query->identifier('ClubGoverningBodyYears.id'),
            ])
            ->innerJoin(['fs' => 'club_fee_schedules'], [
                'fs.club_governing_body_year_id' => $query->identifier('ClubGoverningBodyYears.id'),
            ])
            ->innerJoin(['ft' => 'club_fee_types'], [
                'ft.id' => $query->identifier('fs.club_fee_type_id'),
                'ft.is_governing_body_fee' => true,
                'ft.applies_to' => 'club',
            ], ['ft.is_governing_body_fee' => 'boolean'])
            ->where([
                's.id' => $seasonId,
                'ClubGoverningBodyYears.club_registered_on IS' . ($registered ? ' NOT' : '') => null,
            ], ['s.id' => 'integer'])
            ->where(fn(QueryExpression $exp) => $exp->eq('s.id', $firstSeason))
            ->first();

        return [
            'amount'     => round((float)($row['amount'] ?? 0), 2),
            'year_label' => $row['year_label'] ?? null,
        ];
    }

    /**
     * Join condition: a meet belongs to the season its start date falls inside. There is no
     * column saying so, deliberately; see meetTotals().
     *
     * @param string $meet Alias the meets table is joined under.
     * @param string $season Alias the seasons table is joined under.
     * @return array<mixed>
     */
    private function meetInSeason(SelectQuery $query, string $meet, string $season = 's'): array
    {
        return [
            $meet . '.start_datetime IS NOT' => null,
            $query->expr()->between(
                new FunctionExpression('DATE', [$meet . '.start_datetime' => 'identifier']),
                $query->identifier($season . '.start_date'),
                $query->identifier($season . '.end_date'),
            ),
        ];
    }

    private function meetsInSeason(int $seasonId): int
    {
        $query = TableRegistry::getTableLocator()->get('Seasons')->unhydratedFind();

        // Meets are translated, so they are joined by table name rather than queried as a Table.
        return $query
            ->innerJoin(['m' => 'meets'], $this->meetInSeason($query, 'm', 'Seasons'))
            ->where(['Seasons.id' => $seasonId, 'm.is_test' => false], ['m.is_test' => 'boolean'])
            ->count();
    }

    /**
     * A date column as its month, `2026-02`, for grouping by.
     */
    private function month(SelectQuery $query, string $column): FunctionExpression
    {
        return new FunctionExpression('DATE_FORMAT', [$column => 'identifier', '%Y-%m']);
    }

    /**
     * How long a practice runs, in hours, with a missing or empty window counting as one hour
     * rather than as free.
     *
     * Worked out in SQL rather than PHP so that the hours carry the database's decimal precision
     * into what they are multiplied by, as they always have.
     */
    private function practiceHours(SelectQuery $query): FunctionExpression
    {
        $seconds = new FunctionExpression('TIME_TO_SEC', [
            new FunctionExpression('TIMEDIFF', [
                'SeasonPractices.end_time' => 'identifier',
                'SeasonPractices.start_time' => 'identifier',
            ]),
        ]);
        // 3600 is written into the SQL rather than bound: a bound value arrives as text, and
        // dividing by text is floating-point division where this is meant to be decimal.
        $hours = $query->expr()->add([$seconds, '3600'])->setConjunction('/');

        return $this->coalesceDecimal(
            [new FunctionExpression('NULLIF', [$hours, 0], [1 => 'integer']), 1],
            [1 => 'integer'],
        );
    }

    /**
     * COALESCE of amounts, read back as a decimal.
     *
     * FunctionsBuilder::coalesce() takes its result type from the first argument that names one --
     * here the integer fallback -- and would hand 1.25 hours back as 1.
     *
     * @param array<mixed> $args
     * @param array<int|string, string> $types
     */
    private function coalesceDecimal(array $args, array $types): FunctionExpression
    {
        return new FunctionExpression('COALESCE', $args, $types, 'decimal');
    }

    /**
     * A flag that is off, where an unset flag counts as off too.
     */
    private function isOff(SelectQuery $query, string $column): QueryExpression
    {
        return $query->expr()->or([$column . ' IS' => null, $column => false], [$column => 'boolean']);
    }

    /**
     * Each place's name, in the reader's language where it has one.
     *
     * A pool named only in French is still named on an English screen -- in English where there is
     * English, otherwise in whatever language it was given.
     *
     * @param array<int|string> $placeIds
     * @return array<int, string>
     */
    private function placeNames(array $placeIds): array
    {
        $placeIds = array_values(array_unique(array_map(intval(...), $placeIds)));
        if ($placeIds === []) {
            return [];
        }

        $locale = I18n::getLocale();
        $prefer = array_unique([$locale, (string)Locale::getPrimaryLanguage($locale), 'en']);

        $names = [];
        $places = TableRegistry::getTableLocator()->get('Places')->find('translations')
            ->where(['Places.id IN' => $placeIds])
            ->all();
        foreach ($places as $place) {
            $byLocale = [];
            foreach ((array)$place->get('_translations') as $translationLocale => $translation) {
                $name = trim((string)$translation->get('name'));
                if ($name !== '') {
                    $byLocale[(string)$translationLocale] = $name;
                }
            }
            foreach ($prefer as $candidate) {
                if (isset($byLocale[$candidate])) {
                    $names[(int)$place->get('id')] = $byLocale[$candidate];
                    continue 2;
                }
            }
            if ($byLocale !== []) {
                $names[(int)$place->get('id')] = reset($byLocale);
            }
        }

        return $names;
    }
}
