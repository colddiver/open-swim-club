<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * CmsMenus Model
 *
 * @property \App\Model\Table\CmsMenuItemsTable&\Cake\ORM\Association\HasMany $CmsMenuItems
 * @method \App\Model\Entity\CmsMenu newEmptyEntity()
 * @method \App\Model\Entity\CmsMenu newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsMenu> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\CmsMenu get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\CmsMenu findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\CmsMenu patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\CmsMenu> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\CmsMenu|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\CmsMenu saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\CmsMenu>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsMenu>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsMenu>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsMenu> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsMenu>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsMenu>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\CmsMenu>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\CmsMenu> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class CmsMenusTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('cms_menus');
        $this->setDisplayField('label');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->hasMany('CmsMenuItems', [
            'foreignKey' => 'cms_menu_id',
            'dependent'  => true,
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('handle')
            ->maxLength('handle', 100)
            ->requirePresence('handle', 'create')
            ->notEmptyString('handle');

        $validator
            ->scalar('label')
            ->maxLength('label', 255)
            ->requirePresence('label', 'create')
            ->notEmptyString('label');

        return $validator;
    }
}
