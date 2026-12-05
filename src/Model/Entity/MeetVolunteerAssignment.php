<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * MeetVolunteerAssignment Entity
 *
 * @property int $id
 * @property int $meet_volunteer_id
 * @property int $meet_session_id
 * @property int $meet_role_id
 * @property bool $require_evaluation
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $access_token
 * @property string|null $notes
 * @property \App\Model\Entity\MeetVolunteer $meet_volunteer
 * @property \App\Model\Entity\MeetSession $meet_session
 * @property \App\Model\Entity\MeetRole $meet_role
 */
class MeetVolunteerAssignment extends Entity
{
    protected array $_accessible = [
        'meet_volunteer_id' => true,
        'meet_session_id' => true,
        'meet_role_id' => true,
        'require_evaluation' => true,
        'created_by' => false,
        'modified_by' => false,
        'meet_volunteer' => true,
        'meet_session' => true,
        'meet_role' => true,
    ];
}
