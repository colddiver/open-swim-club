<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * StoreProductVariant Entity
 *
 * @property int $id
 * @property int $store_product_id
 * @property string|null $size
 * @property float|string|null $price
 * @property int $quantity
 * @property string|null $photo
 * @property string|null $photo_dir
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $color
 * @property \App\Model\Entity\StoreProductPhoto[] $store_product_photos
 * @property \App\Model\Entity\StoreProduct $store_product
 * @property \App\Model\Entity\StoreOrderItem[] $store_order_items
 * @property \App\Model\Entity\StoreInventoryMovement[] $store_inventory_movements
 * @property-read string $variant_name
 * @property-read string $label
 */
class StoreProductVariant extends AppEntity
{
    use TranslateTrait;

    /* Not its product, orders or photos: see StoreProduct. */
    /**
     * `quantity_shown`: the count the edit form was opened with, read by ProductVariantsController::edit()
     * to know how much it was corrected by.
     */
    public const TRANSIENT = ['quantity_shown'];

    protected array $_accessible = [
        'store_product_id'      => true,
        'size'                  => true,
        'color'                 => true,
        'price'                 => true,
        'quantity'              => true,
        '_translations'         => true,
    ];

    /** First variant photo URL, or null if the variant has no photos. */
    protected function _getPhotoUrl(): ?string
    {
        $photos = $this->store_product_photos ?? [];
        return !empty($photos) ? $photos[0]->file_path : null;
    }

    /**
     * Variant's first photo if available, otherwise the parent product's first photo.
     * Returns null if neither has photos.
     */
    protected function _getDisplayPhotoUrl(): ?string
    {
        $photos = $this->store_product_photos ?? [];
        if (!empty($photos)) {
            return $photos[0]->file_path;
        }
        return $this->store_product?->photo_url ?? null;
    }

    /**
     * Effective price: variant price override or parent base_price.
     */
    protected function _getEffectivePrice(): ?float
    {
        // "0.00" is not empty: a variant given a price of nothing is free.
        if (!empty($this->price)) {
            return (float)$this->price;
        }

        // A product with a price of nothing has none.
        return (float)($this->store_product->base_price ?? 0) ?: null;
    }

    /**
     * What tells this variant apart from the product's others: "Large / Red", "Medium", "Navy" --
     * or an empty string for a product sold in one size and colour.
     *
     * Every screen that names a variant should use this rather than the size alone. Two variants
     * can share a size, and "Large" twice in a picker is a coin toss for the member.
     */
    protected function _getVariantName(): string
    {
        $parts = array_filter([trim((string)$this->size), trim((string)$this->color)], fn($p) => $p !== '');

        return implode(' / ', $parts);
    }

    /**
     * Human-readable label, e.g. "Large / Red" or just "Medium"; "Default" when there is neither.
     */
    protected function _getLabel(): string
    {
        return $this->variant_name !== '' ? $this->variant_name : (string)__('Default');
    }
}
