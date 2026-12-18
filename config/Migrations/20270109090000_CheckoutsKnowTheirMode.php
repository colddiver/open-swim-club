<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * `card_checkouts.is_test`: a payment started on the card processor's sandbox, for a test meet.
 *
 * Decided when the payment is asked for, by the card form it is given, and kept: what settles it
 * later (the browser, or the webhook at either address) is checked against it, and a meet that has
 * gone live since does not turn a sandbox payment into a real one.
 *
 * The checkouts started before this for a test meet are marked from their meet.
 */
class CheckoutsKnowTheirMode extends BaseMigration
{
    public function up(): void
    {
        $this->table('card_checkouts')
            ->addColumn('is_test', 'boolean', [
                'null' => false,
                'default' => false,
                'after' => 'kind',
                'comment' => 'Paid on the processor sandbox, for a test meet',
            ])
            ->update();

        $testMeetIds = $this->getQueryBuilder('select')
            ->select(['id'])
            ->from('meets')
            ->where(['is_test' => true], ['is_test' => 'boolean'])
            ->execute()
            ->fetchAll('assoc');
        foreach (array_column($testMeetIds, 'id') as $meetId) {
            $registrationIds = $this->getQueryBuilder('select')
                ->select(['r.id'])
                ->from(['r' => 'meet_swimmer_registrations'])
                ->innerJoin(['s' => 'meet_swimmers'], ['s.id = r.meet_swimmer_id'])
                ->where(['s.meet_id' => (int)$meetId], ['s.meet_id' => 'integer'])
                ->execute()
                ->fetchAll('assoc');
            $ids = array_column($registrationIds, 'id');
            if ($ids === []) {
                continue;
            }
            $this->getQueryBuilder('update')
                ->update('card_checkouts')
                ->set(['is_test' => true], ['is_test' => 'boolean'])
                ->where(['kind' => 'meet', 'foreign_key IN' => $ids])
                ->execute();
        }
    }

    public function down(): void
    {
        $this->table('card_checkouts')->removeColumn('is_test')->update();
    }
}
