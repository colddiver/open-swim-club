<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * UserSwimServices Model
 *
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class UserSwimServicesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('user_swim_services');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('Users', ['foreignKey' => 'user_id']);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator->uuid('user_id')->notEmptyString('user_id');
        $validator->scalar('service_identifier')->maxLength('service_identifier', 50)->notEmptyString('service_identifier');
        $validator->scalar('external_id')->maxLength('external_id', 100)->notEmptyString('external_id');
        $validator->scalar('display_name')->maxLength('display_name', 200)->allowEmptyString('display_name');
        $validator->dateTime('last_synced_at')->allowEmptyDateTime('last_synced_at');
        return $validator;
    }
}
