<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * StagedMeets Model
 *
 * @property \App\Model\Table\UserImportSessionsTable&\Cake\ORM\Association\BelongsTo $UserImportSessions
 * @property \App\Model\Table\MeetsTable&\Cake\ORM\Association\BelongsTo $Meets
 * @property \App\Model\Table\StagedSwimTimeEntriesTable&\Cake\ORM\Association\HasMany $StagedSwimTimeEntries
 */
class StagedMeetsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('staged_meets');
        $this->setPrimaryKey('id');

        $this->belongsTo('UserImportSessions', ['foreignKey' => 'import_session_id']);
        $this->belongsTo('Meets', ['foreignKey' => 'matched_meet_id']);
        $this->hasMany('StagedSwimTimeEntries', ['foreignKey' => 'staged_meet_id', 'dependent' => true]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator->nonNegativeInteger('import_session_id')->notEmptyString('import_session_id');
        $validator->scalar('service_identifier')->maxLength('service_identifier', 50)->notEmptyString('service_identifier');
        $validator->scalar('external_meet_id')->maxLength('external_meet_id', 100)->notEmptyString('external_meet_id');
        $validator->scalar('proposed_name')->maxLength('proposed_name', 255)->notEmptyString('proposed_name');
        $validator->scalar('proposed_location')->maxLength('proposed_location', 255)->allowEmptyString('proposed_location');
        $validator->date('start_date')->allowEmptyDate('start_date');
        $validator->scalar('status')->maxLength('status', 20)->notEmptyString('status');
        $validator->nonNegativeInteger('matched_meet_id')->allowEmptyString('matched_meet_id');
        return $validator;
    }
}
