<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * StoreProductPhoto Entity
 *
 * @property int $id
 * @property int|null $store_product_id
 * @property int|null $store_product_variant_id
 * @property string $file_path
 * @property int $display_order
 * @property-read string $url
 * @property-read string|null $absolute_path
 * @property string|null $alt_text
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \App\Model\Entity\StoreProduct $store_product
 * @property \App\Model\Entity\StoreProductVariant $store_product_variant
 */
class StoreProductPhoto extends AppEntity
{
    use TranslateTrait;

    protected array $_accessible = [
        'store_product_id'         => true,
        'store_product_variant_id' => true,
        'file_path'                => true,
        'display_order'            => true,
        'alt_text'                 => true,
        '_translations'            => true,
    ];

    /**
     * Where to load the image from, as the photo gallery asks for it (see ContentPhoto). A product's
     * photo is public, so it is the file itself.
     */
    protected function _getUrl(): string
    {
        return (string)$this->file_path;
    }

    /** Absolute filesystem path derived from the web file_path. */
    protected function _getAbsolutePath(): ?string
    {
        if (empty($this->file_path)) {
            return null;
        }
        // file_path is like /files/store_product_photos/product/5/abc.jpg
        // Map /files → WWW_ROOT . 'files'
        return WWW_ROOT . ltrim($this->file_path, '/');
    }
}
