<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * StoreOrder Entity
 *
 * @property string $id
 * @property int $season_id
 * @property string|null $user_id
 * @property string|null $season_membership_id
 * @property string|null $meet_swimmer_registration_id
 * @property int $store_order_status_id
 * @property float|string $total
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property \App\Model\Entity\Season $season
 * @property \App\Model\Entity\User $user
 * @property \App\Model\Entity\MeetSwimmerRegistration $meet_swimmer_registration
 * @property \App\Model\Entity\SeasonMembership $season_membership
 * @property \App\Model\Entity\StoreOrderStatus $store_order_status
 * @property \App\Model\Entity\StoreOrderItem[] $store_order_items
 */
class StoreOrder extends Entity
{
    protected array $_accessible = [
        'season_id'              => true,
        'season_membership_id'   => true,
        // Set when the order was bought with a meet entry rather than by a
        // logged-in shopper; the entry is then who the goods belong to.
        'meet_swimmer_registration_id' => true,
        'user_id'                => true,
        'store_order_status_id'  => true,
        'total'                  => true,
        'created'                => false,
        'created_by'             => false,
        'modified'               => false,
        'modified_by'            => false,
        'season'                 => true,
        'user'                   => true,
        'store_order_status'     => true,
        'store_order_items'      => true,
        'meet_swimmer_registration' => true,
    ];
}
