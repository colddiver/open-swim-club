<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * CmsMediaItemTypes Model
 *
 * @method \App\Model\Entity\CmsMediaItemType newEmptyEntity()
 * @method \App\Model\Entity\CmsMediaItemType newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsMediaItemType> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\CmsMediaItemType get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\CmsMediaItemType findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\CmsMediaItemType patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsMediaItemType> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\CmsMediaItemType|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\CmsMediaItemType saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\CmsMediaItemType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsMediaItemType>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsMediaItemType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsMediaItemType> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsMediaItemType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsMediaItemType>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsMediaItemType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsMediaItemType> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class CmsMediaItemTypesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('cms_media_item_types');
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
