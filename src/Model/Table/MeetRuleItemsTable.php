<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * MeetRuleItems Model
 *
 * @property \App\Model\Table\MeetRuleGroupsTable&\Cake\ORM\Association\BelongsTo $MeetRuleGroups
 * @method \App\Model\Entity\MeetRuleItem newEmptyEntity()
 * @method \App\Model\Entity\MeetRuleItem newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetRuleItem> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\MeetRuleItem get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetRuleItem findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\MeetRuleItem patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetRuleItem> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\MeetRuleItem|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\MeetRuleItem saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRuleItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRuleItem>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRuleItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRuleItem> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRuleItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRuleItem>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRuleItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRuleItem> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class MeetRuleItemsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('meet_rule_items');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        // DB column is meet_rule_group_id — must match exactly
        $this->belongsTo('MeetRuleGroups', [
            'foreignKey' => 'meet_rule_group_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('meet_rule_group_id')
            ->requirePresence('meet_rule_group_id', 'create')
            ->notEmptyString('meet_rule_group_id');

        $validator
            ->scalar('item_type')
            ->inList('item_type', ['session_event', 'combo'])
            ->requirePresence('item_type', 'create')
            ->notEmptyString('item_type');

        $validator
            ->integer('item_id')
            ->allowEmptyString('item_id');

        return $validator;
    }
}
