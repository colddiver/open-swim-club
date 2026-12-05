<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * CmsThemeBlocks Model
 *
 * @method \App\Model\Entity\CmsThemeBlock newEmptyEntity()
 * @method \App\Model\Entity\CmsThemeBlock newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsThemeBlock> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\CmsThemeBlock get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\CmsThemeBlock findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\CmsThemeBlock patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsThemeBlock> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\CmsThemeBlock|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\CmsThemeBlock saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\CmsThemeBlock>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsThemeBlock>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsThemeBlock>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsThemeBlock> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsThemeBlock>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsThemeBlock>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsThemeBlock>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsThemeBlock> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class CmsThemeBlocksTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('cms_theme_blocks');
        $this->setDisplayField('label');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        // The builder's description of the block (see App\Service\Cms\VisualBlocks). MariaDB keeps
        // it in a text column, so the type is named here for it to come back as an array.
        $this->getSchema()->setColumnType('config', 'json');
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('block_name')
            ->maxLength('block_name', 100)
            ->requirePresence('block_name', 'create')
            ->notEmptyString('block_name');

        $validator
            ->scalar('block_html')
            ->allowEmptyString('block_html');

        return $validator;
    }
}
