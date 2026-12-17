<?php
declare(strict_types=1);

namespace App\Model\Entity;

/**
 * StoreGroupOrderUserItem Entity
 *
 * @property int $id
 * @property string $store_group_order_id
 * @property string|null $meet_swimmer_registration_id
 * @property string|null $user_id
 * @property string|null $season_membership_id
 * @property int $store_product_variant_id
 * @property int $quantity
 * @property string|null $unit_price What each was sold for; null on an item from before it was kept.
 * @property bool $is_paid
 * @property bool $is_received
 * @property \Cake\I18n\DateTime|null $received_at
 * @property string|null $notes
 * @property string $status
 * @property \Cake\I18n\DateTime|null $status_changed_at
 * @property string|null $status_notes
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \App\Model\Entity\StoreGroupOrder $store_group_order
 * @property \App\Model\Entity\StoreProductVariant $store_product_variant
 * @property \App\Model\Entity\MeetSwimmerRegistration $meet_swimmer_registration
 * @property \App\Model\Entity\User $user
 */
class StoreGroupOrderUserItem extends AppEntity
{
    protected array $_accessible = [
        'store_group_order_id'          => true,
        'season_membership_id'          => true,
        'meet_swimmer_registration_id'  => true,
        'user_id'                       => true,
        'store_product_variant_id'      => true,
        'quantity'                      => true,
        'unit_price'                    => true,
        'is_paid'                       => true,
        'is_received'                   => true,
        'received_at'                   => true,
        'notes'                         => true,
        'status'                        => true,
        'status_changed_at'             => true,
        'status_notes'                  => true,
        'store_group_order'             => true,
        'store_product_variant'         => true,
        'meet_swimmer_registration'     => true,
    ];
}
