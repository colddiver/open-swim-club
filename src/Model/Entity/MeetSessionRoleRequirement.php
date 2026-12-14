<?php
declare(strict_types=1);

namespace App\Model\Entity;


/**
 * MeetSessionRoleRequirement Entity
 *
 * @property int $id
 * @property int $meet_session_id
 * @property int $meet_role_id
 * @property int $required_count
 * @property \App\Model\Entity\MeetSession $meet_session
 * @property \App\Model\Entity\MeetRole $meet_role
 */
class MeetSessionRoleRequirement extends AppEntity
{
    protected array $_accessible = [
        'meet_session_id' => true,
        'meet_role_id' => true,
        'required_count' => true,
        'meet_session' => true,
        'meet_role' => true,
    ];
}
