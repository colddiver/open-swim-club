<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * MeetSessions Model
 *
 * @property \App\Model\Table\MeetsTable&\Cake\ORM\Association\BelongsTo $Meets
 * @property \App\Model\Table\PlacesTable&\Cake\ORM\Association\BelongsTo $Places
 * @property \App\Model\Table\PlacesTable&\Cake\ORM\Association\BelongsTo $TechMeetingPlaces
 * @property \App\Model\Table\SwimCoursesTable&\Cake\ORM\Association\BelongsTo $SwimCourses
 * @property \App\Model\Table\MeetSessionEventsTable&\Cake\ORM\Association\HasMany $MeetSessionEvents
 * @property \App\Model\Table\MeetSessionRoleRequirementsTable&\Cake\ORM\Association\HasMany $MeetSessionRoleRequirements
 * @property \App\Model\Table\MeetVolunteerAssignmentsTable&\Cake\ORM\Association\HasMany $MeetVolunteerAssignments
 * @property \App\Model\Table\MeetEventCombosTable&\Cake\ORM\Association\HasMany $MeetEventCombos
 * @method \App\Model\Entity\MeetSession newEmptyEntity()
 * @method \App\Model\Entity\MeetSession newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetSession> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\MeetSession get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetSession findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\MeetSession patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetSession> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\MeetSession|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\MeetSession saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSession>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSession>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSession>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSession> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSession>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSession>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetSession>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetSession> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class MeetSessionsTable extends Table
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

        $this->setTable('meet_sessions');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale' => true,
            'fields' => ['name', 'event_notes', 'additional_instructions'],
        ]);

        $this->belongsTo('Meets', [
            'foreignKey' => 'meet_id',
        ]);

        $this->belongsTo('Places', [
            'foreignKey' => 'place_id',
        ]);
        $this->belongsTo('TechMeetingPlaces', [
            'className'  => 'Places',
            'foreignKey' => 'tech_meeting_place_id',
        ]);

        $this->belongsTo('SwimCourses', [
            'foreignKey' => 'swim_course_id',
        ]);

        $this->hasMany('MeetSessionEvents', [
            'foreignKey' => 'meet_session_id',
            'dependent' => true,
            'cascadeCallbacks' => true,
        ]);

        $this->hasMany('MeetSessionRoleRequirements', [
            'foreignKey' => 'meet_session_id',
        ]);

        $this->hasMany('MeetVolunteerAssignments', [
            'foreignKey' => 'meet_session_id',
        ]);

        $this->hasMany('MeetEventCombos', [
            'foreignKey' => 'meet_session_id',
            'dependent' => true,
            'cascadeCallbacks' => true,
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
            ->nonNegativeInteger('meet_id')
            ->requirePresence('meet_id', 'create')
            ->notEmptyString('meet_id');

        $validator
            ->date('date')
            ->allowEmptyDate('date');

        $validator
            ->time('start_time')
            ->allowEmptyTime('start_time');

        $validator
            ->time('end_time')
            ->allowEmptyTime('end_time');

        $validator
            ->time('warm_up_start_time')
            ->allowEmptyTime('warm_up_start_time');

        $validator
            ->time('warm_up_end_time')
            ->allowEmptyTime('warm_up_end_time');

        $validator
            ->nonNegativeInteger('place_id')
            ->allowEmptyString('place_id');

        $validator
            ->decimal('place_hourly_cost')
            ->allowEmptyString('place_hourly_cost');

        $validator
            ->nonNegativeInteger('created_by')
            ->allowEmptyString('created_by');

        $validator
            ->nonNegativeInteger('modified_by')
            ->allowEmptyString('modified_by');

        return $validator;
    }
}
