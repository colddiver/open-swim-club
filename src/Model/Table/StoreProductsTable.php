<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\Database\Expression\QueryExpression;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * StoreProducts Model
 *
 * @property \App\Model\Table\StoreProductPhotosTable&\Cake\ORM\Association\HasMany $StoreProductPhotos
 * @property \App\Model\Table\StoreProductVariantsTable&\Cake\ORM\Association\HasMany $StoreProductVariants
 * @property \App\Model\Table\MeetsTable&\Cake\ORM\Association\BelongsToMany $Meets
 * @property \App\Model\Table\SeasonsTable&\Cake\ORM\Association\BelongsToMany $Seasons
 * @property \App\Model\Table\StoreProductEntitlementsTable&\Cake\ORM\Association\HasMany $StoreProductEntitlements
 * @method \App\Model\Entity\StoreProduct newEmptyEntity()
 * @method \App\Model\Entity\StoreProduct newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreProduct> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\StoreProduct get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\StoreProduct findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\StoreProduct patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreProduct> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\StoreProduct|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\StoreProduct saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\StoreProduct>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreProduct>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreProduct>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreProduct> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreProduct>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreProduct>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreProduct>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreProduct> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 * @mixin \App\Model\Behavior\WhoDidItBehavior
 * @mixin \Cake\ORM\Behavior\TranslateBehavior
 */
class StoreProductsTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('store_products');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        $this->addBehavior('WhoDidIt');
        $this->addBehavior('Translate', [
            'strategyClass'    => \Cake\ORM\Behavior\Translate\EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'ContentTranslations',
            'fallbackLocale'   => true,
            'fields'           => ['name', 'description'],
        ]);
        // Deleted one at a time, so that each photo takes its file with it (StoreProductPhotosTable).
        $this->hasMany('StoreProductPhotos', [
            'foreignKey' => 'store_product_id',
            'dependent'  => true,
            'cascadeCallbacks' => true,
            'sort'       => ['StoreProductPhotos.display_order' => 'ASC'],
        ]);
        $this->hasMany('StoreProductVariants', [
            'foreignKey' => 'store_product_id',
            'dependent'  => true,
            'cascadeCallbacks' => true,
        ]);
        $this->belongsToMany('Meets', [
            'joinTable'        => 'store_products_meets',
            'foreignKey'       => 'store_product_id',
            'targetForeignKey' => 'meet_id',
        ]);
        $this->belongsToMany('Seasons', [
            'joinTable'        => 'store_products_seasons',
            'foreignKey'       => 'store_product_id',
            'targetForeignKey' => 'season_id',
        ]);
        $this->hasMany('StoreProductEntitlements', [
            'foreignKey' => 'store_product_id',
            'dependent'  => true,
        ]);
    }

    /**
     * The audiences (subset of member|coach|executive) the given identity satisfies,
     * reusing the memoized, season-scoped virtuals on the User entity.
     *
     * @param object|null $identity CakeDC identity / User entity, or null.
     * @return array<int, string>
     */
    public function audiencesFor(?object $identity): array
    {
        if ($identity === null) {
            return [];
        }
        $audiences = [];
        if ($identity->get('is_valid_member')) {
            $audiences[] = 'member';
        }
        if ($identity->get('is_coach')) {
            $audiences[] = 'coach';
        }
        if ($identity->get('is_executive')) {
            $audiences[] = 'executive';
        }

        return $audiences;
    }

    /**
     * Custom finder: products that are buyable in the public storefront for a user.
     * Active, not discontinued, has an in-stock variant, and entitlement-allowed
     * (no entitlements OR the user matches at least one). Pass `audiences` from
     * audiencesFor().
     *
     * @param \Cake\ORM\Query\SelectQuery $query
     * @param array<string, mixed> $options
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findPurchasable(\Cake\ORM\Query\SelectQuery $query, array $audiences = []): \Cake\ORM\Query\SelectQuery
    {
        $audiences = array_values(array_intersect(
            $audiences,
            \App\Model\Table\StoreProductEntitlementsTable::AUDIENCES
        ));

        $query->where([
            'StoreProducts.is_active'       => true,
            'StoreProducts.is_discontinued' => false,
        ]);

        /*
         * Correlated subqueries rather than joins: a join to the variants or the entitlements
         * would repeat each product once per row it matched.
         *
         * `subquery()` on the variants still runs their Translate behaviour's beforeFind, which
         * would join a `content_translations` row per translated field for nothing. Asking for
         * the default locale ('') is how that behaviour is told there is nothing to translate.
         */
        $inStock = $this->StoreProductVariants->subquery()
            ->applyOptions(['locale' => ''])
            ->select(['one' => 1])
            ->where(fn(QueryExpression $exp) => $exp
                ->equalFields('StoreProductVariants.store_product_id', 'StoreProducts.id')
                ->gt('StoreProductVariants.quantity', 0));
        $query->where(fn(QueryExpression $exp) => $exp->exists($inStock));

        $entitlement = fn() => $this->StoreProductEntitlements->subquery()
            ->select(['one' => 1])
            ->where(fn(QueryExpression $exp) => $exp
                ->equalFields('StoreProductEntitlements.store_product_id', 'StoreProducts.id'));

        if (empty($audiences)) {
            // User satisfies no audiences → only unrestricted products.
            $query->where(fn(QueryExpression $exp) => $exp->notExists($entitlement()));
        } else {
            $query->where(fn(QueryExpression $exp) => $exp->or(fn(QueryExpression $or) => $or
                ->notExists($entitlement())
                ->exists($entitlement()->where(['StoreProductEntitlements.audience IN' => $audiences]))));
        }

        return $query;
    }

    /**
     * Whether a user (given the audiences they satisfy) may order a single product.
     * If $product has store_product_entitlements contained, they are used; otherwise
     * they are queried.
     *
     * @param \App\Model\Entity\StoreProduct $product
     * @param array<int, string> $audiences
     */
    public function canOrder(\App\Model\Entity\StoreProduct $product, array $audiences): bool
    {
        if ($product->has('store_product_entitlements')) {
            $required = array_map(fn($e) => $e->audience, $product->store_product_entitlements);
        } else {
            $required = $this->StoreProductEntitlements->find()
                ->where(['store_product_id' => $product->id])
                ->all()->extract('audience')->toList();
        }
        if (empty($required)) {
            return true;
        }

        return count(array_intersect($required, $audiences)) > 0;
    }

    /**
     * Replace a product's entitlement audiences with the given (whitelisted) set.
     *
     * @param int $productId
     * @param array<int, string> $audiences subset of member|coach|executive
     */
    public function saveEntitlements(int $productId, array $audiences): void
    {
        $audiences = array_values(array_unique(array_intersect(
            $audiences,
            \App\Model\Table\StoreProductEntitlementsTable::AUDIENCES
        )));

        $there = $this->StoreProductEntitlements->find()->where(['store_product_id' => $productId])->all();
        $this->StoreProductEntitlements->deleteManyOrFail(
            $there
                ->reject(fn(EntityInterface $one): bool => in_array($one->get('audience'), $audiences, true))
                ->toList(),
        );
        foreach (array_diff($audiences, $there->extract('audience')->toList()) as $audience) {
            $this->StoreProductEntitlements->saveOrFail($this->StoreProductEntitlements->newEntity([
                'store_product_id' => $productId,
                'audience' => $audience,
            ]));
        }
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->decimal('base_price')
            ->requirePresence('base_price', 'create')
            ->notEmptyString('base_price');

        $validator
            ->boolean('is_active')
            ->allowEmptyString('is_active');

        $validator
            ->boolean('is_discontinued')
            ->allowEmptyString('is_discontinued');

        return $validator;
    }
}
