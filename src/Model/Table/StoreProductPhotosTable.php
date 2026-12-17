<?php
declare(strict_types=1);

namespace App\Model\Table;

use App\Service\ServableImage;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\ORM\Behavior\Translate\EavStrategy;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * StoreProductPhotos Model
 *
 * @property \App\Model\Table\StoreProductsTable&\Cake\ORM\Association\BelongsTo $StoreProducts
 * @property \App\Model\Table\StoreProductVariantsTable&\Cake\ORM\Association\BelongsTo $StoreProductVariants
 * @method \App\Model\Entity\StoreProductPhoto newEmptyEntity()
 * @method \App\Model\Entity\StoreProductPhoto newEntity(array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreProductPhoto> newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\StoreProductPhoto get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\StoreProductPhoto findOrCreate($search, ?callable $callback = null, array $options = [])
 * @method \App\Model\Entity\StoreProductPhoto patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method array<\App\Model\Entity\StoreProductPhoto> patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\StoreProductPhoto|false save(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method \App\Model\Entity\StoreProductPhoto saveOrFail(\Cake\Datasource\EntityInterface $entity, array $options = [])
 * @method iterable<\App\Model\Entity\StoreProductPhoto>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreProductPhoto>|false saveMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreProductPhoto>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreProductPhoto> saveManyOrFail(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreProductPhoto>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreProductPhoto>|false deleteMany(iterable $entities, array $options = [])
 * @method iterable<\App\Model\Entity\StoreProductPhoto>|\Cake\Datasource\ResultSetInterface<\App\Model\Entity\StoreProductPhoto> deleteManyOrFail(iterable $entities, array $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class StoreProductPhotosTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('store_product_photos');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
        // What the photograph shows, for a reader who cannot see it; one per language.
        $this->addBehavior('Translate', [
            'strategyClass'    => EavStrategy::class,
            'defaultLocale'    => '',
            'translationTable' => 'ContentTranslations',
            'fallbackLocale'   => true,
            'fields'           => ['alt_text'],
        ]);

        $this->belongsTo('StoreProducts', [
            'foreignKey' => 'store_product_id',
        ]);
        $this->belongsTo('StoreProductVariants', [
            'foreignKey' => 'store_product_variant_id',
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->scalar('file_path')
            ->maxLength('file_path', 500)
            ->requirePresence('file_path', 'create')
            ->notEmptyString('file_path');

        $validator
            ->nonNegativeInteger('display_order')
            ->allowEmptyString('display_order');

        return $validator;
    }

    /**
     * Image types a product photo may be. Served straight by nginx, not through ServableImage, which
     * is why AVIF is here and not there.
     */
    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'avif'];

    /**
     * Move a received file into a product's or variant's photo folder and record it, last in order.
     *
     * The one way a product photo is stored: the photo manager's upload and the new-product
     * wizard both come here. The wizard used to hand its photo to Proffer, which this table has not
     * used since photos moved here, so choosing one ended the wizard in a 500.
     *
     * @param string $source A file already on this server. It is used up either way: moved into the
     *   folder when kept, deleted when not, so no caller has a temp file left to tidy.
     * @param string $extension Lower-case, one of self::EXTENSIONS.
     * @param int|null $productId The product, for a product photo.
     * @param int|null $variantId The variant, for a variant photo.
     * @return \App\Model\Entity\StoreProductPhoto|null Null when the picture is refused or nothing was saved.
     */
    public function storeFile(string $source, string $extension, ?int $productId, ?int $variantId): ?EntityInterface
    {
        if (!is_file($source)) {
            return null;
        }
        if (!in_array($extension, self::EXTENSIONS, true)) {
            unlink($source);

            return null;
        }

        $ownerCondition = $productId !== null
            ? ['store_product_id' => $productId, 'store_product_variant_id IS' => null]
            : ['store_product_variant_id' => $variantId];
        $nextOrder = $this->find()->where($ownerCondition)->count();

        $dirName = ($productId !== null ? 'product/' . $productId : 'variant/' . $variantId);
        $absDir = WWW_ROOT . 'files' . DS . 'store_product_photos' . DS . str_replace('/', DS, $dirName);
        if (!is_dir($absDir)) {
            mkdir($absDir, 0755, true);
        }
        $filename = uniqid('', true) . '.' . $extension;
        if (!rename($source, $absDir . DS . $filename)) {
            unlink($source);

            return null;
        }
        // What it is called is not what it is, and a phone writes in it where it was taken.
        if (!ServableImage::withoutMetadata($absDir . DS . $filename)) {
            unlink($absDir . DS . $filename);

            return null;
        }

        $photo = $this->newEntity([
            'store_product_id' => $productId,
            'store_product_variant_id' => $variantId,
            'file_path' => '/files/store_product_photos/' . $dirName . '/' . $filename,
            'display_order' => $nextOrder,
        ]);
        if (!$this->save($photo)) {
            unlink($absDir . DS . $filename);

            return null;
        }

        return $photo;
    }

    /**
     * Its file goes with it, whether the photo, its variant or its product was deleted. Only a file
     * that really is in the photo folder: a stored path can lead out of it.
     */
    public function afterDelete(EventInterface $event, EntityInterface $photo): void
    {
        $folder = realpath(WWW_ROOT . 'files' . DS . 'store_product_photos');
        $file = realpath((string)$photo->get('absolute_path'));
        if ($folder !== false && $file !== false && is_file($file) && str_starts_with($file, $folder . DS)) {
            unlink($file);
        }
    }
}
