<?php
declare(strict_types=1);

namespace App\Model\Table;

use ArrayObject;
use Cake\Event\EventInterface;
use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * MeetSessionEvents Model
 *
 * @property \App\Model\Table\MeetSessionsTable&\Cake\ORM\Association\BelongsTo $MeetSessions
 * @property \App\Model\Table\SwimEventsTable&\Cake\ORM\Association\BelongsTo $SwimEvents
 * @property \App\Model\Table\MeetRegistrationEventsTable&\Cake\ORM\Association\HasMany $MeetRegistrationEvents
 * @property \App\Model\Table\MeetEventComboItemsTable&\Cake\ORM\Association\HasMany $MeetEventComboItems
 * @property \App\Model\Table\MeetRelayTeamsTable&\Cake\ORM\Association\HasMany $MeetRelayTeams
 * @method \App\Model\Entity\MeetSessionEvent newEmptyEntity()
 * @method \App\Model\Entity\MeetSessionEvent newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetSessionEvent> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\MeetSessionEvent get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetSessionEvent findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\MeetSessionEvent patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetSessionEvent> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\MeetSessionEvent|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\MeetSessionEvent saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSessionEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSessionEvent>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSessionEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSessionEvent> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSessionEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSessionEvent>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSessionEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSessionEvent> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class MeetSessionEventsTable extends Table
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

        $this->setTable('meet_session_events');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->belongsTo('MeetSessions', [
            'foreignKey' => 'meet_session_id',
        ]);

        $this->belongsTo('SwimEvents', [
            'foreignKey' => 'swim_event_id',
        ]);

        $this->hasMany('MeetRegistrationEvents', [
            'foreignKey' => 'meet_session_event_id',
            'dependent' => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('MeetEventComboItems', [
            'foreignKey' => 'meet_session_event_id',
            'dependent' => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('MeetRelayTeams', [
            'foreignKey'       => 'meet_session_event_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);
    }

    /** An event letter is stored as one capital, or not at all: `a` is `A`, blank is none. */
    public function beforeMarshal(EventInterface $event, ArrayObject $data, ArrayObject $options): void
    {
        if (array_key_exists('event_letter', (array)$data)) {
            $letter = strtoupper(trim((string)$data['event_letter']));
            $data['event_letter'] = $letter === '' ? null : $letter;
        }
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
            ->nonNegativeInteger('meet_session_id')
            ->requirePresence('meet_session_id', 'create')
            ->notEmptyString('meet_session_id');

        $validator
            ->nonNegativeInteger('swim_event_id')
            ->requirePresence('swim_event_id', 'create')
            ->notEmptyString('swim_event_id');

        $validator
            ->nonNegativeInteger('event_number')
            ->allowEmptyString('event_number');

        $validator
            ->allowEmptyString('event_letter')
            ->regex('event_letter', '/^[A-Z]$/', __('An event letter is one capital letter, A to Z.'));

        $validator
            ->nonNegativeInteger('age_min')
            ->allowEmptyString('age_min')
            ->nonNegativeInteger('age_max')
            ->allowEmptyString('age_max');

        $validator
            ->boolean('is_open')
            ->allowEmptyString('is_open');

        $validator
            ->nonNegativeInteger('created_by')
            ->allowEmptyString('created_by');

        $validator
            ->nonNegativeInteger('modified_by')
            ->allowEmptyString('modified_by');

        return $validator;
    }

    /** The column has no foreign key, and an event that names none is nowhere on the meet's pages. */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->existsIn('swim_event_id', 'SwimEvents'), ['errorField' => 'swim_event_id']);

        return $rules;
    }
}
