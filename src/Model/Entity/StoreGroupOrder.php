<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * StoreGroupOrder Entity
 *
 * @property string $id
 * @property int|null $season_id
 * @property int|null $meet_id
 * @property float|string|null $min_total_amount
 * @property int|null $min_total_quantity
 * @property \Cake\I18n\DateTime $deadline
 * @property int $store_order_status_id
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property \App\Model\Entity\Season $season
 * @property \App\Model\Entity\Meet $meet
 * @property \App\Model\Entity\StoreOrderStatus $store_order_status
 * @property \App\Model\Entity\StorePurchaseOrder[] $store_purchase_orders
 * @property \App\Model\Entity\StoreGroupOrderItem[] $store_group_order_items
 * @property \App\Model\Entity\StoreGroupOrderUserItem[] $store_group_order_user_items
 */
class StoreGroupOrder extends Entity
{
    protected array $_accessible = [
        'meet_id'               => true,
        'season_id'             => true,
        'deadline'              => true,
        'min_total_amount'      => true,
        'min_total_quantity'    => true,
        'store_order_status_id' => true,
        'created_by'            => false,
        'modified_by'           => false,
        'meet'                  => true,
        'season'                => true,
        'store_group_order_items' => true,
    ];
}
