<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * PlaceTypes Model
 *
 * Translatable: name
 * System types (is_system_type = true) cannot be deleted.
 *
 * @property \App\Model\Table\PlacesTable&\Cake\ORM\Association\HasMany $Places
 * @method \App\Model\Entity\PlaceType newEmptyEntity()
 * @method \App\Model\Entity\PlaceType newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\PlaceType> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\PlaceType get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\PlaceType findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\PlaceType patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\PlaceType> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\PlaceType|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\PlaceType saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\PlaceType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\PlaceType>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\PlaceType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\PlaceType> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\PlaceType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\PlaceType>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\PlaceType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\PlaceType> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class PlaceTypesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('place_types');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass'    => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale'   => true,
            'fields'           => ['name'],
        ]);

        $this->hasMany('Places', [
            'foreignKey' => 'place_type_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->nonNegativeInteger('id')
            ->allowEmptyString('id', null, 'create');

        return $validator;
    }
}
