<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * One product on a restock, at the price the supplier charged for it before
 * tax and shipping are shared out.
 *
 * @property \App\Model\Table\StorePurchaseOrdersTable&\Cake\ORM\Association\BelongsTo $StorePurchaseOrders
 * @property \App\Model\Table\StoreProductVariantsTable&\Cake\ORM\Association\BelongsTo $StoreProductVariants
 * @method \App\Model\Entity\StorePurchaseOrderItem newEmptyEntity()
 * @method \App\Model\Entity\StorePurchaseOrderItem newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\StorePurchaseOrderItem> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\StorePurchaseOrderItem get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\StorePurchaseOrderItem findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\StorePurchaseOrderItem patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\StorePurchaseOrderItem> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\StorePurchaseOrderItem|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\StorePurchaseOrderItem saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\StorePurchaseOrderItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StorePurchaseOrderItem>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StorePurchaseOrderItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StorePurchaseOrderItem> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StorePurchaseOrderItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StorePurchaseOrderItem>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StorePurchaseOrderItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StorePurchaseOrderItem> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class StorePurchaseOrderItemsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('store_purchase_order_items');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('StorePurchaseOrders', [
            'foreignKey' => 'store_purchase_order_id',
            'joinType'   => 'INNER',
        ]);

        $this->belongsTo('StoreProductVariants', [
            'foreignKey' => 'store_product_variant_id',
            'joinType'   => 'INNER',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('quantity')
            ->greaterThan('quantity', 0, __('Order at least one.'))
            ->requirePresence('quantity', 'create');

        $validator
            ->decimal('unit_cost')
            ->greaterThanOrEqual('unit_cost', 0, __('This cannot be negative.'))
            ->requirePresence('unit_cost', 'create');

        return $validator;
    }
}
