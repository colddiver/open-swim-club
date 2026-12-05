<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * ClubExecutive Entity
 *
 * @property int $id
 * @property int $club_executive_role_id
 * @property string $user_id
 * @property int $season_id
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property \App\Model\Entity\ClubExecutiveRole $club_executive_role
 * @property \App\Model\Entity\User $user
 * @property \App\Model\Entity\Season $season
 * @property int $club_role_id
 */
class ClubExecutive extends Entity
{
    protected array $_accessible = [
        'club_executive_role_id' => true,
        'user_id'           => true,
        'season_id'         => true,
        'created'           => false,
        'created_by'        => false,
        'modified'          => false,
        'modified_by'       => false,
        'club_executive_role' => true,
        'user'              => true,
        'season'            => true,
    ];
}
