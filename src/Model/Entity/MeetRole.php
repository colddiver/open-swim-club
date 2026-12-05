<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * MeetRole Entity
 *
 * @property int $id
 * @property bool $is_core_official
 * @property int|null $number_required
 * @property bool $per_session
 * @property bool $per_pool_lane
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $name
 * @property string|null $description
 * @property \App\Model\Entity\MeetSessionRoleRequirement[] $meet_session_role_requirements
 * @property \App\Model\Entity\MeetVolunteerAssignment[] $meet_volunteer_assignments
 */
class MeetRole extends Entity
{
    use TranslateTrait;
    protected array $_accessible = [
        '_translations'    => true,
        'name'             => true,
        'description'      => true,
        'is_core_official' => true,
        'number_required'  => true,
        'per_session'      => true,
        'per_pool_lane'    => true,
        'created_by'       => false,
        'modified_by'      => false,
        'meet_session_role_requirements' => true,
        'meet_volunteer_assignments'     => true,
    ];
}
