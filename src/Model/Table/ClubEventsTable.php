<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Rule\AllowedAddress;
use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Events Model
 *
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\BelongsTo $Seasons
 * @property \App\Model\Table\ClubEventTypesTable&\Cake\ORM\Association\BelongsTo $ClubEventTypes
 * @property \App\Model\Table\ClubCommitteesTable&\Cake\ORM\Association\BelongsTo $ClubCommittees
 * @property \App\Model\Table\ClubCommitteeObjectivesTable&\Cake\ORM\Association\BelongsTo $ClubCommitteeObjectives
 * @property \App\Model\Table\ClubEventParticipantsTable&\Cake\ORM\Association\HasMany $ClubEventParticipants
 * @property \App\Model\Table\PlacesTable&\Cake\ORM\Association\BelongsTo $Places
 * @property \App\Model\Table\EmailLogClubEventsTable&\Cake\ORM\Association\HasMany $EmailLogClubEvents
 * @method \App\Model\Entity\ClubEvent newEmptyEntity()
 * @method \App\Model\Entity\ClubEvent newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubEvent> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubEvent get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubEvent findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubEvent patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubEvent> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubEvent|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubEvent saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubEvent>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubEvent> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubEvent>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubEvent> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class ClubEventsTable extends Table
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

        $this->setTable('club_events');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'ContentTranslations',
            'fallbackLocale' => true,
            'fields' => ['name', 'description', 'url'],
        ]);

        $this->belongsTo('Seasons', [
            'foreignKey' => 'season_id',
            'joinType' => 'INNER',
        ]);

        $this->belongsTo('ClubEventTypes', [
            'foreignKey' => 'club_event_type_id',
            'joinType' => 'INNER',
        ]);

        $this->belongsTo('ClubCommittees', [
            'foreignKey' => 'club_committee_id',
        ]);

        $this->belongsTo('ClubCommitteeObjectives', [
            'foreignKey' => 'club_committee_objective_id',
        ]);

        $this->hasMany('ClubEventParticipants', [
            'foreignKey'       => 'club_event_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->belongsTo('Places', [
            'foreignKey' => 'place_id',
        ]);

        // The group emails that announced this event.
        $this->hasMany('EmailLogClubEvents', [
            'foreignKey' => 'club_event_id',
            'dependent'  => true,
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
            ->nonNegativeInteger('season_id')
            ->requirePresence('season_id', 'create')
            ->notEmptyString('season_id');

        $validator
            ->nonNegativeInteger('club_event_type_id')
            ->requirePresence('club_event_type_id', 'create')
            ->notEmptyString('club_event_type_id');

        $validator
            ->date('date')
            ->requirePresence('date', 'create')
            ->notEmptyDate('date');

        $validator
            ->time('start_time')
            ->requirePresence('start_time', 'create')
            ->notEmptyTime('start_time');

        $validator
            ->time('end_time')
            ->requirePresence('end_time', 'create')
            ->notEmptyTime('end_time');

        $validator
            ->boolean('requires_travel')
            ->allowEmptyString('requires_travel');

        $validator
            ->boolean('is_tentative')
            ->allowEmptyString('is_tentative');

        $validator
            ->scalar('legacy_location')
            ->maxLength('legacy_location', 100)
            ->allowEmptyString('legacy_location');

        $validator
            ->scalar('url')
            ->maxLength('url', 200)
            ->allowEmptyString('url');

        $validator
            ->numeric('cost')
            ->allowEmptyString('cost');

        $validator
            ->boolean('is_submitted')
            ->allowEmptyString('is_submitted');

        $validator
            ->boolean('is_approved')
            ->allowEmptyString('is_approved');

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
        $rules->add($rules->existsIn('season_id', 'Seasons'), ['errorField' => 'season_id']);
        $rules->add($rules->existsIn('club_event_type_id', 'ClubEventTypes'), ['errorField' => 'club_event_type_id']);
        $rules->add($rules->existsIn('club_committee_id', 'ClubCommittees'), ['errorField' => 'club_committee_id']);
        $rules->add($rules->existsIn('club_committee_objective_id', 'ClubCommitteeObjectives'), ['errorField' => 'club_committee_objective_id']);
        $rules->add(new AllowedAddress('url'), 'urlIsAnAddress', [
            'errorField' => 'url',
            'message' => __('Use a web address that starts with https://.'),
        ]);

        return $rules;
    }
}
