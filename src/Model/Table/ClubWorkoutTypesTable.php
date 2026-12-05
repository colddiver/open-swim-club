<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * WorkoutTypes Model
 *
 * @property \App\Model\Table\ClubWorkoutsTable&\Cake\ORM\Association\HasMany $ClubWorkouts
 * @method \App\Model\Entity\ClubWorkoutType newEmptyEntity()
 * @method \App\Model\Entity\ClubWorkoutType newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubWorkoutType> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubWorkoutType get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubWorkoutType findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubWorkoutType patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubWorkoutType> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubWorkoutType|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubWorkoutType saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubWorkoutType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubWorkoutType>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubWorkoutType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubWorkoutType> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubWorkoutType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubWorkoutType>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubWorkoutType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubWorkoutType> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class ClubWorkoutTypesTable extends Table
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

        $this->setTable('club_workout_types');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale' => true,
            'fields' => ['name', 'description'],
        ]);

        $this->hasMany('ClubWorkouts', [
            'foreignKey' => 'club_workout_type_id',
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
            ->nonNegativeInteger('created_by')
            ->allowEmptyString('created_by');

        $validator
            ->nonNegativeInteger('modified_by')
            ->allowEmptyString('modified_by');

        return $validator;
    }
}
