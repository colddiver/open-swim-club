<?php
declare(strict_types=1);

namespace App\Service;

use Cake\I18n\Date;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\TableRegistry;

/**
 * What a coach is actually owed for, as opposed to what they are down to coach.
 *
 * Three conditions, and the first is the one the screens kept getting wrong.
 *
 * **It has to have happened.** A season is generated months ahead, so a coach assigned to Tuesdays
 * has practices on the books until June. Listing those as payable invited the club to pay for work
 * nobody had done yet, and made a coach with nothing owing look like one with thirty practices
 * outstanding.
 *
 * **It has to have taken place.** A cancelled practice was never coached.
 *
 * **It has to be unpaid**, which is what `is_paid` on the assignment records.
 *
 * One definition, used by the coaches tab to decide whether Pay does anything and by the payment
 * screen to decide what can be selected — so the button and the page can never disagree about what
 * is owed.
 */
class CoachPayableService
{
    /**
     * Assignments a coach can be paid for right now, oldest first.
     *
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function query(string $coachId): SelectQuery
    {
        return $this->baseQuery()
            ->where(['ClubCoachesSeasonPractices.club_coach_id' => $coachId])
            ->contain(['SeasonPractices'])
            ->orderBy(['SeasonPractices.date' => 'ASC']);
    }

    /**
     * How many payable practices each of these coaches has, keyed by coach id.
     *
     * Coaches with none are absent rather than zero, so a caller reading `$counts[$id] ?? 0` gets
     * the right answer either way.
     *
     * @param list<string> $coachIds
     * @return array<string, int>
     */
    public function countsFor(array $coachIds): array
    {
        if (!$coachIds) {
            return [];
        }

        $query = $this->baseQuery();

        return $query
            ->select([
                'ClubCoachesSeasonPractices.club_coach_id',
                'cnt' => $query->func()->count('*'),
            ])
            ->where(['ClubCoachesSeasonPractices.club_coach_id IN' => $coachIds])
            ->groupBy('ClubCoachesSeasonPractices.club_coach_id')
            ->all()
            ->combine('club_coach_id', fn($r): int => (int)$r->cnt)
            ->toArray();
    }

    /**
     * When each of these coaches was last actually paid, keyed by coach id.
     *
     * Read from the ledger rather than from a field on the assignment, because there is no such
     * field: `club_coaches_season_practices` records only whether a practice has been paid, never
     * when. A payout writes one payment item per practice it settles, so the payment those items
     * belong to carries the date, and the most recent of them is the answer.
     *
     * Coaches never paid are absent rather than null, so `$dates[$id] ?? null` reads the same
     * either way.
     *
     * @param list<string> $coachIds
     * @return array<string, \Cake\I18n\DateTime>
     */
    public function lastPaidFor(array $coachIds): array
    {
        if (!$coachIds) {
            return [];
        }

        $items = TableRegistry::getTableLocator()->get('PaymentItems');

        $query = $items->unhydratedFind();

        // Typed as the instant it is: read as bare text, the UTC value was parsed as club time and
        // every payout read three or four hours late.
        return $query
            ->select([
                'coach_id' => 'Assignments.club_coach_id',
                'last_paid' => $query->func()->max('Payments.created', ['datetimeutc']),
            ])
            ->innerJoin(
                ['Assignments' => 'club_coaches_season_practices'],
                [
                    'PaymentItems.model' => 'ClubCoachesSeasonPractices',
                    'Assignments.id' => $query->identifier('PaymentItems.foreign_key'),
                ],
            )
            ->innerJoinWith('Payments', fn(SelectQuery $q): SelectQuery => $q->where([
                'Payments.status' => 'succeeded',
                'Payments.direction' => 'outbound',
            ]))
            ->where(['Assignments.club_coach_id IN' => $coachIds])
            ->groupBy('Assignments.club_coach_id')
            ->all()
            ->combine('coach_id', 'last_paid')
            ->toArray();
    }

    /**
     * The assignments, grouped by the month they fall in, newest month first.
     *
     * Coaches are paid by the month far more often than by the practice, so the screen that pays
     * them is organised that way and this is the shape it needs.
     *
     * @return array<string, array{label: string, assignments: list<object>}>
     */
    public function groupedByMonth(string $coachId): array
    {
        $grouped = [];
        foreach ($this->query($coachId)->all() as $assignment) {
            $date = $assignment->season_practice->date ?? null;
            if ($date === null) {
                continue;
            }

            $key = $date->format('Y-m');
            $grouped[$key] ??= [
                'label' => $date->i18nFormat('MMMM yyyy'),
                'assignments' => [],
            ];
            $grouped[$key]['assignments'][] = $assignment;
        }

        krsort($grouped);

        return $grouped;
    }

    /**
     * The shared conditions: coached, not cancelled, not yet paid.
     *
     * Today counts. A practice that ran this morning has been coached, and making the club wait
     * until tomorrow to record it would be a rule invented by the software rather than by the club.
     */
    private function baseQuery(): SelectQuery
    {
        $practices = TableRegistry::getTableLocator()->get('ClubCoachesSeasonPractices');

        return $practices->find()
            ->innerJoinWith('SeasonPractices', fn(SelectQuery $q): SelectQuery => $q->where([
                'SeasonPractices.is_cancelled' => false,
                'SeasonPractices.date <=' => Date::today(),
            ]))
            ->where(['ClubCoachesSeasonPractices.is_paid' => false]);
    }
}
