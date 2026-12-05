<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * MeetSwimmers Model
 *
 * @property \App\Model\Table\SwimGendersTable&\Cake\ORM\Association\BelongsTo $SwimGenders
 * @property \App\Model\Table\MeetsTable&\Cake\ORM\Association\BelongsTo $Meets
 * @property \App\Model\Table\MeetSwimmerRegistrationsTable&\Cake\ORM\Association\HasMany $MeetSwimmerRegistrations
 * @method \App\Model\Entity\MeetSwimmer newEmptyEntity()
 * @method \App\Model\Entity\MeetSwimmer newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetSwimmer> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\MeetSwimmer get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetSwimmer findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\MeetSwimmer patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetSwimmer> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\MeetSwimmer|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\MeetSwimmer saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSwimmer>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSwimmer>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSwimmer>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSwimmer> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSwimmer>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSwimmer>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSwimmer>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSwimmer> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class MeetSwimmersTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('meet_swimmers');
        $this->setDisplayField('last_name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('SwimGenders', [
            'foreignKey' => 'swim_gender_id',
        ]);

        $this->belongsTo('Meets', [
            'foreignKey' => 'meet_id',
        ]);

        $this->hasMany('MeetSwimmerRegistrations', [
            'foreignKey'       => 'meet_swimmer_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('meet_id')
            ->requirePresence('meet_id', 'create')
            ->notEmptyString('meet_id');

        $validator
            ->scalar('first_name')
            ->maxLength('first_name', 100)
            ->requirePresence('first_name', 'create')
            ->notEmptyString('first_name');

        $validator
            ->scalar('last_name')
            ->maxLength('last_name', 100)
            ->requirePresence('last_name', 'create')
            ->notEmptyString('last_name');

        $validator
            ->email('email')
            ->maxLength('email', 150)
            ->allowEmptyString('email');

        $validator
            ->integer('swim_gender_id')
            ->allowEmptyString('swim_gender_id');

        $validator
            ->date('date_of_birth')
            ->allowEmptyDate('date_of_birth');

        $validator
            ->scalar('club_name')
            ->maxLength('club_name', 150)
            ->allowEmptyString('club_name');

        $validator
            ->scalar('club_code')
            ->maxLength('club_code', 10)
            ->allowEmptyString('club_code');

        $validator
            ->scalar('registration_number')
            ->maxLength('registration_number', 20)
            ->allowEmptyString('registration_number');

        $validator
            ->boolean('is_registered_with_governing_body')
            ->allowEmptyString('is_registered_with_governing_body');

        return $validator;
    }
}
