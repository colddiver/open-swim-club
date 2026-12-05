<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * SwimTimeEntrySplits Model
 *
 * @property \App\Model\Table\SwimTimeEntriesTable&\Cake\ORM\Association\BelongsTo $SwimTimeEntries
 * @method \App\Model\Entity\SwimTimeEntrySplit newEmptyEntity()
 * @method \App\Model\Entity\SwimTimeEntrySplit newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimTimeEntrySplit> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SwimTimeEntrySplit get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SwimTimeEntrySplit findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SwimTimeEntrySplit patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimTimeEntrySplit> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SwimTimeEntrySplit|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SwimTimeEntrySplit saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SwimTimeEntrySplit>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimTimeEntrySplit>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimTimeEntrySplit>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimTimeEntrySplit> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimTimeEntrySplit>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimTimeEntrySplit>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimTimeEntrySplit>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimTimeEntrySplit> deleteManyOrFail(iterable $entities, array $options = [])
 */
class SwimTimeEntrySplitsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('swim_time_entry_splits');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->belongsTo('SwimTimeEntries', [
            'foreignKey' => 'swim_time_entry_id',
            'joinType'   => 'INNER',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->nonNegativeInteger('swim_time_entry_id')
            ->requirePresence('swim_time_entry_id', 'create')
            ->notEmptyString('swim_time_entry_id');

        $validator
            ->decimal('distance')
            ->greaterThan('distance', 0)
            ->requirePresence('distance', 'create')
            ->notEmptyString('distance');

        $validator
            ->nonNegativeInteger('lap_time')
            ->requirePresence('lap_time', 'create')
            ->notEmptyString('lap_time');

        $validator
            ->nonNegativeInteger('cumulative_time')
            ->requirePresence('cumulative_time', 'create')
            ->notEmptyString('cumulative_time');

        return $validator;
    }
}
