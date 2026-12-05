<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Workouts Model
 *
 * @property \App\Model\Table\ClubWorkoutTypesTable&\Cake\ORM\Association\BelongsTo $ClubWorkoutTypes
 * @property \App\Model\Table\SeasonPracticesTable&\Cake\ORM\Association\HasMany $SeasonPractices
 * @method \App\Model\Entity\ClubWorkout newEmptyEntity()
 * @method \App\Model\Entity\ClubWorkout newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubWorkout> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubWorkout get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubWorkout findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubWorkout patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubWorkout> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubWorkout|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubWorkout saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubWorkout>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubWorkout>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubWorkout>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubWorkout> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubWorkout>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubWorkout>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubWorkout>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubWorkout> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class ClubWorkoutsTable extends Table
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

        $this->setTable('club_workouts');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale' => true,
            'fields' => ['description'],
        ]);

        $this->belongsTo('ClubWorkoutTypes', [
            'foreignKey' => 'club_workout_type_id',
            'joinType' => 'INNER',
        ]);

        $this->hasMany('SeasonPractices', [
            'foreignKey' => 'club_workout_id',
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
            ->nonNegativeInteger('club_workout_type_id')
            ->requirePresence('club_workout_type_id', 'create')
            ->notEmptyString('club_workout_type_id');

        $validator
            ->scalar('workout_json')
            ->requirePresence('workout_json', 'create')
            ->notEmptyString('workout_json');

        $validator
            ->nonNegativeInteger('distance')
            ->requirePresence('distance', 'create')
            ->notEmptyString('distance');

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
        $rules->add($rules->existsIn('club_workout_type_id', 'ClubWorkoutTypes'), ['errorField' => 'club_workout_type_id']);

        return $rules;
    }
}
