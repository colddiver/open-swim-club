<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * StagedSwimTimeEntries Model
 *
 * @property \App\Model\Table\UserImportSessionsTable&\Cake\ORM\Association\BelongsTo $UserImportSessions
 * @property \App\Model\Table\StagedMeetsTable&\Cake\ORM\Association\BelongsTo $StagedMeets
 * @property \App\Model\Table\SwimEventsTable&\Cake\ORM\Association\BelongsTo $SwimEvents
 * @property \App\Model\Table\SwimGendersTable&\Cake\ORM\Association\BelongsTo $SwimGenders
 * @property \App\Model\Table\SwimAgeGroupsTable&\Cake\ORM\Association\BelongsTo $SwimAgeGroups
 * @property \App\Model\Table\StagedSwimTimeEntrySplitsTable&\Cake\ORM\Association\HasMany $StagedSwimTimeEntrySplits
 */
class StagedSwimTimeEntriesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('staged_swim_time_entries');
        $this->setPrimaryKey('id');

        $this->belongsTo('UserImportSessions', ['foreignKey' => 'import_session_id']);
        $this->belongsTo('StagedMeets', ['foreignKey' => 'staged_meet_id']);
        $this->belongsTo('SwimEvents', ['foreignKey' => 'swim_event_id']);
        $this->belongsTo('SwimGenders', ['foreignKey' => 'swim_gender_id']);
        $this->belongsTo('SwimAgeGroups', ['foreignKey' => 'swim_age_group_id']);
        $this->hasMany('StagedSwimTimeEntrySplits', ['foreignKey' => 'staged_swim_time_entry_id', 'dependent' => true]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator->nonNegativeInteger('import_session_id')->notEmptyString('import_session_id');
        $validator->nonNegativeInteger('staged_meet_id')->notEmptyString('staged_meet_id');
        $validator->nonNegativeInteger('swim_event_id')->allowEmptyString('swim_event_id');
        $validator->nonNegativeInteger('swim_gender_id')->allowEmptyString('swim_gender_id');
        $validator->nonNegativeInteger('swim_age_group_id')->allowEmptyString('swim_age_group_id');
        $validator->nonNegativeInteger('time')->allowEmptyString('time');
        $validator->nonNegativeInteger('seed_time')->allowEmptyString('seed_time');
        $validator->nonNegativeInteger('place')->allowEmptyString('place');
        $validator->scalar('course')->maxLength('course', 2)->notEmptyString('course');
        $validator->scalar('raw_event_string')->maxLength('raw_event_string', 255)->allowEmptyString('raw_event_string');
        $validator->scalar('invalid_reason_code')->maxLength('invalid_reason_code', 10)->allowEmptyString('invalid_reason_code');
        return $validator;
    }
}
