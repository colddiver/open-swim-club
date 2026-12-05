<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * MeetEventComboItem Entity
 *
 * @property int $id
 * @property int $combo_id
 * @property int $meet_session_event_id
 * @property \App\Model\Entity\MeetEventCombo $meet_event_combo
 * @property \App\Model\Entity\MeetSessionEvent $meet_session_event
 */
class MeetEventComboItem extends Entity
{
    protected array $_accessible = [
        'combo_id' => true,
        'meet_session_event_id' => true,
        'meet_event_combo' => true,
        'meet_session_event' => true,
    ];
}
