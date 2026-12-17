<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Courses Model
 *
 * @property \App\Model\Table\MeetsTable&\Cake\ORM\Association\HasMany $Meets
 * @property \App\Model\Table\PlacesTable&\Cake\ORM\Association\BelongsToMany $Places
 * @method \App\Model\Entity\SwimCourse newEmptyEntity()
 * @method \App\Model\Entity\SwimCourse newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimCourse> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SwimCourse get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SwimCourse findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SwimCourse patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimCourse> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SwimCourse|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SwimCourse saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SwimCourse>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimCourse>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimCourse>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimCourse> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimCourse>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimCourse>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimCourse>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimCourse> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class SwimCoursesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('swim_courses');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale'   => true,
            'fields'           => ['name', 'acronym'],
        ]);

        // All three of these previously used a `course_id` foreign key. Only
        // meets has a course column and it is named swim_course_id; places and
        // swim_events have none at all, so those associations pointed at columns
        // that do not exist and threw on any query that touched them.
        $this->hasMany('Meets', [
            'foreignKey' => 'swim_course_id',
        ]);

        // Places relate through a join table — the inverse of the belongsToMany
        // already declared on PlacesTable, not a hasMany.
        $this->belongsToMany('Places', [
            'through'          => 'PlacesSwimCourses',
            'foreignKey'       => 'swim_course_id',
            'targetForeignKey' => 'place_id',
        ]);
    }

    /** The course of a pool this long, in metres; null when the club has none (a yards pool is none). */
    public function idForLength(?int $metres): ?int
    {
        $row = $metres === null ? null : $this->find()->select(['id'])
            ->where(['distance' => $metres])->orderBy(['SwimCourses.id' => 'ASC'])->first();

        return $row === null ? null : (int)$row->get('id');
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->nonNegativeInteger('id')
            ->allowEmptyString('id', null, 'create');

        $validator
            ->scalar('acronym')
            ->maxLength('acronym', 5)
            ->allowEmptyString('acronym');

        $validator
            ->integer('distance')
            ->greaterThan('distance', 0)
            ->allowEmptyString('distance');

        return $validator;
    }
}
