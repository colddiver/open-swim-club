<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * MeetExternalIds Model
 *
 * @property \App\Model\Table\MeetsTable&\Cake\ORM\Association\BelongsTo $Meets
 */
class MeetExternalIdsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('meet_external_ids');
        $this->setPrimaryKey('id');

        $this->belongsTo('Meets', ['foreignKey' => 'meet_id']);
    }

    /**
     * External ids of the meets a swimmer already has imported entries for, for
     * one import service. Used to grey out meets that have already been fetched.
     *
     * Runs as two queries rather than one subquery. A nested SELECT must return
     * exactly one column, and any behavior that appends columns in beforeFind —
     * WhoDidIt on swim_time_entries, were it enabled — silently breaks that with
     * a cardinality error. Two queries are immune to it.
     *
     * @return string[] distinct external ids
     */
    public function fetchedExternalIdsForUser(string $userId, string $serviceIdentifier): array
    {
        $meetIds = $this->Meets->SwimTimeEntries->unhydratedFind()
            ->select(['SwimTimeEntries.meet_id'])
            ->innerJoinWith(
                'SwimTimeEntrySwimmers',
                fn($q) => $q->where(['SwimTimeEntrySwimmers.user_id' => $userId])
            )
            ->distinct()
            ->all()
            ->extract('meet_id')
            ->toList();

        if (!$meetIds) {
            return [];
        }

        return $this->unhydratedFind()
            ->select(['MeetExternalIds.external_id'])
            ->where([
                'MeetExternalIds.service_identifier' => $serviceIdentifier,
                'MeetExternalIds.meet_id IN'         => $meetIds,
            ])
            ->distinct()
            ->all()
            ->extract('external_id')
            ->toList();
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator->nonNegativeInteger('meet_id')->notEmptyString('meet_id');
        $validator->scalar('service_identifier')->maxLength('service_identifier', 50)->notEmptyString('service_identifier');
        $validator->scalar('external_id')->maxLength('external_id', 100)->notEmptyString('external_id');
        return $validator;
    }
}
