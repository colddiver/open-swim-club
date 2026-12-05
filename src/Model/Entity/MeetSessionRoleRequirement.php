<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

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
class MeetSessionRoleRequirement extends Entity
{
    protected array $_accessible = [
        'meet_session_id' => true,
        'meet_role_id' => true,
        'required_count' => true,
        'created_by' => false,
        'modified_by' => false,
        'meet_session' => true,
        'meet_role' => true,
    ];
}
