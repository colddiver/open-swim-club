<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * SeasonRebateRules Model
 *
 * @property \App\Model\Table\SeasonRebateTypesTable&\Cake\ORM\Association\BelongsTo $SeasonRebateTypes
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\BelongsTo $Seasons
 * @method \App\Model\Entity\SeasonRebateRule newEmptyEntity()
 * @method \App\Model\Entity\SeasonRebateRule newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonRebateRule> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SeasonRebateRule get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SeasonRebateRule findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SeasonRebateRule patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonRebateRule> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SeasonRebateRule|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SeasonRebateRule saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonRebateRule>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonRebateRule>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonRebateRule>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonRebateRule> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonRebateRule>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonRebateRule>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonRebateRule>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonRebateRule> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class SeasonRebateRulesTable extends Table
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

        $this->setTable('season_rebate_rules');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('SeasonRebateTypes', [
            'foreignKey' => 'season_rebate_type_id',
        ]);

        $this->belongsTo('Seasons', [
            'foreignKey' => 'season_id',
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
            ->nonNegativeInteger('season_rebate_type_id')
            ->requirePresence('season_rebate_type_id', 'create')
            ->notEmptyString('season_rebate_type_id');

        $validator
            ->nonNegativeInteger('season_id')
            ->allowEmptyString('season_id');

        $validator
            ->nonNegativeInteger('min_family_members')
            ->allowEmptyString('min_family_members');

        $validator
            ->nonNegativeInteger('min_age')
            ->allowEmptyString('min_age');

        $validator
            ->nonNegativeInteger('max_age')
            ->allowEmptyString('max_age');

        $validator
            ->boolean('requires_student_status')
            ->allowEmptyString('requires_student_status');

        $validator
            ->boolean('requires_senior_status')
            ->allowEmptyString('requires_senior_status');

        return $validator;
    }
}
