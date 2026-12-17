<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;

/**
 * What each card payment is for, from the moment it is asked for until it has been delivered.
 * Written and settled by App\Service\Checkout\CardCheckouts, and by nothing else.
 *
 * @method \App\Model\Entity\CardCheckout newEmptyEntity()
 * @method \App\Model\Entity\CardCheckout newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\CardCheckout> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\CardCheckout get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\CardCheckout findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\CardCheckout patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\CardCheckout> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\CardCheckout|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\CardCheckout saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\CardCheckout>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CardCheckout>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CardCheckout>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CardCheckout> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CardCheckout>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CardCheckout>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CardCheckout>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CardCheckout> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class CardCheckoutsTable extends Table
{
    /**
     * @param array<string, mixed> $config
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('card_checkouts');
        $this->setDisplayField('payment_intent_id');
        $this->setPrimaryKey('id');
        // MariaDB calls a JSON column longtext, so the schema has to be told.
        $this->getSchema()->setColumnType('payload', 'json');

        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => ['created' => 'new']]]);
    }
}
