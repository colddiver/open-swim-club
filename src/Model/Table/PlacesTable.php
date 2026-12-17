<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Rule\AllowedAddress;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Places Model
 *
 * Translatable: name, url
 *
 * @property \App\Model\Table\PlaceTypesTable&\Cake\ORM\Association\BelongsTo $PlaceTypes
 * @property \App\Model\Table\SwimCoursesTable&\Cake\ORM\Association\BelongsToMany $SwimCourses
 * @property \App\Model\Table\SeasonPracticesTable&\Cake\ORM\Association\HasMany $SeasonPractices
 * @property \App\Model\Table\MeetSessionsTable&\Cake\ORM\Association\HasMany $MeetSessions
 * @method \App\Model\Entity\Place newEmptyEntity()
 * @method \App\Model\Entity\Place newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\Place> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\Place get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\Place findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\Place patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\Place> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\Place|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\Place saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\Place>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Place>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Place>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Place> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Place>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Place>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\Place>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\Place> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class PlacesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('places');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass'    => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale'   => true,
            'fields'           => ['name', 'url'],
        ]);

        $this->belongsTo('PlaceTypes', [
            'foreignKey' => 'place_type_id',
        ]);

        $this->belongsTo('HereGeocoding.Locations', [
            'foreignKey' => 'location_id',
        ]);

        $this->belongsToMany('SwimCourses', [
            'through'          => 'PlacesSwimCourses',
            'foreignKey'       => 'place_id',
            'targetForeignKey' => 'swim_course_id',
        ]);

        $this->hasMany('SeasonPractices', [
            'foreignKey' => 'place_id',
        ]);

        $this->hasMany('MeetSessions', [
            'foreignKey' => 'place_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->nonNegativeInteger('id')
            ->allowEmptyString('id', null, 'create');

        $validator
            ->integer('place_type_id')
            ->allowEmptyString('place_type_id');

        $validator
            ->integer('lanes')
            ->greaterThan('lanes', 0)
            ->allowEmptyString('lanes');

        $validator
            ->integer('lane_capacity')
            ->greaterThan('lane_capacity', 0)
            ->allowEmptyString('lane_capacity');

        $validator
            ->integer('pool_length')
            ->greaterThan('pool_length', 0)
            ->allowEmptyString('pool_length');

        $validator
            ->inList('pool_length_unit', ['m', 'yd'])
            ->allowEmptyString('pool_length_unit');

        $validator
            ->integer('location_id')
            ->allowEmptyString('location_id');

        return $validator;
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(new AllowedAddress('url'), 'urlIsAnAddress', [
            'errorField' => 'url',
            'message' => __('Use a web address that starts with https://.'),
        ]);

        return $rules;
    }
}
