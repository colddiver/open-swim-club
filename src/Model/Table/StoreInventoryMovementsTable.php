<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * StoreInventoryMovements Model
 *
 * @property \App\Model\Table\StoreProductVariantsTable&\Cake\ORM\Association\BelongsTo $StoreProductVariants
 * @property \App\Model\Table\StoreInventoryMovementReasonsTable&\Cake\ORM\Association\BelongsTo $StoreInventoryMovementReasons
 * @method \App\Model\Entity\StoreInventoryMovement newEmptyEntity()
 * @method \App\Model\Entity\StoreInventoryMovement newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreInventoryMovement> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\StoreInventoryMovement get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\StoreInventoryMovement findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\StoreInventoryMovement patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreInventoryMovement> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\StoreInventoryMovement|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\StoreInventoryMovement saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\StoreInventoryMovement>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreInventoryMovement>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreInventoryMovement>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreInventoryMovement> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreInventoryMovement>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreInventoryMovement>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreInventoryMovement>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreInventoryMovement> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class StoreInventoryMovementsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('store_inventory_movements');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('StoreProductVariants', ['foreignKey' => 'store_product_variant_id']);
        $this->belongsTo('StoreInventoryMovementReasons', ['foreignKey' => 'store_inventory_movement_reason_id']);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('store_product_variant_id')
            ->notEmptyString('store_product_variant_id');

        $validator
            ->integer('change_amount')
            ->notEmptyString('change_amount');

        $validator
            ->integer('store_inventory_movement_reason_id')
            ->notEmptyString('store_inventory_movement_reason_id');

        return $validator;
    }
}
