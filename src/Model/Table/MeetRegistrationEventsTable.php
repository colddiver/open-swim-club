<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * MeetRegistrationEvents Model
 *
 * @property \App\Model\Table\MeetSwimmerRegistrationsTable&\Cake\ORM\Association\BelongsTo $MeetSwimmerRegistrations
 * @property \App\Model\Table\MeetSessionEventsTable&\Cake\ORM\Association\BelongsTo $MeetSessionEvents
 * @method \App\Model\Entity\MeetRegistrationEvent newEmptyEntity()
 * @method \App\Model\Entity\MeetRegistrationEvent newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetRegistrationEvent> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\MeetRegistrationEvent get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetRegistrationEvent findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\MeetRegistrationEvent patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetRegistrationEvent> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\MeetRegistrationEvent|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\MeetRegistrationEvent saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRegistrationEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRegistrationEvent>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRegistrationEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRegistrationEvent> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRegistrationEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRegistrationEvent>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRegistrationEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRegistrationEvent> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class MeetRegistrationEventsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('meet_registration_events');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('MeetSwimmerRegistrations', [
            'foreignKey' => 'meet_swimmer_registration_id',
        ]);

        $this->belongsTo('MeetSessionEvents', [
            'foreignKey' => 'meet_session_event_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->uuid('meet_swimmer_registration_id')
            ->requirePresence('meet_swimmer_registration_id', 'create')
            ->notEmptyString('meet_swimmer_registration_id');

        $validator
            ->integer('meet_session_event_id')
            ->requirePresence('meet_session_event_id', 'create')
            ->notEmptyString('meet_session_event_id');

        $validator
            ->integer('seed_time')
            ->allowEmptyString('seed_time');

        return $validator;
    }
}
