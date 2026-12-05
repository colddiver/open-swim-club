<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * StoreGroupOrderUserItems Model
 *
 * @property \App\Model\Table\StoreGroupOrdersTable&\Cake\ORM\Association\BelongsTo $StoreGroupOrders
 * @property \App\Model\Table\StoreProductVariantsTable&\Cake\ORM\Association\BelongsTo $StoreProductVariants
 * @property \App\Model\Table\MeetSwimmerRegistrationsTable&\Cake\ORM\Association\BelongsTo $MeetSwimmerRegistrations
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @method \App\Model\Entity\StoreGroupOrderUserItem newEmptyEntity()
 * @method \App\Model\Entity\StoreGroupOrderUserItem newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreGroupOrderUserItem> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\StoreGroupOrderUserItem get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\StoreGroupOrderUserItem findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\StoreGroupOrderUserItem patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreGroupOrderUserItem> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\StoreGroupOrderUserItem|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\StoreGroupOrderUserItem saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\StoreGroupOrderUserItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreGroupOrderUserItem>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreGroupOrderUserItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreGroupOrderUserItem> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreGroupOrderUserItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreGroupOrderUserItem>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreGroupOrderUserItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreGroupOrderUserItem> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class StoreGroupOrderUserItemsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('store_group_order_user_items');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsTo('StoreGroupOrders',          ['foreignKey' => 'store_group_order_id']);
        $this->belongsTo('StoreProductVariants',      ['foreignKey' => 'store_product_variant_id']);
        $this->belongsTo('MeetSwimmerRegistrations',  ['foreignKey' => 'meet_swimmer_registration_id']);
        $this->belongsTo('Users',                     ['foreignKey' => 'user_id']);
    }
}
