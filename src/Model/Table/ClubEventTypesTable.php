<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * EventTypes Model
 *
 * @property \App\Model\Table\ClubEventsTable&\Cake\ORM\Association\HasMany $ClubEvents
 * @method \App\Model\Entity\ClubEventType newEmptyEntity()
 * @method \App\Model\Entity\ClubEventType newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubEventType> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubEventType get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubEventType findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubEventType patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubEventType> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubEventType|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubEventType saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubEventType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubEventType>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubEventType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubEventType> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubEventType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubEventType>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubEventType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubEventType> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class ClubEventTypesTable extends Table
{
    /**
     * Initialize method
     *
     * @param array $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('club_event_types');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale' => true,
            'fields' => ['name'],
        ]);

        $this->hasMany('ClubEvents', [
            'foreignKey' => 'club_event_type_id',
        ]);
    }

    /**
     * Default validation rules.
     *
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    /**
     * Types that may be chosen for a new event.
     *
     * A retired type stays on the events that already use it -- "Meet" covers 42
     * events from before the club had a real meets schema -- so it must still be
     * offered to a record already filed that way, or editing one would silently
     * change what it is. Pass that record's type as $keep.
     */
    public function findSelectable(\Cake\ORM\Query\SelectQuery $query, ?int $keep = null): \Cake\ORM\Query\SelectQuery
    {
        $notRetired = ['ClubEventTypes.is_retired' => false];

        return $query->where(
            $keep === null
                ? $notRetired
                : ['OR' => [$notRetired, ['ClubEventTypes.id' => $keep]]]
        );
    }

    public function validationDefault(Validator $validator): \Cake\Validation\Validator
    {
        $validator
            ->nonNegativeInteger('id')
            ->allowEmptyString('id', null, 'create');

        $validator
            ->integer('created_by')
            ->allowEmptyString('created_by');

        $validator
            ->integer('modified_by')
            ->allowEmptyString('modified_by');

        $validator
            ->scalar('icon')
            ->maxLength('icon', 100)
            ->requirePresence('icon', 'create')
            ->notEmptyString('icon');

        return $validator;
    }
}
