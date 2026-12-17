<?php
declare(strict_types=1);

namespace App\Model\Entity;

/**
 * MeetRelayTeam Entity
 *
 * @property int $id
 * @property int $meet_session_event_id
 * @property string|null $team_name
 * @property string|null $club_code
 * @property string|null $team_code
 * @property int|null $seed_time
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property \App\Model\Entity\MeetSessionEvent $meet_session_event
 * @property \App\Model\Entity\MeetRelayTeamMember[] $meet_relay_team_members
 */
class MeetRelayTeam extends AppEntity
{
    protected array $_accessible = [
        'meet_session_event_id'  => true,
        'team_name'              => true,
        'club_code'              => true,
        'team_code'              => true,
        'seed_time'              => true,
        'meet_session_event'     => true,
        'meet_relay_team_members'=> true,
    ];
}
