<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * StoreProduct Entity
 *
 * @property int $id
 * @property string $base_price
 * @property bool $is_active
 * @property bool $is_discontinued
 * @property string|null $photo
 * @property string|null $photo_dir
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $name
 * @property string|null $description
 * @property \App\Model\Entity\StoreProductPhoto[] $store_product_photos
 * @property \App\Model\Entity\StoreProductVariant[] $store_product_variants
 * @property \App\Model\Entity\Meet[] $meets
 * @property \App\Model\Entity\Season[] $seasons
 * @property \App\Model\Entity\StoreProductEntitlement[] $store_product_entitlements
 */
class StoreProduct extends AppEntity
{
    use TranslateTrait;

    /*
     * The variants and photos are not here: each is saved by its own screen. Taken from the product's
     * form, a photo could name any file on the server, and a variant of another product be changed.
     */
    protected array $_accessible = [
        '_translations'          => true,
        'name'                   => true,
        'description'            => true,
        'base_price'             => true,
        'is_active'              => true,
        'is_discontinued'        => true,
        'created'                => false,
        'created_by'             => false,
        'modified'               => false,
        'modified_by'            => false,
    ];

    /** First photo's web path, or null if no photos. */
    protected function _getPhotoUrl(): ?string
    {
        $photos = $this->store_product_photos ?? [];
        return !empty($photos) ? $photos[0]->file_path : null;
    }
}
