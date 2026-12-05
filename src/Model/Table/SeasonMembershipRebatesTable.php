<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * SeasonMembershipRebates Model
 *
 * @property \App\Model\Table\SeasonMembershipsTable&\Cake\ORM\Association\BelongsTo $SeasonMemberships
 * @property \App\Model\Table\SeasonRebateTypesTable&\Cake\ORM\Association\BelongsTo $SeasonRebateTypes
 * @method \App\Model\Entity\SeasonMembershipRebate newEmptyEntity()
 * @method \App\Model\Entity\SeasonMembershipRebate newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonMembershipRebate> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SeasonMembershipRebate get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SeasonMembershipRebate findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SeasonMembershipRebate patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SeasonMembershipRebate> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SeasonMembershipRebate|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SeasonMembershipRebate saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembershipRebate>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembershipRebate>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembershipRebate>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembershipRebate> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembershipRebate>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembershipRebate>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SeasonMembershipRebate>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SeasonMembershipRebate> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class SeasonMembershipRebatesTable extends Table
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

        $this->setTable('season_membership_rebates');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->belongsTo('SeasonMemberships', [
            'foreignKey' => 'season_membership_id',
            'bindingKey' => 'id',
        ]);

        $this->belongsTo('SeasonRebateTypes', [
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
            ->uuid('season_membership_id')
            ->requirePresence('season_membership_id', 'create')
            ->notEmptyString('season_membership_id');

        $validator
            ->nonNegativeInteger('season_rebate_type_id')
            ->requirePresence('season_rebate_type_id', 'create')
            ->notEmptyString('season_rebate_type_id');

        $validator
            ->decimal('amount')
            ->requirePresence('amount', 'create')
            ->notEmptyString('amount');

        $validator
            ->scalar('notes')
            ->allowEmptyString('notes');

        return $validator;
    }
}
