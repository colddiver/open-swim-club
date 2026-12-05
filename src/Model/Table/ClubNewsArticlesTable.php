<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Query;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * News Model
 *
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\BelongsTo $Seasons
 * @method \App\Model\Entity\ClubNewsArticle newEmptyEntity()
 * @method \App\Model\Entity\ClubNewsArticle newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubNewsArticle> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ClubNewsArticle get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ClubNewsArticle findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ClubNewsArticle patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ClubNewsArticle> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ClubNewsArticle|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ClubNewsArticle saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ClubNewsArticle>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubNewsArticle>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubNewsArticle>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubNewsArticle> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubNewsArticle>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubNewsArticle>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ClubNewsArticle>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ClubNewsArticle> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class ClubNewsArticlesTable extends Table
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

        $this->setTable('club_news_articles');
        $this->setDisplayField('id');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass' => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale' => true,
            'fields' => ['title', 'message'],
        ]);

        $this->belongsTo('Seasons', [
            'foreignKey' => 'season_id',
            'joinType' => 'INNER',
        ]);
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
            ->nonNegativeInteger('season_id')
            ->requirePresence('season_id', 'create')
            ->notEmptyString('season_id');

        $validator
            ->nonNegativeInteger('created_by')
            ->allowEmptyString('created_by');

        $validator
            ->nonNegativeInteger('modified_by')
            ->allowEmptyString('modified_by');

        return $validator;
    }
    /**
     * Returns a rules checker object that will be used for validating
     * application integrity.
     *
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): \Cake\ORM\RulesChecker
    {
        $rules->add($rules->existsIn('season_id', 'Seasons'), ['errorField' => 'season_id']);

        return $rules;
    }

    //Custom finder methods
    public function findSeasonNews(Query $query, ?int $season_id = null, int $items = 5)
    {
        // Named arguments rather than an options array: CakePHP 5.0 deprecated the array form, and
        // every home-page render was logging a stack trace about it.
        $season_id = $season_id ?? 1;
        $limit = $items;
        return $query
            //->select(['id', 'name'])
            ->where(['season_id =' => $season_id])
            // Alias must match the table's own alias — this said 'News.created'
            // from before the ClubNewsArticles rename, so the query threw and
            // PagesController's catch silently fell back to an unfiltered,
            // author-less list of the 5 newest articles across all seasons.
            ->orderBy(['ClubNewsArticles.created' => 'DESC'])
            ->limit($limit);
    }
}
