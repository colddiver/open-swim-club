<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * ClubGoverningBodyRegistration Entity
 *
 * @property int $id
 * @property string $user_id
 * @property int $club_governing_body_year_id
 * @property \Cake\I18n\Date $registered_on
 * @property string|null $registration_number
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property \App\Model\Entity\ClubGoverningBodyYear $club_governing_body_year
 * @property \App\Model\Entity\User $user
 */
class ClubGoverningBodyRegistration extends Entity
{
    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'user_id'                    => true,
        'club_governing_body_year_id' => true,
        'registered_on'              => true,
        'registration_number'        => true,
        'created'                    => false,
        'created_by'                 => false,
        'modified'                   => false,
        'modified_by'                => false,
        'club_governing_body_year'   => true,
        'user'                       => true,
    ];
}
