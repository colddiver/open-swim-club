<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * CmsWidgetTypes Model
 *
 * @property \App\Model\Table\CmsWidgetTemplatesTable&\Cake\ORM\Association\HasMany $CmsWidgetTemplates
 * @property \App\Model\Table\CmsWidgetsTable&\Cake\ORM\Association\HasMany $CmsWidgets
 * @method \App\Model\Entity\CmsWidgetType newEmptyEntity()
 * @method \App\Model\Entity\CmsWidgetType newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsWidgetType> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\CmsWidgetType get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\CmsWidgetType findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\CmsWidgetType patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsWidgetType> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\CmsWidgetType|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\CmsWidgetType saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\CmsWidgetType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsWidgetType>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsWidgetType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsWidgetType> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsWidgetType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsWidgetType>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsWidgetType>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsWidgetType> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class CmsWidgetTypesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('cms_widget_types');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->hasMany('CmsWidgetTemplates', [
            'foreignKey' => 'cms_widget_type_id',
        ]);
        $this->hasMany('CmsWidgets', [
            'foreignKey' => 'cms_widget_type_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator->notEmptyString('name');
        $validator->notEmptyString('slug');
        return $validator;
    }
}
