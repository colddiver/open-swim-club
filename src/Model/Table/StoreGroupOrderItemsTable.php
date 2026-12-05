<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * StoreGroupOrderItems Model
 *
 * @property \App\Model\Table\StoreGroupOrdersTable&\Cake\ORM\Association\BelongsTo $StoreGroupOrders
 * @property \App\Model\Table\StoreProductVariantsTable&\Cake\ORM\Association\BelongsTo $StoreProductVariants
 * @method \App\Model\Entity\StoreGroupOrderItem newEmptyEntity()
 * @method \App\Model\Entity\StoreGroupOrderItem newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreGroupOrderItem> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\StoreGroupOrderItem get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\StoreGroupOrderItem findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\StoreGroupOrderItem patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreGroupOrderItem> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\StoreGroupOrderItem|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\StoreGroupOrderItem saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\StoreGroupOrderItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreGroupOrderItem>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreGroupOrderItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreGroupOrderItem> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreGroupOrderItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreGroupOrderItem>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreGroupOrderItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreGroupOrderItem> deleteManyOrFail(iterable $entities, array $options = [])
 */
class StoreGroupOrderItemsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('store_group_order_items');
        $this->setPrimaryKey('id');

        $this->belongsTo('StoreGroupOrders', ['foreignKey' => 'store_group_order_id']);
        $this->belongsTo('StoreProductVariants', ['foreignKey' => 'store_product_variant_id']);
    }
}
