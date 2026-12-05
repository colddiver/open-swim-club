<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * StorePurchaseOrderItem Entity
 *
 * @property int $id
 * @property string $store_purchase_order_id
 * @property int $store_product_variant_id
 * @property int $quantity
 * @property int|null $quantity_received
 * @property float|string $unit_cost
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \App\Model\Entity\StorePurchaseOrder $store_purchase_order
 * @property \App\Model\Entity\StoreProductVariant $store_product_variant
 */
class StorePurchaseOrderItem extends Entity
{
    protected array $_accessible = [
        'store_purchase_order_id'  => true,
        'store_product_variant_id' => true,
        'quantity'                 => true,
        'unit_cost'                => true,
    ];

    /** What the supplier charged for this line, before tax and shipping. */
    protected function _getLineTotal(): float
    {
        return round((float)$this->get('unit_cost') * (int)$this->get('quantity'), 2);
    }
}
