<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * StoreInventoryMovement Entity
 *
 * @property int $id
 * @property int $store_product_variant_id
 * @property int $change_amount
 * @property int $store_inventory_movement_reason_id
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \App\Model\Entity\StoreProductVariant $store_product_variant
 * @property \App\Model\Entity\StoreInventoryMovementReason $store_inventory_movement_reason
 */
class StoreInventoryMovement extends Entity
{
}
