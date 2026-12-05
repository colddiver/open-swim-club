<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * ClubExpenses Model
 *
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\BelongsTo $Seasons
 * @property \App\Model\Table\ClubExpenseTypesTable&\Cake\ORM\Association\BelongsTo $ClubExpenseTypes
 * @property \App\Model\Table\PaymentsTable&\Cake\ORM\Association\BelongsTo $Payments
 * @method \App\Model\Entity\ClubExpense newEmptyEntity()
 * @method \App\Model\Entity\ClubExpense newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubExpense> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubExpense get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubExpense findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubExpense patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubExpense> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubExpense|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubExpense saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubExpense>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExpense>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubExpense>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExpense> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubExpense>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExpense>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubExpense>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubExpense> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class ClubExpensesTable extends Table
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

        $this->setTable('club_expenses');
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

        // The owner is named by (model, foreign_key) rather than assumed, so a
        // meet or the store can own a row too. The condition keeps this join from
        // matching a meet id against a season id by coincidence.
        $this->belongsTo('Seasons', [
            'foreignKey' => 'foreign_key',
            'conditions' => ['ClubExpenses.model' => 'Seasons'],
            'joinType' => 'LEFT',
        ]);

        $this->belongsTo('ClubExpenseTypes', [
            'foreignKey' => 'club_expense_type_id',
        ]);

        $this->belongsTo('Payments', [
            'foreignKey' => 'payment_id',
            'joinType'   => 'LEFT',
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
            ->scalar('model')
            ->maxLength('model', 50)
            ->requirePresence('model', 'create')
            ->notEmptyString('model', __('Say what this belongs to.'));

        // Null is legitimate: a whole domain can own a row, as the store does for
        // costs that belong to no single product.
        $validator
            ->scalar('foreign_key')
            ->maxLength('foreign_key', 36)
            ->allowEmptyString('foreign_key');

        $validator
            ->nonNegativeInteger('club_expense_type_id')
            ->requirePresence('club_expense_type_id', 'create')
            ->notEmptyString('club_expense_type_id');

        $validator
            ->numeric('amount')
            ->requirePresence('amount', 'create')
            ->notEmptyString('amount');

        $validator
            ->date('date')
            ->requirePresence('date', 'create')
            ->notEmptyDate('date');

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
        // A season-owned row must name a season that exists; rows owned by
        // anything else are checked by whatever owns them.
        $rules->add(
            function ($entity) {
                if ($entity->get('model') !== 'Seasons') {
                    return true;
                }

                return $this->getAssociation('Seasons')->getTarget()
                    ->exists(['Seasons.id' => (int)$entity->get('foreign_key')]);
            },
            'seasonExists',
            ['errorField' => 'foreign_key', 'message' => __('That season does not exist.')]
        );
        $rules->add($rules->existsIn('club_expense_type_id', 'ClubExpenseTypes'), ['errorField' => 'club_expense_type_id']);

        return $rules;
    }

    /**
     * Rows belonging to one owner -- a season, a meet, the store.
     *
     * `foreign_key` is null where a whole domain owns the row rather than a
     * particular record, which is how the store holds costs that belong to no
     * single product.
     */
    public function findForOwner(\Cake\ORM\Query\SelectQuery $query, string $model, int|string|null $foreignKey = null): \Cake\ORM\Query\SelectQuery
    {
        $alias = $this->getAlias();
        $query->where([$alias . '.model' => $model]);

        return $foreignKey === null
            ? $query->where([$alias . '.foreign_key IS' => null])
            : $query->where([$alias . '.foreign_key' => (string)$foreignKey]);
    }
}
