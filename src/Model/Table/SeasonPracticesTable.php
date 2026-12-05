<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Practices Model
 *
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\BelongsTo $Seasons
 * @property \App\Model\Table\PlacesTable&\Cake\ORM\Association\BelongsTo $Places
 * @property \App\Model\Table\ClubWorkoutsTable&\Cake\ORM\Association\BelongsTo $ClubWorkouts
 * @property \App\Model\Table\SeasonPracticeGuestsTable&\Cake\ORM\Association\HasMany $SeasonPracticeGuests
 * @property \App\Model\Table\ClubCoachesTable&\Cake\ORM\Association\BelongsToMany $ClubCoaches
 * @property \App\Model\Table\SeasonMembershipsTable&\Cake\ORM\Association\BelongsToMany $SeasonMemberships
 * @property \App\Model\Table\ClubPracticeGroupsTable&\Cake\ORM\Association\BelongsToMany $ClubPracticeGroups
 * @method \App\Model\Entity\SeasonPractice newEmptyEntity()
 * @method \App\Model\Entity\SeasonPractice newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonPractice> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SeasonPractice get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SeasonPractice findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SeasonPractice patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonPractice> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SeasonPractice|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SeasonPractice saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonPractice>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonPractice>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonPractice>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonPractice> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonPractice>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonPractice>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonPractice>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonPractice> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class SeasonPracticesTable extends Table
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

        $this->setTable('season_practices');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->belongsTo('Seasons', [
            'foreignKey' => 'season_id',
            'joinType' => 'INNER',
        ]);

        $this->belongsTo('Places', [
            'foreignKey' => 'place_id',
            'joinType'   => 'INNER',
        ]);

        $this->belongsTo('ClubWorkouts', [
            'foreignKey' => 'club_workout_id',
        ]);

        $this->hasMany('SeasonPracticeGuests', [
            'foreignKey'       => 'season_practice_id',
            'dependent'        => true,
            'cascadeCallbacks' => true,
        ]);

        $this->belongsToMany('ClubCoaches', [
            'foreignKey'       => 'season_practice_id',
            'targetForeignKey' => 'club_coach_id',
            'joinTable'        => 'club_coaches_season_practices',
            'dependent'        => true,
        ]);

        $this->belongsToMany('SeasonMemberships', [
            'foreignKey'       => 'season_practice_id',
            'targetForeignKey' => 'season_membership_id',
            'joinTable'        => 'season_practices_season_memberships',
            'dependent'        => true,
        ]);

        $this->belongsToMany('ClubPracticeGroups', [
            'through'          => 'ClubPracticeGroupsSeasonPractices',
            'foreignKey'       => 'season_practice_id',
            'targetForeignKey' => 'club_practice_group_id',
            'dependent'        => true,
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
            ->nonNegativeInteger('place_id')
            ->allowEmptyString('place_id');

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
            ->nonNegativeInteger('distance')
            ->allowEmptyString('distance');

        $validator
            ->nonNegativeInteger('attendance')
            ->allowEmptyString('attendance');

        $validator
            ->integer('lane_capacity')
            ->greaterThan('lane_capacity', 0)
            ->allowEmptyString('lane_capacity');

        $validator
            ->boolean('is_cancelled')
            ->allowEmptyString('is_cancelled');

        $validator
            ->boolean('is_not_regular_datetime')
            ->allowEmptyString('is_not_regular_datetime');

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
        $rules->add($rules->existsIn('place_id', 'Places'), ['errorField' => 'place_id']);
        $rules->add($rules->existsIn('club_workout_id', 'ClubWorkouts'), ['errorField' => 'club_workout_id']);

        return $rules;
    }

    //Custom finder methods
    public function findUpcomingPractices(Query $query)
    {
        return $query
            //->select(['id', 'name'])
            ->where(['date >=' => date("Y-m-d")])
            ->orderBy(['SeasonPractices.date' => 'ASC'])
            ->limit(6);
    }
}
