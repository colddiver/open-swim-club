<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * StoreGroupOrderItem Entity
 *
 * @property int $id
 * @property string $store_group_order_id
 * @property int $store_product_variant_id
 * @property int|null $min_quantity
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \App\Model\Entity\StoreGroupOrder $store_group_order
 * @property \App\Model\Entity\StoreProductVariant $store_product_variant
 */
class StoreGroupOrderItem extends Entity
{
    protected array $_accessible = [
        'store_group_order_id'     => true,
        'store_product_variant_id' => true,
        'min_quantity'             => true,
        'store_group_order'        => true,
        'store_product_variant'    => true,
    ];
}
