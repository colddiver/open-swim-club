<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * SwimTimeEntrySwimmer Entity
 *
 * @property int $id
 * @property int $swim_time_entry_id
 * @property string|null $user_id
 * @property string|null $meet_swimmer_id
 * @property \App\Model\Entity\SwimTimeEntry $swim_time_entry
 * @property \App\Model\Entity\User $user
 * @property \App\Model\Entity\MeetSwimmer $meet_swimmer
 */
class SwimTimeEntrySwimmer extends Entity
{
    protected array $_accessible = [
        'swim_time_entry_id' => true,
        'user_id'            => true,
        'meet_swimmer_id'    => true,
        'swim_time_entry'    => true,
        'user'               => true,
        'meet_swimmer'       => true,
    ];
}
