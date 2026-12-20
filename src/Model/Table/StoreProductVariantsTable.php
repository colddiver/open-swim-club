<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Model\Rule\Given;
use Cake\ORM\Behavior\Translate\EavStrategy;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * StoreProductVariants Model
 *
 * @property \App\Model\Table\StoreProductPhotosTable&\Cake\ORM\Association\HasMany $StoreProductPhotos
 * @property \App\Model\Table\StoreProductsTable&\Cake\ORM\Association\BelongsTo $StoreProducts
 * @property \App\Model\Table\StoreOrderItemsTable&\Cake\ORM\Association\HasMany $StoreOrderItems
 * @property \App\Model\Table\StoreInventoryMovementsTable&\Cake\ORM\Association\HasMany $StoreInventoryMovements
 * @method \App\Model\Entity\StoreProductVariant newEmptyEntity()
 * @method \App\Model\Entity\StoreProductVariant newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreProductVariant> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\StoreProductVariant get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\StoreProductVariant findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\StoreProductVariant patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreProductVariant> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\StoreProductVariant|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\StoreProductVariant saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\StoreProductVariant>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreProductVariant>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreProductVariant>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreProductVariant> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreProductVariant>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreProductVariant>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreProductVariant>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreProductVariant> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class StoreProductVariantsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('store_product_variants');
        $this->setDisplayField('size');
        $this->setPrimaryKey('id');

        // A colour is a name the member reads ("Navy" / "Marine"), so it is translated like the
        // product's own name, and lives in content_translations rather than a column. This
        // behaviour was dropped by accident in April 2026 along with the edit inputs, which is why
        // the colour looked missing from the table; the values entered before then were never lost.
        $this->addBehavior('Translate', [
            'strategyClass'    => EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'ContentTranslations',
            'fallbackLocale'   => true,
            'fields'           => ['color'],
        ]);

        $this->addBehavior('Timestamp');
        $this->hasMany('StoreProductPhotos', [
            'foreignKey' => 'store_product_variant_id',
            'dependent'  => true,
            'cascadeCallbacks' => true, // so that each photo takes its file with it
            'sort'       => ['StoreProductPhotos.display_order' => 'ASC'],
        ]);
        $this->belongsTo('StoreProducts', ['foreignKey' => 'store_product_id']);
        $this->hasMany('StoreOrderItems', ['foreignKey' => 'store_product_variant_id']);
        $this->hasMany('StoreInventoryMovements', [
            'foreignKey' => 'store_product_variant_id',
            'sort'       => ['StoreInventoryMovements.created' => 'DESC'],
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('size')
            ->maxLength('size', 50)
            ->allowEmptyString('size');

        $validator
            ->scalar('color')
            ->maxLength('color', 50)
            ->allowEmptyString('color');

        $validator
            ->decimal('price')
            ->allowEmptyString('price');

        $validator
            ->nonNegativeInteger('quantity')
            ->allowEmptyString('quantity');

        return $validator;
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add(new Given('store_product_id'), [
            'errorField' => 'store_product_id',
            'message' => __d('cake', 'This field is required'),
        ]);

        return $rules;
    }
}
