<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * MeetRegistrationEvent Entity
 *
 * @property int $id
 * @property string $meet_swimmer_registration_id
 * @property int $meet_session_event_id
 * @property int|null $seed_time
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property int|null $swim_age_group_id
 * @property int|null $computed_age
 * @property \App\Model\Entity\MeetSwimmerRegistration $meet_swimmer_registration
 * @property \App\Model\Entity\MeetSessionEvent $meet_session_event
 */
class MeetRegistrationEvent extends Entity
{
    protected array $_accessible = [
        'meet_swimmer_registration_id' => true,
        'meet_session_event_id'        => true,
        'seed_time'                    => true,
        'status'                       => true,
        'created_by'                   => false,
        'modified_by'                  => false,
        'meet_swimmer_registration'    => true,
        'meet_session_event'           => true,
    ];
}
