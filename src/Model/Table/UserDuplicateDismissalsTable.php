<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * UserDuplicateDismissals Model
 *
 * Pairs of accounts somebody has ruled are two different people, so the duplicate finder stops
 * suggesting them. The pair is stored with the smaller id first, which is what lets the unique
 * index (and the rule below) treat (a, b) and (b, a) as the same decision.
 *
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $UserA
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $UserB
 * @method \App\Model\Entity\UserDuplicateDismissal newEmptyEntity()
 * @method \App\Model\Entity\UserDuplicateDismissal newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\UserDuplicateDismissal> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\UserDuplicateDismissal get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\UserDuplicateDismissal findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\UserDuplicateDismissal patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\UserDuplicateDismissal> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\UserDuplicateDismissal|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\UserDuplicateDismissal saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\UserDuplicateDismissal>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\UserDuplicateDismissal>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\UserDuplicateDismissal>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\UserDuplicateDismissal> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\UserDuplicateDismissal>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\UserDuplicateDismissal>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\UserDuplicateDismissal>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\UserDuplicateDismissal> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class UserDuplicateDismissalsTable extends Table
{
    /**
     * Initialize method
     *
     * @param array<string, mixed> $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('user_duplicate_dismissals');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        // A decision is made once and never edited: there is a `created` and a `created_by`,
        // and no `modified` or `modified_by` to stamp.
        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt', ['modified_by' => false]);

        $this->belongsTo('UserA', [
            'className' => 'Users',
            'foreignKey' => 'user_a_id',
            'joinType' => 'INNER',
        ]);
        $this->belongsTo('UserB', [
            'className' => 'Users',
            'foreignKey' => 'user_b_id',
            'joinType' => 'INNER',
        ]);
    }

    /**
     * Default validation rules.
     *
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('user_a_id')
            ->maxLength('user_a_id', 36)
            ->requirePresence('user_a_id', 'create')
            ->notEmptyString('user_a_id');

        $validator
            ->scalar('user_b_id')
            ->maxLength('user_b_id', 36)
            ->requirePresence('user_b_id', 'create')
            ->notEmptyString('user_b_id');

        $validator
            ->scalar('note')
            ->maxLength('note', 255)
            ->allowEmptyString('note');

        return $validator;
    }

    /**
     * Both accounts exist, and a pair is ruled on once.
     *
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['user_a_id', 'user_b_id']), ['errorField' => 'user_b_id']);
        $rules->add($rules->existsIn('user_a_id', 'UserA'), ['errorField' => 'user_a_id']);
        $rules->add($rules->existsIn('user_b_id', 'UserB'), ['errorField' => 'user_b_id']);

        return $rules;
    }
}
