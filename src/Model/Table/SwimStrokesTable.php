<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Strokes Model
 *
 * @method \App\Model\Entity\SwimStroke newEmptyEntity()
 * @method \App\Model\Entity\SwimStroke newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimStroke> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\SwimStroke get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\SwimStroke findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\SwimStroke patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\SwimStroke> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\SwimStroke|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\SwimStroke saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\SwimStroke>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimStroke>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimStroke>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimStroke> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimStroke>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimStroke>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\SwimStroke>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\SwimStroke> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class SwimStrokesTable extends Table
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

        $this->setTable('swim_strokes');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale' => true,
            'fields' => ['name', 'acronym'],
        ]);
    }

    /**
     * Stroke codes by id ('FR', 'BK', ...).
     *
     * For queries that need a stroke's code and reach it through swim events: join this table with
     * innerJoinWith() from further away and the Translate behaviour turns the join into an eager
     * load the query cannot satisfy ("Unable to load `SwimEventDefinitions` association"). The
     * practice stopwatch's event lookup and its list of times both did, and both failed on every
     * call. Select `SwimEventDefinitions.swim_stroke_id` and map it through here instead.
     *
     * @return array<int, string>
     */
    public function codesById(): array
    {
        return $this->unhydratedFind()
            ->select(['id', 'code'])
            ->all()
            ->combine(fn($s) => (int)$s['id'], fn($s) => (string)$s['code'])
            ->toArray();
    }

    /**
     * Default validation rules.
     *
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): \Cake\Validation\Validator
    {
        $validator
            ->nonNegativeInteger('id')
            ->allowEmptyString('id', null, 'create');

        $validator
            ->scalar('acronym')
            ->maxLength('acronym', 10)
            ->requirePresence('acronym', 'create')
            ->notEmptyString('acronym');

        return $validator;
    }
}
