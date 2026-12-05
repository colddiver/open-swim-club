<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * UserImportSessions Model
 *
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @property \App\Model\Table\StagedMeetsTable&\Cake\ORM\Association\HasMany $StagedMeets
 * @property \App\Model\Table\StagedSwimTimeEntriesTable&\Cake\ORM\Association\HasMany $StagedSwimTimeEntries
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class UserImportSessionsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('user_import_sessions');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('Users', ['foreignKey' => 'user_id']);
        $this->hasMany('StagedMeets', ['foreignKey' => 'import_session_id', 'dependent' => true]);
        $this->hasMany('StagedSwimTimeEntries', ['foreignKey' => 'import_session_id', 'dependent' => true]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator->uuid('user_id')->notEmptyString('user_id');
        $validator->scalar('service_identifier')->maxLength('service_identifier', 50)->notEmptyString('service_identifier');
        $validator->scalar('external_id')->maxLength('external_id', 100)->notEmptyString('external_id');
        $validator->scalar('status')->maxLength('status', 20)->notEmptyString('status');
        $validator->scalar('summary')->allowEmptyString('summary');
        return $validator;
    }
}
