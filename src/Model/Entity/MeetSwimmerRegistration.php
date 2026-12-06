<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * MeetSwimmerRegistration Entity
 *
 * @property string $id
 * @property string $meet_swimmer_id
 * @property string $registration_status
 * @property string $payment_status
 * @property int $wizard_step
 * @property string|null $wizard_data
 * @property float|string|null $total_amount
 * @property string|null $provider_payment_reference
 * @property string|null $payment_token
 * @property \Cake\I18n\DateTime|null $payment_requested_at
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \App\Model\Entity\MeetSwimmer $meet_swimmer
 * @property \App\Model\Entity\MeetRegistrationEvent[] $meet_registration_events
 * @property \App\Model\Entity\MeetRegistrationEventCombo[] $meet_registration_event_combos
 * @property \App\Model\Entity\StoreGroupOrderUserItem[] $store_group_order_user_items
 */
class MeetSwimmerRegistration extends Entity
{
}
