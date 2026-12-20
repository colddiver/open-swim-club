<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * CmsWidgetTemplates Model
 *
 * @property \App\Model\Table\CmsWidgetTypesTable&\Cake\ORM\Association\BelongsTo $CmsWidgetTypes
 * @property \App\Model\Table\CmsWidgetsTable&\Cake\ORM\Association\HasMany $CmsWidgets
 * @method \App\Model\Entity\CmsWidgetTemplate newEmptyEntity()
 * @method \App\Model\Entity\CmsWidgetTemplate newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsWidgetTemplate> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\CmsWidgetTemplate get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\CmsWidgetTemplate findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\CmsWidgetTemplate patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsWidgetTemplate> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\CmsWidgetTemplate|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\CmsWidgetTemplate saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\CmsWidgetTemplate>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsWidgetTemplate>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsWidgetTemplate>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsWidgetTemplate> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsWidgetTemplate>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsWidgetTemplate>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsWidgetTemplate>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsWidgetTemplate> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class CmsWidgetTemplatesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('cms_widget_templates');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->belongsTo('CmsWidgetTypes', [
            'foreignKey' => 'cms_widget_type_id',
            'joinType'   => 'INNER',
        ]);
        $this->hasMany('CmsWidgets', [
            'foreignKey' => 'cms_widget_template_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator->notEmptyString('name');
        $validator->notEmptyString('template_html');
        $validator->integer('cms_widget_type_id');
        return $validator;
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->existsIn('cms_widget_type_id', 'CmsWidgetTypes'));

        return $rules;
    }
}
