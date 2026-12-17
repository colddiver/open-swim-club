<?php
declare(strict_types=1);

namespace App\Model\Entity;

/**
 * StoreOrderItem Entity
 *
 * @property int $id
 * @property string $store_order_id
 * @property int $store_product_variant_id
 * @property int $quantity
 * @property int $quantity_received
 * @property int $quantity_cancelled
 * @property int $quantity_returned Of those received, how many are back on the shelf.
 * @property-read int $quantity_outstanding
 * @property float|string $unit_price
 * @property bool $is_gift
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \App\Model\Entity\StoreOrder $store_order
 * @property \App\Model\Entity\StoreProductVariant $store_product_variant
 */
class StoreOrderItem extends AppEntity
{
    protected array $_accessible = [
        'store_order_id'            => true,
        'store_product_variant_id'  => true,
        'quantity'                  => true,
        'quantity_received'         => true,
        'quantity_cancelled'        => true,
        'quantity_returned'         => true,
        'unit_price'                => true,
        'is_gift'                   => true,
        'store_order'               => true,
        'store_product_variant'     => true,
    ];

    /** How many of this line the buyer is still owed. */
    protected function _getQuantityOutstanding(): int
    {
        return max(0, (int)$this->get('quantity')
            - (int)$this->get('quantity_received')
            - (int)$this->get('quantity_cancelled'));
    }
}
