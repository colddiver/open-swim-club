<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Database\Expression\FunctionExpression;
use Cake\Database\Expression\QueryExpression;
use Cake\Database\ExpressionInterface;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;

/**
 * What a season still needs somebody to do something about.
 *
 * Everything here is a question the overview could not answer before, so the answer was found by
 * somebody noticing. A swimmer refunded in full whose price was never reduced sits on the
 * registrations list owing money nobody is going to collect, and looks exactly like a swimmer who
 * has not paid; twenty swimmers ready to file with the governing body look like nothing at all
 * until somebody opens the registrar's screen and counts.
 *
 * Two kinds of thing, because they want different reactions. A **problem** is a record that
 * disagrees with itself and needs a decision. A **task** is work the season is waiting on, which
 * is not wrong, only pending. Both are worth a badge on the tab; only the first is worth alarm.
 */
class SeasonWarnings
{
    use LocatorAwareTrait;

    public const PROBLEM = 'problem';
    public const TASK = 'task';

    /** Names listed on a card before it gives up and says "and N more". */
    private const SHOW_NAMES = 4;

    /**
     * @param array<int, array<string, mixed>>|null $guestMatches The season's GuestAttendanceMatches, when whoever
     *     asks has them already.
     */
    public function __construct(private readonly ?array $guestMatches = null)
    {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function forSeason(EntityInterface $season, ?int $govYearId): array
    {
        // Problems first: a record that contradicts itself outranks a queue of work.
        $warnings = $this->checks((int)$season->get('id'), $govYearId);
        usort($warnings, function (array $a, array $b): int {
            $rank = fn(array $w): int => $w['severity'] === self::PROBLEM ? 0 : 1;

            return [$rank($a), -$a['count']] <=> [$rank($b), -$b['count']];
        });

        // How many names a card shows is one decision, taken here rather than in the template.
        foreach ($warnings as $i => $warning) {
            $warnings[$i]['more'] = max(0, count($warning['names']) - self::SHOW_NAMES);
            $warnings[$i]['names'] = array_slice($warning['names'], 0, self::SHOW_NAMES);
        }

        return $warnings;
    }

    /**
     * The same findings again, this time keyed by the registration each one is about.
     *
     * The overview says *how many* registrations contradict themselves; the registrations list and
     * a member's own page have to say *which*, or the reader is left comparing two screens by hand.
     * Only problems appear here: a swimmer waiting to be filed is work in the queue, not something
     * wrong with their registration, and a triangle beside their name would cry wolf.
     *
     * @return array<string, array<int, array{key: string, title: string, action: string}>>
     */
    public function forMemberships(EntityInterface $season, ?int $govYearId): array
    {
        $byMembership = [];
        foreach ($this->checks((int)$season->get('id'), $govYearId) as $warning) {
            if ($warning['severity'] !== self::PROBLEM) {
                continue;
            }
            foreach ($warning['ids'] as $membershipId) {
                $byMembership[$membershipId][] = [
                    'key' => $warning['key'],
                    'title' => $warning['title'],
                    'action' => $warning['action'],
                ];
            }
        }

        return $byMembership;
    }

    /**
     * Everything that is outstanding, unsorted and untruncated.
     *
     * @return array<int, array<string, mixed>>
     */
    private function checks(int $seasonId, ?int $govYearId): array
    {
        return array_values(array_filter([
            $this->refundedWithoutRebate($seasonId),
            $this->paidWithoutPayment($seasonId),
            $this->clubNotRegistered($seasonId, $govYearId),
            $this->filedButNotPaid($seasonId, $govYearId),
            $this->missingDetails($seasonId, $govYearId),
            $this->swimmersToFile($seasonId, $govYearId),
            $this->coachesToFile($seasonId, $govYearId),
            $this->practicesWithoutACoach($seasonId),
            $this->guestsToConvert($seasonId),
        ]));
    }

    // ── The checks ────────────────────────────────────────────────────────────

    /**
     * Money went back but the price never came down.
     *
     * The registration still says they owe what they were originally charged, so it reads as
     * unpaid for ever and turns up in every chase. A refund and a rebate are different things:
     * the refund moves the money, the rebate is what says the club no longer expects it.
     */
    private function refundedWithoutRebate(int $seasonId): ?array
    {
        $query = $this->fetchTable('SeasonMemberships')->unhydratedFind();
        $outbound = fn() => $query->expr()->case()->when(['Payments.direction' => 'outbound']);
        $rows = $query
            ->select([
                'id' => 'SeasonMemberships.id',
                'name' => $this->fullName($query),
                'net' => $query->func()->coalesce([
                    $query->func()->sum(
                        $outbound()->then($this->negated($query, 'PaymentItems.amount'))
                            ->else($query->identifier('PaymentItems.amount')),
                    ),
                    0,
                ], [1 => 'integer']),
                'refunds' => $query->func()->sum($outbound()->then(1)->else(0)),
            ])
            ->innerJoinWith('Users')
            ->innerJoin(['PaymentItems' => 'payment_items'], [
                'PaymentItems.model' => 'SeasonMemberships',
                'PaymentItems.foreign_key' => $query->identifier('SeasonMemberships.id'),
            ])
            ->innerJoin(['Payments' => 'payments'], [
                'Payments.id' => $query->identifier('PaymentItems.payment_id'),
                'Payments.status' => 'succeeded',
            ])
            ->where(['SeasonMemberships.season_id' => $seasonId] + $this->notCancelled())
            ->groupBy(['SeasonMemberships.id', 'name', 'SeasonMemberships.total_cost'])
            ->having(fn(QueryExpression $exp) => $exp
                ->gt('refunds', 0, 'integer')
                ->gt(
                    $query->expr()
                        ->add([$query->identifier('SeasonMemberships.total_cost'), $query->identifier('net')])
                        ->setConjunction('-'),
                    0.005,
                    'decimal',
                ))
            ->orderBy(['name' => 'ASC'])
            ->all()
            ->toList();

        if (!$rows) {
            return null;
        }

        return [
            'key' => 'refunded-without-rebate',
            'severity' => self::PROBLEM,
            'title' => __('Refunded, but still shown as owing'),
            'detail' => __('These registrations have had money returned without their price being '
                . 'reduced, so the site still expects the difference and will keep asking for it.'),
            'action' => __('Open each one and apply a rebate for the amount returned — or cancel '
                . 'the registration if they are not swimming. A refund moves the money; a rebate '
                . 'is what says the club no longer expects it.'),
            'count' => count($rows),
            'names' => array_column($rows, 'name'),
            'ids' => array_map(strval(...), array_column($rows, 'id')),
            'url' => '/admin/season/season-manager/registrations/' . $seasonId,
        ];
    }

    /** Somebody ticked "paid" and no money was ever recorded against it. */
    private function paidWithoutPayment(int $seasonId): ?array
    {
        $finance = new SeasonFinanceService();
        $gaps = $finance->paidButUnrecorded($seasonId);
        if ($gaps['count'] === 0) {
            return null;
        }

        return [
            'key' => 'paid-without-payment',
            'severity' => self::PROBLEM,
            'title' => __('Marked paid, with no payment recorded'),
            'detail' => __(
                '{0} registration(s) are flagged as paid but hold no payment covering them — {1} '
                . 'unaccounted for. Either money arrived and nobody wrote it down, or the place '
                . 'was given away and nobody said so.',
                $gaps['count'],
                $this->money($gaps['amount']),
            ),
            'action' => __('Record the payment if it was taken, or apply a rebate if it was not. '
                . 'If the member is still waiting to pay, reopen the registration from its own '
                . 'page — marked paid, the wizard no longer offers them the card-payment step.'),
            'count' => $gaps['count'],
            'names' => [],
            'ids' => $finance->paidButUnrecordedIds($seasonId),
            'url' => '/admin/season/season-manager/registrations/' . $seasonId,
        ];
    }

    /**
     * The club has not registered itself, which blocks every other filing.
     *
     * A problem rather than a task: nothing else on the governing-body tab can be done until it is
     * settled, and the club's own annual fee is sitting in the projection meanwhile.
     */
    private function clubNotRegistered(int $seasonId, ?int $govYearId): ?array
    {
        if ($govYearId === null) {
            return null;
        }

        $row = $this->fetchTable('ClubGoverningBodyYears')->unhydratedFind()
            ->select(['year_label'])
            ->where([
                'ClubGoverningBodyYears.id' => $govYearId,
                'ClubGoverningBodyYears.club_registered_on IS' => null,
            ])
            ->first();

        if (!$row) {
            return null;
        }

        return [
            'key' => 'club-not-registered',
            'severity' => self::PROBLEM,
            'title' => __('The club is not registered with the governing body'),
            'detail' => __('A club registers itself for the {0} year before it may file any '
                . 'swimmer or coach, and it pays an annual fee to do so. Until the date is '
                . 'recorded that fee sits in the projection as still owed.', $row['year_label']),
            'action' => __('Record it at the top of the governing-body tab.'),
            'count' => 1,
            'names' => [],
            'ids' => [],
            'url' => '/admin/season/season-manager/governing-body/' . $seasonId,
        ];
    }

    /**
     * Filed with the governing body, and the money never arrived. FB-0037.
     *
     * The governing-body tab holds anybody unpaid back from being filed, because filing a swimmer
     * commits the club to a fee whether or not it ever collects theirs. It happens anyway, and by
     * every route except the one that screen controls: a payment refunded or charged back after
     * the filing, a package changed to a dearer one afterwards, a bulk marking, a season imported.
     *
     * That tab grew a view of them ({@see \App\Controller\Admin\Season\SeasonManagerController::governingBody()}),
     * which answers the reporter's second ask. This is the first: "in the season overview, we need
     * a new card that informs users that some swimmers were registered on the governing body (use
     * the governing body name) before we received payment". Nobody opens the registrar's screen to
     * find out whether there is a problem on it; the overview is where a season's day starts.
     *
     * A problem rather than a task: it is money already committed, and nothing about it is
     * pending work that will resolve itself. It clears the moment the shortfall is covered --
     * every figure here is read live, so a payment recorded against the membership, or a rebate
     * that lowers what is owed, removes the row and with it the card.
     */
    private function filedButNotPaid(int $seasonId, ?int $govYearId): ?array
    {
        if ($govYearId === null) {
            return null;
        }

        /*
         * The shortfall is the same arithmetic the governing-body tab does in PHP -- what is owed,
         * less what succeeded, refunds counting against it -- and the same half-cent tolerance,
         * so the card and the tab can never disagree about who is on the list.
         */
        $query = $this->fetchTable('SeasonMemberships')->unhydratedFind();
        $rows = $query
            ->select([
                'id' => 'SeasonMemberships.id',
                'name' => $this->fullName($query),
                'shortfall' => $this->shortfall($query),
            ])
            ->innerJoinWith('Users')
            ->where(['SeasonMemberships.season_id' => $seasonId] + $this->notCancelled())
            ->where(fn(QueryExpression $exp) => $exp
                ->exists($this->filedWith('SeasonMemberships.user_id', $govYearId))
                ->gt($this->shortfall($query), 0.005, 'decimal'))
            ->orderBy(['name' => 'ASC'])
            ->all()
            ->toList();

        if (!$rows) {
            return null;
        }

        $body = $this->governingBodyName($govYearId);
        $short = array_sum(array_map('floatval', array_column($rows, 'shortfall')));

        return [
            'key' => 'filed-but-not-paid',
            'severity' => self::PROBLEM,
            // The reporter asked for the governing body by name, and they were right to: a club
            // deals with more than one body over its life, and "the governing body" is not what
            // the invoice will say.
            'title' => __('Registered with {0} before payment arrived', $body),
            'detail' => __(
                '{0} swimmer(s) have been filed with {1} and still owe the club {2} between '
                . 'them. The club is committed to their fee either way.',
                count($rows),
                $body,
                $this->money($short),
            ),
            'action' => __('Chase what is owed, or apply a rebate if it is not going to be '
                . 'collected. The "Registered, not paid" tab on the Governing Body tab lists them '
                . 'with the shortfall against each name. This clears itself when the money is in.'),
            'count' => count($rows),
            'names' => array_column($rows, 'name'),
            'ids' => array_map(strval(...), array_column($rows, 'id')),
            'url' => '/admin/season/season-manager/governing-body/' . $seasonId,
        ];
    }

    /** Paid up and waiting to be filed, but the form cannot be filled in. */
    private function missingDetails(int $seasonId, ?int $govYearId): ?array
    {
        if ($govYearId === null) {
            return null;
        }

        $rows = $this->readyToFile($seasonId, $govYearId, onlyIncomplete: true);
        if (!$rows) {
            return null;
        }

        return [
            'key' => 'missing-details',
            'severity' => self::PROBLEM,
            'title' => __('Ready to register, but details are missing'),
            'detail' => __('The governing body asks for a date of birth and an address, and these '
                . 'swimmers have paid but do not have both on file.'),
            'action' => __('Ask them, and add it to their account. Until then they cannot be filed.'),
            'count' => count($rows),
            'names' => array_column($rows, 'name'),
            'ids' => array_map(strval(...), array_column($rows, 'id')),
            'url' => '/admin/season/season-manager/governing-body/' . $seasonId,
        ];
    }

    /** Paid, complete, and waiting on somebody to do the filing. */
    private function swimmersToFile(int $seasonId, ?int $govYearId): ?array
    {
        if ($govYearId === null) {
            return null;
        }

        $rows = $this->readyToFile($seasonId, $govYearId, onlyIncomplete: false);
        if (!$rows) {
            return null;
        }

        return [
            'key' => 'swimmers-to-file',
            'severity' => self::TASK,
            'title' => __('Swimmers ready to register with the governing body'),
            'detail' => __('They have paid in full and everything the form needs is on file.'),
            'action' => __('Open the Governing Body tab and work down the cards.'),
            'count' => count($rows),
            'names' => array_column($rows, 'name'),
            'ids' => array_map(strval(...), array_column($rows, 'id')),
            'url' => '/admin/season/season-manager/governing-body/' . $seasonId,
        ];
    }

    /** Coaches have to be filed too, and are easy to forget. */
    private function coachesToFile(int $seasonId, ?int $govYearId): ?array
    {
        if ($govYearId === null) {
            return null;
        }

        // Rooted at Users, with club_coaches joined by name: ClubCoaches is translated, and its
        // TranslateBehavior has no business in a list of names.
        $query = $this->fetchTable('Users')->unhydratedFind();
        $rows = $query
            ->select(['name' => $this->fullName($query)])
            ->innerJoin(['ClubCoaches' => 'club_coaches'], [
                'ClubCoaches.user_id' => $query->identifier('Users.id'),
            ])
            ->where(['ClubCoaches.season_id' => $seasonId])
            ->where(fn(QueryExpression $exp) => $exp->notExists($this->filedWith('ClubCoaches.user_id', $govYearId)))
            ->orderBy(['name' => 'ASC'])
            ->all()
            ->toList();

        if (!$rows) {
            return null;
        }

        return [
            'key' => 'coaches-to-file',
            'severity' => self::TASK,
            'title' => __('Coaches not yet registered with the governing body'),
            'detail' => __('A coach on the pool deck has to be filed as well as the swimmers.'),
            'action' => __('The Governing Body tab has a card for each of them.'),
            'count' => count($rows),
            'names' => array_column($rows, 'name'),
            'ids' => [],
            'url' => '/admin/season/season-manager/governing-body/' . $seasonId,
        ];
    }

    /** A practice still to come that nobody is down to coach. */
    private function practicesWithoutACoach(int $seasonId): ?array
    {
        $assigned = $this->fetchTable('ClubCoachesSeasonPractices')->find();
        $assigned
            ->select(['ClubCoachesSeasonPractices.id'])
            ->where([
                'ClubCoachesSeasonPractices.season_practice_id' => $assigned->identifier('SeasonPractices.id'),
            ]);

        $count = $this->fetchTable('SeasonPractices')->find()
            ->where([
                'SeasonPractices.season_id' => $seasonId,
                'SeasonPractices.date >=' => $this->clubToday(),
                'SeasonPractices.is_cancelled' => false,
            ])
            ->where(fn(QueryExpression $exp) => $exp->notExists($assigned))
            ->count();
        if ($count === 0) {
            return null;
        }

        return [
            'key' => 'practices-without-coach',
            'severity' => self::TASK,
            'title' => __('Practices still to come with no coach assigned'),
            'detail' => __('Nobody is recorded as coaching them, so nobody will be paid for them '
                . 'either.'),
            'action' => __('Assign a coach on the Practices tab.'),
            'count' => $count,
            'names' => [],
            'ids' => [],
            'url' => '/admin/season/season-manager/practices/' . $seasonId,
        ];
    }

    /** Guest attendance belonging to somebody who has since joined. */
    private function guestsToConvert(int $seasonId): ?array
    {
        $matches = $this->guestMatches ?? (new GuestAttendanceMatches())->forSeason($seasonId);
        if (!$matches) {
            return null;
        }

        return [
            'key' => 'guests-to-convert',
            'severity' => self::TASK,
            'title' => __('Guest attendance that belongs to a member'),
            'detail' => __('These swimmers tried the club as guests and registered afterwards. '
                . 'Until the attendance is moved across it counts towards nobody: not their '
                . 'package allowance, not their swimmer page.'),
            'action' => __('The Overview has a card listing them, with the practice and the date.'),
            'count' => count($matches),
            'names' => array_values(array_unique(array_map(
                // The likeliest candidate's name: these are the people the card is about, and a
                // guest row's own text is often just a first name.
                fn(array $match): string => (string)$match['candidates'][0]['member_name'],
                $matches,
            ))),
            'ids' => [],
            'url' => '/admin/season/season-manager/manage/' . $seasonId . '#guest-attendance',
        ];
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Swimmers paid in full and not yet filed, split by whether the form could be completed.
     *
     * @return array<int, array<string, mixed>>
     */
    private function readyToFile(int $seasonId, int $govYearId, bool $onlyIncomplete): array
    {
        $incomplete = ['OR' => ['Users.date_of_birth IS' => null, 'Users.location_id IS' => null]];
        $complete = ['Users.date_of_birth IS NOT' => null, 'Users.location_id IS NOT' => null];

        $query = $this->fetchTable('SeasonMemberships')->unhydratedFind();

        return $query
            ->select([
                'id' => 'SeasonMemberships.id',
                'name' => $this->fullName($query),
            ])
            ->innerJoinWith('Users')
            ->where(['SeasonMemberships.season_id' => $seasonId] + $this->notCancelled())
            ->where($onlyIncomplete ? $incomplete : $complete)
            ->where(fn(QueryExpression $exp) => $exp
                ->notExists($this->filedWith('SeasonMemberships.user_id', $govYearId))
                ->lte($this->shortfall($query), 0.005, 'decimal'))
            ->orderBy(['name' => 'ASC'])
            ->all()
            ->toList();
    }

    /**
     * "First Last", trimmed, with a missing half as nothing -- the name the cards list and sort by.
     */
    private function fullName(SelectQuery $query): ExpressionInterface
    {
        $f = $query->func();

        return new FunctionExpression('TRIM', [$f->concat([
            $f->coalesce(['Users.first_name' => 'identifier', '']),
            ' ',
            $f->coalesce(['Users.last_name' => 'identifier', '']),
        ])], [], 'string');
    }

    /**
     * A registration still counts unless it is cancelled.
     *
     * @return array<string, mixed>
     */
    private function notCancelled(): array
    {
        return ['SeasonMemberships.is_cancelled' => false];
    }

    /** The column with its sign turned: money that went the other way. */
    private function negated(SelectQuery $query, string $column): QueryExpression
    {
        return $query->expr()->setConjunction('*')->add([$query->identifier($column), '-1']);
    }

    /**
     * What a registration still owes: its price, less every succeeded payment against it, with
     * refunds counting against what was paid.
     */
    private function shortfall(SelectQuery $query): ExpressionInterface
    {
        $paid = $this->fetchTable('PaymentItems')->find();
        $paid
            ->select(['paid' => $paid->func()->sum(
                $paid->expr()->case()
                    ->when(['Payments.direction' => 'outbound'])
                    ->then($this->negated($paid, 'PaymentItems.amount'))
                    ->else($paid->identifier('PaymentItems.amount')),
            )])
            ->innerJoinWith('Payments', fn(SelectQuery $q) => $q->where(['Payments.status' => 'succeeded']))
            ->where([
                'PaymentItems.model' => 'SeasonMemberships',
                'PaymentItems.foreign_key' => $paid->identifier('SeasonMemberships.id'),
            ]);

        return $query->expr()
            ->add([
                $query->identifier('SeasonMemberships.total_cost'),
                $query->func()->coalesce([$paid, 0], [1 => 'integer']),
            ])
            ->setConjunction('-');
    }

    /**
     * Whether the person in `$userIdField` is already filed with the governing body this year,
     * for an EXISTS or a NOT EXISTS.
     */
    private function filedWith(string $userIdField, int $govYearId): SelectQuery
    {
        $filed = $this->fetchTable('ClubGoverningBodyRegistrations')->find();

        return $filed
            ->select(['ClubGoverningBodyRegistrations.id'])
            ->where([
                'ClubGoverningBodyRegistrations.user_id' => $filed->identifier($userIdField),
                'ClubGoverningBodyRegistrations.club_governing_body_year_id' => $govYearId,
            ]);
    }

    /**
     * What the governing body is called, for a card that has to name it.
     *
     * Through the association rather than a join, and the difference matters: `name` is a
     * translated field, so it is not a column on `club_governing_bodies` at all -- it lives in
     * `content_translations` and only TranslateBehavior knows how to find it in the reader's
     * language. A join written by hand gets "Unknown column 'b.name'", which is what the first
     * draft of this got.
     *
     * Falls back to the same words {@see \App\Controller\Admin\Season\SeasonManagerController}
     * falls back to, so a club that has not named its body yet still reads as a sentence rather
     * than as a gap.
     */
    private function governingBodyName(int $govYearId): string
    {
        $year = $this->fetchTable('ClubGoverningBodyYears')->find()
            ->contain(['ClubGoverningBodies'])
            ->where(['ClubGoverningBodyYears.id' => $govYearId])
            ->first();

        $name = $year?->get('club_governing_body')?->get('name');

        return trim((string)$name) ?: __('the governing body');
    }

    /**
     * Today on the club's calendar. Not CURDATE(): that is the database server's date, in UTC,
     * and practice dates are the club's wall clock.
     */
    private function clubToday(): string
    {
        return $this->fetchTable('SiteSettings')->now()->format('Y-m-d');
    }

    private function money(float $amount): string
    {
        return '$' . number_format($amount, 2);
    }
}
