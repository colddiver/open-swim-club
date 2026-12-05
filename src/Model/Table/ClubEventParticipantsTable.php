<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * EventParticipants Model
 *
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @property \App\Model\Table\ClubEventsTable&\Cake\ORM\Association\BelongsTo $ClubEvents
 * @method \App\Model\Entity\ClubEventParticipant newEmptyEntity()
 * @method \App\Model\Entity\ClubEventParticipant newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubEventParticipant> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubEventParticipant get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubEventParticipant findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubEventParticipant patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubEventParticipant> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubEventParticipant|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubEventParticipant saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubEventParticipant>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubEventParticipant>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubEventParticipant>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubEventParticipant> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubEventParticipant>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubEventParticipant>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubEventParticipant>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubEventParticipant> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class ClubEventParticipantsTable extends Table
{
    /**
     * Initialize method
     *
     * @param array $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('club_event_participants');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->belongsTo('Users', [
            'foreignKey' => 'user_id',
            'joinType' => 'INNER',
        ]);

        $this->belongsTo('ClubEvents', [
            'foreignKey' => 'club_event_id',
            'joinType' => 'INNER',
        ]);
    }

    /**
     * Default validation rules.
     *
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): \Cake\Validation\Validator
    {
        $validator
            ->nonNegativeInteger('id')
            ->allowEmptyString('id', null, 'create');

        $validator
            ->scalar('user_id')
            ->requirePresence('user_id', 'create')
            ->notEmptyString('user_id');

        $validator
            ->nonNegativeInteger('club_event_id')
            ->requirePresence('club_event_id', 'create')
            ->notEmptyString('club_event_id');

        $validator
            ->boolean('is_needing_transportation')
            ->allowEmptyString('is_needing_transportation');

        $validator
            ->boolean('is_providing_transportation')
            ->allowEmptyString('is_providing_transportation');

        $validator
            ->nonNegativeInteger('created_by')
            ->allowEmptyString('created_by');

        $validator
            ->nonNegativeInteger('modified_by')
            ->allowEmptyString('modified_by');

        return $validator;
    }
    /**
     * Returns a rules checker object that will be used for validating
     * application integrity.
     *
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): \Cake\ORM\RulesChecker
    {
        $rules->add($rules->existsIn('user_id', 'Users'), ['errorField' => 'user_id']);
        $rules->add($rules->existsIn('club_event_id', 'ClubEvents'), ['errorField' => 'club_event_id']);

        return $rules;
    }
}
