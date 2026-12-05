<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * SwimRelaySizes Model
 *
 * @method \App\Model\Entity\SwimRelaySize newEmptyEntity()
 * @method \App\Model\Entity\SwimRelaySize newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimRelaySize> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SwimRelaySize get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SwimRelaySize findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SwimRelaySize patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimRelaySize> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SwimRelaySize|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SwimRelaySize saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SwimRelaySize>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimRelaySize>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimRelaySize>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimRelaySize> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimRelaySize>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimRelaySize>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimRelaySize>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimRelaySize> deleteManyOrFail(iterable $entities, array $options = [])
 */
class SwimRelaySizesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('swim_relay_sizes');
        $this->setDisplayField('team_size');
        $this->setPrimaryKey('id');
    }
}
