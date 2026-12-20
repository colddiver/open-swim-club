<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Rule\Given;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * SwimEvents Model
 *
 * @property \App\Model\Table\SwimEventDefinitionsTable&\Cake\ORM\Association\BelongsTo $SwimEventDefinitions
 * @property \App\Model\Table\SwimGendersTable&\Cake\ORM\Association\BelongsTo $SwimGenders
 * @property \App\Model\Table\MeetSessionEventsTable&\Cake\ORM\Association\HasMany $MeetSessionEvents
 * @method \App\Model\Entity\SwimEvent newEmptyEntity()
 * @method \App\Model\Entity\SwimEvent newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimEvent> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SwimEvent get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SwimEvent findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SwimEvent patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimEvent> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SwimEvent|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SwimEvent saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SwimEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimEvent>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimEvent> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimEvent>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimEvent>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimEvent> deleteManyOrFail(iterable $entities, array $options = [])
 */
class SwimEventsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('swim_events');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->belongsTo('SwimEventDefinitions', ['foreignKey' => 'swim_event_definition_id']);
        $this->belongsTo('SwimGenders', ['foreignKey' => 'swim_gender_id']);
        $this->hasMany('MeetSessionEvents', ['foreignKey' => 'swim_event_id']);
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(new Given('swim_event_definition_id'), [
            'errorField' => 'swim_event_definition_id',
            'message' => __d('cake', 'This field is required'),
        ]);
        $rules->add(new Given('swim_gender_id'), [
            'errorField' => 'swim_gender_id',
            'message' => __d('cake', 'This field is required'),
        ]);
        $rules->add($rules->existsIn('swim_event_definition_id', 'SwimEventDefinitions'));
        $rules->add($rules->existsIn('swim_gender_id', 'SwimGenders'));

        return $rules;
    }
}
