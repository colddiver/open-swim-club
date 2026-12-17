<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Rule\AllowedAddress;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * CmsMenuItems Model
 *
 * @property \App\Model\Table\CmsMenusTable&\Cake\ORM\Association\BelongsTo $CmsMenus
 * @property \App\Model\Table\CmsPagesTable&\Cake\ORM\Association\BelongsTo $CmsPages
 * @property \App\Model\Table\CmsMenuItemsTable&\Cake\ORM\Association\BelongsTo $ParentItems
 * @property \App\Model\Table\CmsMenuItemsTable&\Cake\ORM\Association\HasMany $ChildItems
 * @method \App\Model\Entity\CmsMenuItem newEmptyEntity()
 * @method \App\Model\Entity\CmsMenuItem newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsMenuItem> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\CmsMenuItem get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\CmsMenuItem findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\CmsMenuItem patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsMenuItem> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\CmsMenuItem|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\CmsMenuItem saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\CmsMenuItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsMenuItem>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsMenuItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsMenuItem> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsMenuItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsMenuItem>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsMenuItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsMenuItem> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class CmsMenuItemsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('cms_menu_items');
        $this->setDisplayField('label');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('Translate', [
            'strategyClass'    => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale'   => true,
            // `url` stays a plain column: the address for every language. `localized_url` has no
            // column and is set only for a language whose address differs (/fr/a-propos), which
            // is why seeds and older forms that write `url` go on working unchanged.
            'fields'           => ['label', 'localized_url'],
        ]);

        $this->belongsTo('CmsMenus', [
            'foreignKey' => 'cms_menu_id',
        ]);
        $this->belongsTo('CmsPages', [
            'foreignKey' => 'cms_page_id',
        ]);
        $this->belongsTo('ParentItems', [
            'className'  => 'CmsMenuItems',
            'foreignKey' => 'parent_id',
        ]);
        $this->hasMany('ChildItems', [
            'className'  => 'CmsMenuItems',
            'foreignKey' => 'parent_id',
            'sort'       => ['ChildItems.sort_order' => 'ASC'],
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->inList('link_type', ['url', 'cms_page'])
            ->notEmptyString('link_type');

        $validator
            ->allowEmptyString('url');

        $validator
            ->allowEmptyString('cms_page_id');

        $validator
            ->boolean('opens_new_tab');

        $validator
            ->boolean('is_visible');

        return $validator;
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(new AllowedAddress('url'), 'urlIsAnAddress', [
            'errorField' => 'url',
            'message' => __('Use a web address that starts with https://.'),
        ]);
        $rules->add(new AllowedAddress('localized_url'), 'localized_urlIsAnAddress', [
            'errorField' => 'localized_url',
            'message' => __('Use a web address that starts with https://.'),
        ]);

        return $rules;
    }
}
