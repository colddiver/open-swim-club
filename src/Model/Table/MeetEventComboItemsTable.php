<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * MeetEventComboItems Model
 *
 * @property \App\Model\Table\MeetEventCombosTable&\Cake\ORM\Association\BelongsTo $MeetEventCombos
 * @property \App\Model\Table\MeetSessionEventsTable&\Cake\ORM\Association\BelongsTo $MeetSessionEvents
 * @method \App\Model\Entity\MeetEventComboItem newEmptyEntity()
 * @method \App\Model\Entity\MeetEventComboItem newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetEventComboItem> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\MeetEventComboItem get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetEventComboItem findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\MeetEventComboItem patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetEventComboItem> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\MeetEventComboItem|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\MeetEventComboItem saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\MeetEventComboItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetEventComboItem>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetEventComboItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetEventComboItem> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetEventComboItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetEventComboItem>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetEventComboItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetEventComboItem> deleteManyOrFail(iterable $entities, array $options = [])
 */
class MeetEventComboItemsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('meet_event_combo_items');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->belongsTo('MeetEventCombos', [
            'foreignKey' => 'combo_id',
            'className' => 'MeetEventCombos',
        ]);

        $this->belongsTo('MeetSessionEvents', [
            'foreignKey' => 'meet_session_event_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('combo_id')
            ->requirePresence('combo_id', 'create')
            ->notEmptyString('combo_id');

        $validator
            ->integer('meet_session_event_id')
            ->requirePresence('meet_session_event_id', 'create')
            ->notEmptyString('meet_session_event_id');

        return $validator;
    }
}
