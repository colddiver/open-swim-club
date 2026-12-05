<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * MeetRuleGroups Model
 *
 * @property \App\Model\Table\MeetsTable&\Cake\ORM\Association\BelongsTo $Meets
 * @property \App\Model\Table\MeetSessionsTable&\Cake\ORM\Association\BelongsTo $MeetSessions
 * @property \App\Model\Table\MeetRuleItemsTable&\Cake\ORM\Association\HasMany $MeetRuleItems
 * @method \App\Model\Entity\MeetRuleGroup newEmptyEntity()
 * @method \App\Model\Entity\MeetRuleGroup newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetRuleGroup> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\MeetRuleGroup get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetRuleGroup findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\MeetRuleGroup patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetRuleGroup> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\MeetRuleGroup|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\MeetRuleGroup saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRuleGroup>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRuleGroup>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRuleGroup>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRuleGroup> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRuleGroup>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRuleGroup>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRuleGroup>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRuleGroup> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class MeetRuleGroupsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('meet_rule_groups');
        $this->setDisplayField('description');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->belongsTo('Meets', [
            'foreignKey' => 'meet_id',
        ]);

        $this->belongsTo('MeetSessions', [
            'foreignKey' => 'session_id',
        ]);

        $this->hasMany('MeetRuleItems', [
            'foreignKey'        => 'meet_rule_group_id',
            'dependent'         => true,
            'cascadeCallbacks'  => true,
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('meet_id')
            ->requirePresence('meet_id', 'create')
            ->notEmptyString('meet_id');

        $validator
            ->integer('session_id')
            ->allowEmptyString('session_id');

        $validator
            ->scalar('rule_type')
            ->inList('rule_type', ['max_events', 'max_combos', 'min_events', 'exclusive'])
            ->allowEmptyString('rule_type');

        $validator
            ->scalar('scope')
            ->inList('scope', ['meet', 'session'])
            ->requirePresence('scope', 'create')
            ->notEmptyString('scope');

        $validator
            ->scalar('logic')
            ->inList('logic', ['AND', 'OR', 'NOT', 'XOR'])
            ->requirePresence('logic', 'create')
            ->notEmptyString('logic');

        $validator
            ->integer('min_required')
            ->allowEmptyString('min_required');

        $validator
            ->integer('max_allowed')
            ->allowEmptyString('max_allowed');

        $validator
            ->scalar('description')
            ->maxLength('description', 255)
            ->allowEmptyString('description');

        return $validator;
    }
}
