<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * StoreProductEntitlement entity.
 *
 * One allowed audience for a product. A product with no entitlement rows is
 * orderable by any authenticated user; otherwise a user may order if they match
 * ANY of the product's audiences.
 *
 * @property int $id
 * @property int $store_product_id
 * @property string $audience
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \App\Model\Entity\StoreProduct $store_product
 */
class StoreProductEntitlement extends Entity
{
    protected array $_accessible = [
        'store_product_id' => true,
        'audience'         => true,
        'created'          => true,
        'modified'         => true,
        'store_product'    => true,
    ];
}
