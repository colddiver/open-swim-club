<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\I18n\Date;
use Cake\I18n\Time;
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

        // Not an inner join: a practice whose place is not chosen yet is still on the schedule.
        $this->belongsTo('Places', ['foreignKey' => 'place_id']);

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
     * A practice moved to another day, time or place keeps a note of the slot it had, so that
     * regenerating the season's schedule neither moves it back nor makes the usual one beside it.
     * Moved back, it is an ordinary practice again.
     *
     * @param \Cake\Event\EventInterface<\Cake\ORM\Table> $event
     * @param \Cake\Datasource\EntityInterface $practice
     */
    public function beforeSave(EventInterface $event, EntityInterface $practice): void
    {
        $fields = ['date', 'start_time', 'end_time', 'place_id'];
        if ($practice->isNew() || array_filter($fields, $practice->isDirty(...)) === []) {
            return;
        }

        $text = fn(mixed $value): string => match (true) {
            $value instanceof Date => $value->format('Y-m-d'),
            $value instanceof Time => $value->format('H:i'),
            default => (string)$value,
        };
        $wasMoved = $practice->get('regular_date') !== null;
        $regular = [];
        $moved = false;
        foreach ($fields as $field) {
            $value = $wasMoved ? $practice->get('regular_' . $field) : $practice->getOriginal($field);
            $regular['regular_' . $field] = $value;
            $moved = $moved || $text($value) !== $text($practice->get($field));
        }

        if ($moved || $wasMoved) {
            $practice->patch($moved ? $regular : array_fill_keys(array_keys($regular), null), ['guard' => false]);
        }
    }

    /**
     * The practices that are not where the schedule puts them: moved, or marked as an irregular time.
     *
     * @return array<string, mixed> Conditions
     */
    public static function offScheduleConditions(): array
    {
        return ['OR' => [
            'SeasonPractices.regular_date IS NOT' => null,
            'SeasonPractices.is_not_regular_datetime' => true,
        ]];
    }

    /**
     * The others: the ones the season's schedule can be read back from.
     *
     * @return array<string, mixed> Conditions
     */
    public static function onScheduleConditions(): array
    {
        return [
            'SeasonPractices.regular_date IS' => null,
            'OR' => [
                'SeasonPractices.is_not_regular_datetime IS' => null,
                'SeasonPractices.is_not_regular_datetime' => false,
            ],
        ];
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
            ->notEmptyString('is_cancelled');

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
