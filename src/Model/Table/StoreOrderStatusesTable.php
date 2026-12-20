<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * StoreOrderStatuses Model
 *
 * @property \App\Model\Table\StoreOrdersTable&\Cake\ORM\Association\HasMany $StoreOrders
 * @property \App\Model\Table\StoreGroupOrdersTable&\Cake\ORM\Association\HasMany $StoreGroupOrders
 * @method \App\Model\Entity\StoreOrderStatus newEmptyEntity()
 * @method \App\Model\Entity\StoreOrderStatus newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreOrderStatus> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\StoreOrderStatus get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\StoreOrderStatus findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\StoreOrderStatus patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreOrderStatus> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\StoreOrderStatus|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\StoreOrderStatus saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\StoreOrderStatus>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreOrderStatus>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreOrderStatus>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreOrderStatus> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreOrderStatus>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreOrderStatus>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreOrderStatus>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreOrderStatus> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class StoreOrderStatusesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('store_order_statuses');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Translate', [
            'strategyClass'    => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale'   => true,
            'fields'           => ['name'],
        ]);

        $this->hasMany('StoreOrders', ['foreignKey' => 'store_order_status_id']);
        $this->hasMany('StoreGroupOrders', ['foreignKey' => 'store_order_status_id']);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator->boolean('applies_to_individual_orders');
        $validator->boolean('applies_to_group_orders');

        return $validator;
    }

    /**
     * Resolve a status id from its stable code.
     *
     * The manager screens used to hard-code ids, which pointed at statuses this
     * database never had -- finished orders showed as active and the colours ran
     * backwards. Matching on the code is what stops that recurring.
     */
    public function idForCode(string $code): ?int
    {
        static $cache = [];
        if (array_key_exists($code, $cache)) {
            return $cache[$code];
        }
        $row = $this->find()
            ->select(['StoreOrderStatuses.id'])
            ->where(['StoreOrderStatuses.code' => $code])
            ->first();

        return $cache[$code] = $row?->id;
    }

    /** All statuses as [id => code], for a screen deciding how to paint a row. */
    public function codesById(): array
    {
        static $map = null;

        return $map ??= $this->find()
            ->select(['StoreOrderStatuses.id', 'StoreOrderStatuses.code'])
            ->all()->combine('id', 'code')->toArray();
    }
}
