<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * CmsPages Model
 *
 * @method \App\Model\Entity\CmsPage newEmptyEntity()
 * @method \App\Model\Entity\CmsPage newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsPage> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\CmsPage get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\CmsPage findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\CmsPage patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsPage> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\CmsPage|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\CmsPage saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\CmsPage>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsPage>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsPage>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsPage> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsPage>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsPage>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsPage>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsPage> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class CmsPagesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('cms_pages');
        $this->setDisplayField('title');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass'    => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'ContentTranslations',
            'fallbackLocale'   => true,
            'fields'           => ['title', 'content'],
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('slug')
            ->maxLength('slug', 255)
            ->requirePresence('slug', 'create')
            ->notEmptyString('slug')
            ->add('slug', 'unique', ['rule' => 'validateUnique', 'provider' => 'table']);

        $validator
            ->inList('status', ['draft', 'published'])
            ->notEmptyString('status');

        $validator
            ->allowEmptyDateTime('published_at');

        return $validator;
    }
}
