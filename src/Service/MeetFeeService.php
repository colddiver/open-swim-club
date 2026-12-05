<?php
declare(strict_types=1);

namespace App\Service;

use Cake\ORM\TableRegistry;

/**
 * MeetFeeService
 *
 * Calculates the total fee owing for a swimmer registration based on the
 * meet's configured MeetFee rules and the swimmer's event/combo selections.
 */
class MeetFeeService
{
    /**
     * Calculate the total fee for a swimmer registration.
     *
     * Loops over all MeetFee rows for the meet and sums up applicable charges.
     *
     * @param int $meetId
     * @param int $meetSwimmerId
     * @return float Total fee in dollars (e.g. 42.50).
     */
    public function calculateTotal(int $meetId, int $meetSwimmerId): float
    {
        $feesTable  = TableRegistry::getTableLocator()->get('MeetFees');
        $meetsTable = TableRegistry::getTableLocator()->get('Meets');

        $meet = $meetsTable->get($meetId);
        $fees = $feesTable->find()->where(['meet_id' => $meetId])->all();

        // Load swimmer's counts.
        $swimmerEventsTable = TableRegistry::getTableLocator()->get('MeetRegistrationEvents');
        $swimmerCombosTable = TableRegistry::getTableLocator()->get('MeetRegistrationEventCombos');

        $eventCount = $swimmerEventsTable->find()
            ->where(['meet_swimmer_id' => $meetSwimmerId, 'status !=' => 'scratched'])
            ->count();

        $comboCount = $swimmerCombosTable->find()
            ->where(['meet_swimmer_id' => $meetSwimmerId, 'status !=' => 'scratched'])
            ->count();

        // Count distinct sessions the swimmer has events in.
        $sessionCount = $swimmerEventsTable->find()
            ->select(['meet_session_id' => 'MeetSessionEvents.meet_session_id'])
            ->join([
                'MeetSessionEvents' => [
                    'table'      => 'meet_session_events',
                    'type'       => 'INNER',
                    'conditions' => 'MeetSessionEvents.id = MeetSwimmerEvents.meet_session_event_id',
                ],
            ])
            ->where(['MeetSwimmerEvents.meet_swimmer_id' => $meetSwimmerId, 'MeetSwimmerEvents.status !=' => 'scratched'])
            ->groupBy('MeetSessionEvents.meet_session_id')
            ->count();

        $total = 0.0;

        foreach ($fees as $fee) {
            $amount = (float)($fee->amount ?? 0);

            switch ($fee->fee_type) {
                case 'base':
                    $total += $amount;
                    break;
                case 'per_event':
                    $total += $amount * $eventCount;
                    break;
                case 'per_relay':
                    // Relay entries counted separately if needed; default to 0 here.
                    break;
                case 'per_session':
                    $total += $amount * $sessionCount;
                    break;
                case 'per_combo':
                    $total += $amount * $comboCount;
                    break;
                case 'late':
                    // Apply only when registration_deadline has passed.
                    if ($meet->registration_deadline !== null && new \DateTime() > $meet->registration_deadline->toNative()) {
                        $total += $amount;
                    }
                    break;
                case 'deck_entry':
                    // Applied manually / administratively — not auto-calculated.
                    break;
                case 'spectator':
                    // Per-spectator fee; not applicable here.
                    break;
            }
        }

        return round($total, 2);
    }

    /**
     * Return a line-item breakdown of fees for display.
     *
     * @param int $meetId
     * @param int $meetSwimmerId
     * @return array<array{label: string, amount: float}>
     */
    public function breakdown(int $meetId, int $meetSwimmerId): array
    {
        $feesTable  = TableRegistry::getTableLocator()->get('MeetFees');
        $meetsTable = TableRegistry::getTableLocator()->get('Meets');

        $meet = $meetsTable->get($meetId);
        $fees = $feesTable->find()->where(['meet_id' => $meetId])->all();

        $swimmerEventsTable = TableRegistry::getTableLocator()->get('MeetRegistrationEvents');
        $swimmerCombosTable = TableRegistry::getTableLocator()->get('MeetRegistrationEventCombos');

        $eventCount = $swimmerEventsTable->find()
            ->where(['meet_swimmer_id' => $meetSwimmerId, 'status !=' => 'scratched'])
            ->count();

        $comboCount = $swimmerCombosTable->find()
            ->where(['meet_swimmer_id' => $meetSwimmerId, 'status !=' => 'scratched'])
            ->count();

        $lines = [];

        foreach ($fees as $fee) {
            $amount = (float)($fee->amount ?? 0);
            $label  = $fee->label ?? $fee->fee_type;
            $line   = null;

            switch ($fee->fee_type) {
                case 'base':
                    $line = ['label' => $label, 'amount' => $amount];
                    break;
                case 'per_event':
                    if ($eventCount > 0) {
                        $line = ['label' => $label . " (×{$eventCount})", 'amount' => $amount * $eventCount];
                    }
                    break;
                case 'per_session':
                    // Simplified: include always.
                    $line = ['label' => $label, 'amount' => $amount];
                    break;
                case 'per_combo':
                    if ($comboCount > 0) {
                        $line = ['label' => $label . " (×{$comboCount})", 'amount' => $amount * $comboCount];
                    }
                    break;
                case 'late':
                    if ($meet->registration_deadline !== null && new \DateTime() > $meet->registration_deadline->toNative()) {
                        $line = ['label' => $label, 'amount' => $amount];
                    }
                    break;
            }

            if ($line !== null) {
                $lines[] = $line;
            }
        }

        return $lines;
    }
}
