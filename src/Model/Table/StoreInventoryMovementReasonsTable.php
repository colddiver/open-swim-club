<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * StoreInventoryMovementReasons Model
 *
 * @property \App\Model\Table\StoreInventoryMovementsTable&\Cake\ORM\Association\HasMany $StoreInventoryMovements
 * @method \App\Model\Entity\StoreInventoryMovementReason newEmptyEntity()
 * @method \App\Model\Entity\StoreInventoryMovementReason newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreInventoryMovementReason> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\StoreInventoryMovementReason get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\StoreInventoryMovementReason findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\StoreInventoryMovementReason patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreInventoryMovementReason> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\StoreInventoryMovementReason|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\StoreInventoryMovementReason saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\StoreInventoryMovementReason>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreInventoryMovementReason>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreInventoryMovementReason>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreInventoryMovementReason> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreInventoryMovementReason>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreInventoryMovementReason>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreInventoryMovementReason>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreInventoryMovementReason> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class StoreInventoryMovementReasonsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('store_inventory_movement_reasons');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('Translate', [
            'strategyClass'    => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale'   => true,
            'fields'           => ['name'],
        ]);

        $this->hasMany('StoreInventoryMovements', [
            'foreignKey' => 'store_inventory_movement_reason_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        return $validator;
    }

    /**
     * Resolve a reason's id from its stable code.
     *
     * Qualified throughout: the Translate behaviour joins content_translations,
     * which has an `id` of its own, and an unqualified one is ambiguous in SQL.
     */
    public function idForCode(string $code): ?int
    {
        static $cache = [];
        if (array_key_exists($code, $cache)) {
            return $cache[$code];
        }
        $row = $this->find()
            ->select(['StoreInventoryMovementReasons.id'])
            ->where(['StoreInventoryMovementReasons.code' => $code])
            ->first();

        return $cache[$code] = $row?->id;
    }
}
