<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * SeasonRebateTypes Model
 *
 * @property \App\Model\Table\SeasonRebateRulesTable&\Cake\ORM\Association\HasMany $SeasonRebateRules
 * @property \App\Model\Table\SeasonMembershipRebatesTable&\Cake\ORM\Association\HasMany $SeasonMembershipRebates
 * @method \App\Model\Entity\SeasonRebateType newEmptyEntity()
 * @method \App\Model\Entity\SeasonRebateType newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonRebateType> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SeasonRebateType get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SeasonRebateType findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SeasonRebateType patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonRebateType> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SeasonRebateType|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SeasonRebateType saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonRebateType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonRebateType>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonRebateType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonRebateType> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonRebateType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonRebateType>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonRebateType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonRebateType> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class SeasonRebateTypesTable extends Table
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

        $this->setTable('season_rebate_types');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale' => true,
            'fields' => ['name', 'notes', 'description'],
        ]);

        $this->hasMany('SeasonRebateRules', [
            'foreignKey' => 'season_rebate_type_id',
        ]);

        $this->hasMany('SeasonMembershipRebates', [
            'foreignKey' => 'season_rebate_type_id',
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
            ->scalar('name')
            ->maxLength('name', 100)
            ->requirePresence('name', 'create')
            ->notEmptyString('name');

        $validator
            ->scalar('notes')
            ->allowEmptyString('notes');

        $validator
            ->scalar('code')
            ->maxLength('code', 50)
            ->requirePresence('code', 'create')
            ->notEmptyString('code');

        $validator
            ->boolean('is_percentage')
            ->allowEmptyString('is_percentage');

        $validator
            ->decimal('amount')
            ->requirePresence('amount', 'create')
            ->notEmptyString('amount');

        $validator
            ->decimal('max_amount')
            ->allowEmptyString('max_amount');

        return $validator;
    }
}
