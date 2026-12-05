<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * MeetEventCombos Model
 *
 * @property \App\Model\Table\MeetSessionsTable&\Cake\ORM\Association\BelongsTo $MeetSessions
 * @property \App\Model\Table\MeetEventComboItemsTable&\Cake\ORM\Association\HasMany $MeetEventComboItems
 * @property \App\Model\Table\MeetRegistrationEventCombosTable&\Cake\ORM\Association\HasMany $MeetRegistrationEventCombos
 * @method \App\Model\Entity\MeetEventCombo newEmptyEntity()
 * @method \App\Model\Entity\MeetEventCombo newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetEventCombo> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\MeetEventCombo get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\MeetEventCombo findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\MeetEventCombo patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\MeetEventCombo> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\MeetEventCombo|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\MeetEventCombo saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\MeetEventCombo>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetEventCombo>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetEventCombo>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetEventCombo> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetEventCombo>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetEventCombo>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\MeetEventCombo>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\MeetEventCombo> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class MeetEventCombosTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('meet_event_combos');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass'    => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale'   => true,
            'fields'           => ['name', 'description'],
        ]);

        $this->belongsTo('MeetSessions', [
            'foreignKey' => 'meet_session_id',
        ]);

        $this->hasMany('MeetEventComboItems', [
            'foreignKey' => 'combo_id',
            'dependent' => true,
            'cascadeCallbacks' => true,
        ]);

        // The column is meet_event_combo_id; `combo_id` does not exist, so this
        // also broke the dependent cascade on delete.
        $this->hasMany('MeetRegistrationEventCombos', [
            'foreignKey' => 'meet_event_combo_id',
            'dependent' => true,
            'cascadeCallbacks' => true,
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('meet_session_id')
            ->requirePresence('meet_session_id', 'create')
            ->notEmptyString('meet_session_id');

        $validator
            ->scalar('name')
            ->maxLength('name', 100)
            ->requirePresence('name', 'create')
            ->notEmptyString('name');

        $validator
            ->allowEmptyString('description');

        $validator
            ->nonNegativeInteger('event_number')
            ->allowEmptyString('event_number');

        $validator
            ->decimal('fee')
            ->allowEmptyString('fee');

        return $validator;
    }
}
