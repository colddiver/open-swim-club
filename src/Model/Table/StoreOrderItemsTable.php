<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * StoreOrderItems Model
 *
 * @property \App\Model\Table\StoreOrdersTable&\Cake\ORM\Association\BelongsTo $StoreOrders
 * @property \App\Model\Table\StoreProductVariantsTable&\Cake\ORM\Association\BelongsTo $StoreProductVariants
 * @method \App\Model\Entity\StoreOrderItem newEmptyEntity()
 * @method \App\Model\Entity\StoreOrderItem newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreOrderItem> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\StoreOrderItem get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\StoreOrderItem findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\StoreOrderItem patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreOrderItem> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\StoreOrderItem|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\StoreOrderItem saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\StoreOrderItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreOrderItem>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreOrderItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreOrderItem> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreOrderItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreOrderItem>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreOrderItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreOrderItem> deleteManyOrFail(iterable $entities, array $options = [])
 */
class StoreOrderItemsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('store_order_items');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->belongsTo('StoreOrders', ['foreignKey' => 'store_order_id']);
        $this->belongsTo('StoreProductVariants', ['foreignKey' => 'store_product_variant_id']);
    }
}
