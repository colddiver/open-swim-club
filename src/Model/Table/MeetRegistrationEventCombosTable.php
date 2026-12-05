<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * MeetRegistrationEventCombos Model
 *
 * @property \App\Model\Table\MeetSwimmerRegistrationsTable&\Cake\ORM\Association\BelongsTo $MeetSwimmerRegistrations
 * @property \App\Model\Table\MeetEventCombosTable&\Cake\ORM\Association\BelongsTo $MeetEventCombos
 * @method \App\Model\Entity\MeetRegistrationEventCombo newEmptyEntity()
 * @method \App\Model\Entity\MeetRegistrationEventCombo newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetRegistrationEventCombo> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\MeetRegistrationEventCombo get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetRegistrationEventCombo findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\MeetRegistrationEventCombo patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetRegistrationEventCombo> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\MeetRegistrationEventCombo|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\MeetRegistrationEventCombo saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRegistrationEventCombo>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRegistrationEventCombo>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRegistrationEventCombo>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRegistrationEventCombo> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRegistrationEventCombo>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRegistrationEventCombo>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetRegistrationEventCombo>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetRegistrationEventCombo> deleteManyOrFail(iterable $entities, array $options = [])
 */
class MeetRegistrationEventCombosTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('meet_registration_event_combos');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->belongsTo('MeetSwimmerRegistrations', [
            'foreignKey' => 'meet_swimmer_registration_id',
        ]);

        $this->belongsTo('MeetEventCombos', [
            'foreignKey' => 'meet_event_combo_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->uuid('meet_swimmer_registration_id')
            ->requirePresence('meet_swimmer_registration_id', 'create')
            ->notEmptyString('meet_swimmer_registration_id');

        $validator
            ->integer('meet_event_combo_id')
            ->requirePresence('meet_event_combo_id', 'create')
            ->notEmptyString('meet_event_combo_id');

        return $validator;
    }
}
