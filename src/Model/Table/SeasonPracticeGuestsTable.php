<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * PracticeGuests Model
 *
 * @property \App\Model\Table\SeasonPracticesTable&\Cake\ORM\Association\BelongsTo $SeasonPractices
 * @method \App\Model\Entity\SeasonPracticeGuest newEmptyEntity()
 * @method \App\Model\Entity\SeasonPracticeGuest newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonPracticeGuest> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SeasonPracticeGuest get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SeasonPracticeGuest findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SeasonPracticeGuest patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonPracticeGuest> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SeasonPracticeGuest|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SeasonPracticeGuest saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonPracticeGuest>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonPracticeGuest>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonPracticeGuest>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonPracticeGuest> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonPracticeGuest>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonPracticeGuest>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonPracticeGuest>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonPracticeGuest> deleteManyOrFail(iterable $entities, array $options = [])
 */
class SeasonPracticeGuestsTable extends Table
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

        $this->setTable('season_practice_guests');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->belongsTo('SeasonPractices', [
            'foreignKey' => 'season_practice_id',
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
            ->scalar('name')
            ->maxLength('name', 200)
            ->requirePresence('name', 'create')
            ->notEmptyString('name');

        // Nullable on purpose: "they were here, I do not know which lane" is a real answer, and
        // the alternative is the attendance not being recorded at all.
        $validator
            ->nonNegativeInteger('lane')
            ->allowEmptyString('lane');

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
        $rules->add($rules->existsIn('season_practice_id', 'SeasonPractices'), ['errorField' => 'season_practice_id']);

        return $rules;
    }
}
