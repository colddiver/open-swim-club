<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * SwimEventDefinitions Model
 *
 * @property \App\Model\Table\SwimEventTypesTable&\Cake\ORM\Association\BelongsTo $SwimEventTypes
 * @property \App\Model\Table\SwimStrokesTable&\Cake\ORM\Association\BelongsTo $SwimStrokes
 * @property \App\Model\Table\SwimRelaySizesTable&\Cake\ORM\Association\BelongsTo $SwimRelaySizes
 * @property \App\Model\Table\SwimEventsTable&\Cake\ORM\Association\HasMany $SwimEvents
 * @method \App\Model\Entity\SwimEventDefinition newEmptyEntity()
 * @method \App\Model\Entity\SwimEventDefinition newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimEventDefinition> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SwimEventDefinition get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SwimEventDefinition findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SwimEventDefinition patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimEventDefinition> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SwimEventDefinition|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SwimEventDefinition saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SwimEventDefinition>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimEventDefinition>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimEventDefinition>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimEventDefinition> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimEventDefinition>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimEventDefinition>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimEventDefinition>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimEventDefinition> deleteManyOrFail(iterable $entities, array $options = [])
 */
class SwimEventDefinitionsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('swim_event_definitions');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->belongsTo('SwimEventTypes', ['foreignKey' => 'swim_event_type_id']);
        $this->belongsTo('SwimStrokes', ['foreignKey' => 'swim_stroke_id']);
        $this->belongsTo('SwimRelaySizes', ['foreignKey' => 'swim_relay_size_id']);
        $this->hasMany('SwimEvents', ['foreignKey' => 'swim_event_definition_id']);
    }
}
