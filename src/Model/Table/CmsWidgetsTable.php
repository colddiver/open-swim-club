<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * CmsWidgets Model
 *
 * @property \App\Model\Table\CmsWidgetTypesTable&\Cake\ORM\Association\BelongsTo $CmsWidgetTypes
 * @property \App\Model\Table\CmsWidgetTemplatesTable&\Cake\ORM\Association\BelongsTo $CmsWidgetTemplates
 * @property \App\Model\Table\MeetsTable&\Cake\ORM\Association\BelongsTo $Meets
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\BelongsTo $Seasons
 * @method \App\Model\Entity\CmsWidget newEmptyEntity()
 * @method \App\Model\Entity\CmsWidget newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsWidget> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\CmsWidget get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\CmsWidget findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\CmsWidget patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsWidget> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\CmsWidget|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\CmsWidget saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\CmsWidget>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsWidget>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsWidget>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsWidget> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsWidget>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsWidget>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsWidget>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsWidget> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class CmsWidgetsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('cms_widgets');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        // The builder's description of the block (see App\Service\Cms\VisualBlocks). MariaDB keeps
        // it in a text column, so the type is named here for it to come back as an array.
        $this->getSchema()->setColumnType('config', 'json');
        $this->belongsTo('CmsWidgetTypes', [
            'foreignKey' => 'cms_widget_type_id',
            'joinType'   => 'INNER',
        ]);
        $this->belongsTo('CmsWidgetTemplates', [
            'foreignKey' => 'cms_widget_template_id',
            'joinType'   => 'INNER',
        ]);
        $this->belongsTo('Meets', [
            'foreignKey' => 'meet_id',
            'joinType'   => 'LEFT',
        ]);
        $this->belongsTo('Seasons', [
            'foreignKey' => 'season_id',
            'joinType'   => 'LEFT',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator->notEmptyString('name');
        $validator->integer('cms_widget_type_id')->greaterThan('cms_widget_type_id', 0);
        $validator->integer('cms_widget_template_id')->greaterThan('cms_widget_template_id', 0);
        return $validator;
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->existsIn('cms_widget_type_id', 'CmsWidgetTypes'));
        $rules->add($rules->existsIn('cms_widget_template_id', 'CmsWidgetTemplates'));

        return $rules;
    }
}
