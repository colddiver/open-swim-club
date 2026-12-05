<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * SwimEventTypes Model
 *
 * @method \App\Model\Entity\SwimEventType newEmptyEntity()
 * @method \App\Model\Entity\SwimEventType newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimEventType> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SwimEventType get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SwimEventType findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SwimEventType patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimEventType> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SwimEventType|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SwimEventType saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SwimEventType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimEventType>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimEventType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimEventType> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimEventType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimEventType>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimEventType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimEventType> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class SwimEventTypesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('swim_event_types');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Translate', [
            'strategyClass'    => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale'   => true,
            'fields'           => ['name'],
        ]);
    }
}
