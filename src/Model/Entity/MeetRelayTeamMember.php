<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * MeetRelayTeamMember Entity
 *
 * @property int $id
 * @property int $meet_relay_team_id
 * @property string $meet_swimmer_id
 * @property int $position
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \App\Model\Entity\MeetRelayTeam $meet_relay_team
 * @property \App\Model\Entity\MeetSwimmer $meet_swimmer
 */
class MeetRelayTeamMember extends Entity
{
    protected array $_accessible = [
        'meet_relay_team_id' => true,
        'meet_swimmer_id'    => true,
        'position'           => true,
        'meet_relay_team'    => true,
        'meet_swimmer'       => true,
    ];
}
