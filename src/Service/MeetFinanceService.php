<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Database\Expression\QueryExpression;
use Cake\I18n\Date;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;

/**
 * What a meet costs the club and what it brings in.
 *
 * A meet the club hosts is a small business of its own: it pays a sanction fee
 * and a fee per swimmer to the governing body, rents a pool, buys medals, feeds
 * its officials and rents a room for the social afterwards -- and it takes money
 * from the swimmers who enter. None of the spending had anywhere to live until
 * club_expenses learned to name its owner.
 *
 * Two of those figures are not entered by anyone. Registration revenue is
 * already in the payment ledger, and the per-swimmer fee is a consequence of how
 * many entered. The rest are ordinary expense rows owned by the meet.
 */
class MeetFinanceService
{
    public const MODEL = 'Meets';

    /** The expense type the sanction fee is filed under. */
    private const SANCTION_TYPE_CODE = 'governing_body_fees';

    /**
     * Record the sanction fee the club owes for hosting this meet.
     *
     * Upserted, never appended: the meet wizard can be walked through again, and
     * a second pass must correct the figure rather than bill the club twice.
     * A fee that has been cleared removes the row, so a mistake can be undone.
     */
    public function syncSanctionFeeExpense(object $meet, ?string $actorId = null): void
    {
        $expenses = TableRegistry::getTableLocator()->get('ClubExpenses');
        $typeId   = TableRegistry::getTableLocator()->get('ClubExpenseTypes')
            ->idForCode(self::SANCTION_TYPE_CODE);

        if ($typeId === null) {
            return; // The type is seeded by migration; nothing sensible to file under.
        }

        $existing = $expenses->find()
            ->where([
                'ClubExpenses.model'                => self::MODEL,
                'ClubExpenses.foreign_key'          => (string)$meet->id,
                'ClubExpenses.club_expense_type_id' => $typeId,
            ])
            ->first();

        // A test meet owes nobody anything: no expense is kept for it.
        $amount = !empty($meet->is_test) ? 0.0 : (float)($meet->per_meet_sanction_fee ?? 0);

        if ($amount <= 0) {
            if ($existing !== null) {
                $expenses->deleteOrFail($existing);
            }

            return;
        }

        $entity = $existing ?? $expenses->newEmptyEntity();
        $entity->set('model', self::MODEL);
        $entity->set('foreign_key', (string)$meet->id);
        $entity->set('club_expense_type_id', $typeId);
        $entity->set('amount', round($amount, 2));
        $entity->set('date', $this->meetDate($meet));
        $entity->set($existing === null ? 'created_by' : 'modified_by', $actorId, ['guard' => false]);
        if ($existing === null) {
            $entity->set('modified_by', $actorId, ['guard' => false]);
        }

        $expenses->saveOrFail($entity);
    }

    /**
     * The meet's own books.
     *
     * @return array{
     *   expenses: float, revenues: float, registrations: float,
     *   per_swimmer: float, swimmers: int, sanction: float, net: float
     * }
     */
    public function summary(object $meet): array
    {
        $meetId   = (string)$meet->id;
        $expenses = TableRegistry::getTableLocator()->get('ClubExpenses');
        $revenues = TableRegistry::getTableLocator()->get('ClubRevenues');

        $total = function (Table $table) use ($meetId): float {
            $query = $table->unhydratedFind('forOwner', model: self::MODEL, foreignKey: $meetId);

            $row = $query->select(['s' => $query->func()->sum($table->aliasField('amount'))])->first();

            return (float)($row['s'] ?? 0);
        };
        $entered       = $total($expenses);
        $manualRevenue = $total($revenues);

        $swimmers    = $this->liveRegistrationCount($meet);
        $perSwimmer  = round($swimmers * (float)($meet->per_swimmer_fee ?? 0), 2);
        $sanction    = round((float)($meet->per_meet_sanction_fee ?? 0), 2);

        // Entry money already sits in the payment ledger, so it is read rather
        // than re-entered. The sanction fee is inside `entered` as a real row.
        $registrations = $this->registrationRevenue($meetId);

        return [
            'expenses'      => round($entered + $perSwimmer, 2),
            'revenues'      => round($manualRevenue + $registrations, 2),
            'registrations' => $registrations,
            'manual_revenue' => round($manualRevenue, 2),
            'entered'       => round($entered, 2),
            'per_swimmer'   => $perSwimmer,
            'swimmers'      => $swimmers,
            'sanction'      => $sanction,
            'net'           => round(($manualRevenue + $registrations) - ($entered + $perSwimmer), 2),
        ];
    }

    /** Entries that were not cancelled -- the ones the club pays a fee for. */
    public function liveRegistrationCount(object $meet): int
    {
        $query = TableRegistry::getTableLocator()->get('MeetSwimmerRegistrations')->find();

        return $query
            ->innerJoinWith('MeetSwimmers', fn($q) => $q->where(['MeetSwimmers.meet_id' => $meet->id]))
            ->where(fn(QueryExpression $exp) => $exp->notEq(
                $query->func()->coalesce(['MeetSwimmerRegistrations.registration_status' => 'identifier', '']),
                'cancelled',
            ))
            ->count();
    }

    /** What entrants actually paid, net of anything refunded. */
    private function registrationRevenue(string $meetId): float
    {
        /** @var \App\Model\Table\PaymentItemsTable $items */
        $items = TableRegistry::getTableLocator()->get('PaymentItems');
        $query = $items->unhydratedFind();

        $row = $query
            ->select(['received' => $query->func()->sum($items->signedAmount($query))])
            ->innerJoin(['p' => 'payments'], [
                'p.id' => $query->identifier('PaymentItems.payment_id'),
                'p.status' => 'succeeded',
            ])
            ->innerJoin(['msr' => 'meet_swimmer_registrations'], [
                'PaymentItems.model' => 'MeetSwimmerRegistrations',
                'msr.id' => $query->identifier('PaymentItems.foreign_key'),
            ])
            ->innerJoin(['ms' => 'meet_swimmers'], ['ms.id' => $query->identifier('msr.meet_swimmer_id')])
            ->where(['ms.meet_id' => (int)$meetId], ['ms.meet_id' => 'integer'])
            ->first() ?? [];

        return round((float)($row['received'] ?? 0), 2);
    }

    /** A meet's expenses are dated by the meet itself, not by when they are typed in. */
    private function meetDate(object $meet): Date
    {
        $start = $meet->start_datetime ?? null;

        return $start ? new Date($start->format('Y-m-d')) : new Date('today');
    }
}
