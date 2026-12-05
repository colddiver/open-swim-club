<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Photographs attached to anything — `model` + `foreign_key`, like content_translations.
 *
 * What may be photographed, and who may photograph it, is not decided here: see
 * {@see \App\Service\PhotoOwners}, which is the whitelist the upload endpoint consults. A generic
 * table reached by a generic endpoint is only safe while something says which models it accepts.
 *
 * @method \App\Model\Entity\ContentPhoto newEmptyEntity()
 * @method \App\Model\Entity\ContentPhoto newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\ContentPhoto> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\ContentPhoto get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\ContentPhoto findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\ContentPhoto patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\ContentPhoto> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\ContentPhoto|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\ContentPhoto saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\ContentPhoto>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ContentPhoto>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ContentPhoto>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ContentPhoto> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ContentPhoto>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ContentPhoto>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\ContentPhoto>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\ContentPhoto> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 */
class ContentPhotosTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('content_photos');
        $this->setDisplayField('file_path');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('model')
            ->maxLength('model', 50)
            ->notEmptyString('model')
            ->scalar('foreign_key')
            ->maxLength('foreign_key', 36)
            ->notEmptyString('foreign_key')
            ->scalar('file_path')
            ->maxLength('file_path', 500)
            ->notEmptyString('file_path')
            ->scalar('caption')
            ->maxLength('caption', 255)
            ->allowEmptyString('caption')
            ->integer('display_order');

        return $validator;
    }

    /**
     * One owner's photographs, in the order somebody arranged them.
     *
     * @return array<int, \Cake\Datasource\EntityInterface>
     */
    public function forOwner(string $model, string $foreignKey): array
    {
        return $this->find()
            ->where(['model' => $model, 'foreign_key' => $foreignKey])
            ->orderBy(['display_order' => 'ASC', 'id' => 'ASC'])
            ->all()
            ->toList();
    }
}
