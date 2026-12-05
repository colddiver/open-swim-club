<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * StoreOrders Model
 *
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\BelongsTo $Seasons
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @property \App\Model\Table\MeetSwimmerRegistrationsTable&\Cake\ORM\Association\BelongsTo $MeetSwimmerRegistrations
 * @property \App\Model\Table\SeasonMembershipsTable&\Cake\ORM\Association\BelongsTo $SeasonMemberships
 * @property \App\Model\Table\StoreOrderStatusesTable&\Cake\ORM\Association\BelongsTo $StoreOrderStatuses
 * @property \App\Model\Table\StoreOrderItemsTable&\Cake\ORM\Association\HasMany $StoreOrderItems
 * @method \App\Model\Entity\StoreOrder newEmptyEntity()
 * @method \App\Model\Entity\StoreOrder newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreOrder> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\StoreOrder get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\StoreOrder findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\StoreOrder patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreOrder> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\StoreOrder|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\StoreOrder saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\StoreOrder>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreOrder>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreOrder>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreOrder> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreOrder>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreOrder>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreOrder>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreOrder> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class StoreOrdersTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('store_orders');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');

        $this->belongsTo('Seasons', [
            'foreignKey' => 'season_id',
            'joinType'   => 'INNER',
        ]);
        // LEFT, not INNER: an order bought with a meet entry can belong to
        // somebody who has no account here, and the entry names them instead.
        $this->belongsTo('Users', [
            'foreignKey' => 'user_id',
        ]);
        $this->belongsTo('MeetSwimmerRegistrations', [
            'foreignKey' => 'meet_swimmer_registration_id',
        ]);
        $this->belongsTo('SeasonMemberships', [
            'foreignKey' => 'season_membership_id',
        ]);
        $this->belongsTo('StoreOrderStatuses', [
            'foreignKey' => 'store_order_status_id',
        ]);
        $this->hasMany('StoreOrderItems', [
            'foreignKey' => 'store_order_id',
            'dependent'  => true,
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('user_id')
            ->allowEmptyString('user_id');

        $validator
            ->nonNegativeInteger('season_id')
            ->requirePresence('season_id', 'create')
            ->notEmptyString('season_id');

        $validator
            ->decimal('total')
            ->allowEmptyString('total');

        return $validator;
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->existsIn('season_id', 'Seasons'), ['errorField' => 'season_id']);
        $rules->add($rules->existsIn('user_id', 'Users', ['allowNullableNulls' => true]), ['errorField' => 'user_id']);

        return $rules;
    }
}
