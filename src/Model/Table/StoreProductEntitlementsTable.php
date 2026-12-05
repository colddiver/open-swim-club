<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * StoreProductEntitlements model — per-product "who can order" restrictions.
 *
 * @property \App\Model\Table\StoreProductsTable&\Cake\ORM\Association\BelongsTo $StoreProducts
 * @method \App\Model\Entity\StoreProductEntitlement newEmptyEntity()
 * @method \App\Model\Entity\StoreProductEntitlement newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreProductEntitlement> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\StoreProductEntitlement get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\StoreProductEntitlement findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\StoreProductEntitlement patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreProductEntitlement> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\StoreProductEntitlement|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\StoreProductEntitlement saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\StoreProductEntitlement>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreProductEntitlement>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreProductEntitlement>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreProductEntitlement> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreProductEntitlement>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreProductEntitlement>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreProductEntitlement>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreProductEntitlement> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class StoreProductEntitlementsTable extends Table
{
    /** The audiences a product can be limited to (mapped to User virtuals). */
    public const AUDIENCES = ['member', 'coach', 'executive'];

    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('store_product_entitlements');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');

        $this->belongsTo('StoreProducts', [
            'foreignKey' => 'store_product_id',
            'joinType'   => 'INNER',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('store_product_id')
            ->requirePresence('store_product_id', 'create')
            ->notEmptyString('store_product_id');

        $validator
            ->scalar('audience')
            ->inList('audience', self::AUDIENCES, __('Invalid audience.'))
            ->requirePresence('audience', 'create')
            ->notEmptyString('audience');

        return $validator;
    }
}
