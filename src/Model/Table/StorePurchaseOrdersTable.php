<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * A restock: what the club ordered, from whom, and what it cost all in.
 *
 * @property \App\Model\Table\StorePurchaseOrderItemsTable&\Cake\ORM\Association\HasMany $StorePurchaseOrderItems
 * @property \App\Model\Table\ClubExpensesTable&\Cake\ORM\Association\BelongsTo $ClubExpenses
 * @property \App\Model\Table\StoreGroupOrdersTable&\Cake\ORM\Association\BelongsTo $StoreGroupOrders
 * @method \App\Model\Entity\StorePurchaseOrder newEmptyEntity()
 * @method \App\Model\Entity\StorePurchaseOrder newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\StorePurchaseOrder> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\StorePurchaseOrder get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\StorePurchaseOrder findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\StorePurchaseOrder patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\StorePurchaseOrder> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\StorePurchaseOrder|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\StorePurchaseOrder saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\StorePurchaseOrder>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StorePurchaseOrder>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StorePurchaseOrder>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StorePurchaseOrder> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StorePurchaseOrder>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StorePurchaseOrder>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StorePurchaseOrder>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StorePurchaseOrder> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class StorePurchaseOrdersTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('store_purchase_orders');
        $this->setDisplayField('reference');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->hasMany('StorePurchaseOrderItems', [
            'foreignKey' => 'store_purchase_order_id',
            'dependent'  => true,
        ]);

        $this->belongsTo('ClubExpenses', ['foreignKey' => 'club_expense_id']);
        // Set when the restock was raised from a group order; most are not.
        $this->belongsTo('StoreGroupOrders', ['foreignKey' => 'store_group_order_id']);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->date('ordered_on')
            ->requirePresence('ordered_on', 'create')
            ->notEmptyDate('ordered_on');

        $validator->date('received_on')->allowEmptyDate('received_on');

        foreach (['tax_amount', 'shipping_amount'] as $field) {
            $validator
                ->decimal($field)
                ->greaterThanOrEqual($field, 0, __('This cannot be negative.'))
                ->allowEmptyString($field);
        }

        $validator->scalar('supplier')->maxLength('supplier', 200)->allowEmptyString('supplier');
        $validator->scalar('reference')->maxLength('reference', 100)->allowEmptyString('reference');
        $validator->scalar('notes')->allowEmptyString('notes');

        return $validator;
    }
}
