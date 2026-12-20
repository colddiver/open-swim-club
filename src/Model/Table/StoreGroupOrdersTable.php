<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Rule\Given;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * StoreGroupOrders Model
 *
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\BelongsTo $Seasons
 * @property \App\Model\Table\MeetsTable&\Cake\ORM\Association\BelongsTo $Meets
 * @property \App\Model\Table\StoreOrderStatusesTable&\Cake\ORM\Association\BelongsTo $StoreOrderStatuses
 * @property \App\Model\Table\StorePurchaseOrdersTable&\Cake\ORM\Association\HasMany $StorePurchaseOrders
 * @property \App\Model\Table\StoreGroupOrderItemsTable&\Cake\ORM\Association\HasMany $StoreGroupOrderItems
 * @property \App\Model\Table\StoreGroupOrderUserItemsTable&\Cake\ORM\Association\HasMany $StoreGroupOrderUserItems
 * @method \App\Model\Entity\StoreGroupOrder newEmptyEntity()
 * @method \App\Model\Entity\StoreGroupOrder newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreGroupOrder> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\StoreGroupOrder get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\StoreGroupOrder findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\StoreGroupOrder patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreGroupOrder> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\StoreGroupOrder|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\StoreGroupOrder saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\StoreGroupOrder>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreGroupOrder>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreGroupOrder>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreGroupOrder> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreGroupOrder>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreGroupOrder>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreGroupOrder>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreGroupOrder> deleteManyOrFail(iterable $entities, array $options = [])
 */
class StoreGroupOrdersTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('store_group_orders');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->belongsTo('Seasons', ['foreignKey' => 'season_id']);
        $this->belongsTo('Meets', ['foreignKey' => 'meet_id']);
        $this->belongsTo('StoreOrderStatuses', ['foreignKey' => 'store_order_status_id']);
        $this->hasMany('StorePurchaseOrders', ['foreignKey' => 'store_group_order_id']);
        $this->hasMany('StoreGroupOrderItems', [
            'foreignKey' => 'store_group_order_id',
            'dependent'  => true,
        ]);
        $this->hasMany('StoreGroupOrderUserItems', [
            'foreignKey' => 'store_group_order_id',
            'dependent'  => true,
        ]);
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(new Given('deadline'), [
            'errorField' => 'deadline',
            'message' => __d('cake', 'This field is required'),
        ]);
        $rules->add($rules->existsIn('store_order_status_id', 'StoreOrderStatuses'));

        return $rules;
    }
}
