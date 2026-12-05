<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * SwimTimeEntrySwimmers Model
 *
 * @property \App\Model\Table\SwimTimeEntriesTable&\Cake\ORM\Association\BelongsTo $SwimTimeEntries
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @property \App\Model\Table\MeetSwimmersTable&\Cake\ORM\Association\BelongsTo $MeetSwimmers
 * @method \App\Model\Entity\SwimTimeEntrySwimmer newEmptyEntity()
 * @method \App\Model\Entity\SwimTimeEntrySwimmer newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimTimeEntrySwimmer> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SwimTimeEntrySwimmer get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SwimTimeEntrySwimmer findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SwimTimeEntrySwimmer patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimTimeEntrySwimmer> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SwimTimeEntrySwimmer|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SwimTimeEntrySwimmer saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SwimTimeEntrySwimmer>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimTimeEntrySwimmer>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimTimeEntrySwimmer>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimTimeEntrySwimmer> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimTimeEntrySwimmer>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimTimeEntrySwimmer>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimTimeEntrySwimmer>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimTimeEntrySwimmer> deleteManyOrFail(iterable $entities, array $options = [])
 */
class SwimTimeEntrySwimmersTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('swim_time_entry_swimmers');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->belongsTo('SwimTimeEntries', ['foreignKey' => 'swim_time_entry_id']);
        $this->belongsTo('Users',           ['foreignKey' => 'user_id']);
        $this->belongsTo('MeetSwimmers',    ['foreignKey' => 'meet_swimmer_id']);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->nonNegativeInteger('swim_time_entry_id')
            ->requirePresence('swim_time_entry_id', 'create')
            ->notEmptyString('swim_time_entry_id');

        $validator
            ->uuid('user_id')
            ->allowEmptyString('user_id');

        $validator
            ->uuid('meet_swimmer_id')
            ->allowEmptyString('meet_swimmer_id');

        return $validator;
    }
}
