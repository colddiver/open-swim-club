<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Datasource\EntityInterface;
use Cake\ORM\RulesChecker;
use Cake\ORM\TableRegistry;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * CmsMediaItems Model
 *
 * @property \App\Model\Table\CmsMediaItemTypesTable&\Cake\ORM\Association\BelongsTo $CmsMediaItemTypes
 * @method \App\Model\Entity\CmsMediaItem newEmptyEntity()
 * @method \App\Model\Entity\CmsMediaItem newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsMediaItem> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\CmsMediaItem get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\CmsMediaItem findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\CmsMediaItem patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsMediaItem> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\CmsMediaItem|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\CmsMediaItem saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\CmsMediaItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsMediaItem>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsMediaItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsMediaItem> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsMediaItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsMediaItem>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsMediaItem>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsMediaItem> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class CmsMediaItemsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('cms_media_items');
        $this->setDisplayField('file_name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('Translate', [
            'strategyClass'    => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'content_translations',
            'fallbackLocale'   => true,
            // alt_text: what the image shows, for a reader who cannot see it.
            'fields'           => ['name', 'description', 'alt_text'],
        ]);

        $this->belongsTo('CmsMediaItemTypes', [
            'foreignKey' => 'cms_media_item_type_id',
        ]);
    }

    /**
     * A media item's name doubles as a CMS token key — {{img.<name>}} — so two
     * items sharing a name means the second silently shadows the first wherever
     * that token is used.
     *
     * This is enforced here rather than with a unique index because `name` is a
     * translated field: it lives in content_translations.content, which is TEXT
     * and shared by every translatable model, so a database constraint would be
     * both unindexable and far too broad.
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(
            fn(EntityInterface $entity): bool => $this->nameIsUnique($entity),
            'uniqueName',
            [
                'errorField' => 'name',
                'message'    => __('A media item with this name already exists.'),
            ]
        );

        return $rules;
    }

    /**
     * True when none of the entity's names (in any locale) is already used by a
     * different media item.
     *
     * Checks `_translations` as well as the plain property: uploads are saved
     * through `_translations` only, so `$entity->name` is null on those.
     */
    protected function nameIsUnique(EntityInterface $entity): bool
    {
        $names = [];
        if (!empty($entity->get('name'))) {
            $names[] = (string)$entity->get('name');
        }
        foreach ((array)$entity->get('_translations') as $translation) {
            $name = is_object($translation)
                ? ($translation->get('name') ?? null)
                : ($translation['name'] ?? null);
            if (!empty($name)) {
                $names[] = (string)$name;
            }
        }

        $names = array_values(array_unique($names));
        if (!$names) {
            return true;
        }

        $conflicts = TableRegistry::getTableLocator()->get('ContentTranslations')->find()
            ->where([
                'ContentTranslations.model'      => 'CmsMediaItems',
                'ContentTranslations.field'      => 'name',
                'ContentTranslations.content IN' => $names,
            ]);

        // Renaming an existing item must not collide with its own rows.
        if (!$entity->isNew() && $entity->get('id')) {
            $conflicts->where(['ContentTranslations.foreign_key !=' => $entity->get('id')]);
        }

        return $conflicts->count() === 0;
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('file_name')
            ->maxLength('file_name', 255)
            ->requirePresence('file_name', 'create')
            ->notEmptyString('file_name');

        $validator
            ->scalar('file_path')
            ->maxLength('file_path', 500)
            ->requirePresence('file_path', 'create')
            ->notEmptyString('file_path');

        $validator
            ->scalar('mime_type')
            ->allowEmptyString('mime_type');

        $validator
            ->nonNegativeInteger('file_size')
            ->allowEmptyString('file_size');

        return $validator;
    }
}
