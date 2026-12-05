<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\Entity;

/**
 * StoreOrderStatus Entity
 *
 * @property int $id
 * @property string|null $code
 * @property bool $applies_to_individual_orders
 * @property bool $applies_to_group_orders
 * @property int $display_order
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $name
 * @property \App\Model\Entity\StoreOrder[] $store_orders
 * @property \App\Model\Entity\StoreGroupOrder[] $store_group_orders
 */
class StoreOrderStatus extends Entity
{
    // The table translates fields through TranslateBehavior, and
    // element/translation-row.php calls $entity->translation($locale),
    // which this trait provides.
    use TranslateTrait;

}
