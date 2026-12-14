<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * StoreInventoryMovementReason Entity
 *
 * @property int $id
 * @property string|null $code
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $name
 * @property \App\Model\Entity\StoreInventoryMovement[] $store_inventory_movements
 */
class StoreInventoryMovementReason extends AppEntity
{
    // The table translates fields through TranslateBehavior, and
    // element/translation-row.php calls $entity->translation($locale),
    // which this trait provides.
    use TranslateTrait;

}
