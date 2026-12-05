<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * MeetRegistrationEventCombo Entity
 *
 * @property int $id
 * @property string $meet_swimmer_registration_id
 * @property int $meet_event_combo_id
 * @property \App\Model\Entity\MeetSwimmerRegistration $meet_swimmer_registration
 * @property \App\Model\Entity\MeetEventCombo $meet_event_combo
 */
class MeetRegistrationEventCombo extends Entity
{
    protected array $_accessible = [
        'meet_swimmer_registration_id' => true,
        'meet_event_combo_id'          => true,
        'status'                       => true,
        'meet_swimmer_registration'    => true,
        'meet_event_combo'             => true,
    ];
}
