<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * SwimServiceClub Entity
 *
 * @property int $id
 * @property string $service_identifier
 * @property string $club_code
 * @property string|null $external_club_id
 * @property string|null $club_name
 * @property bool $is_own_club
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 */
class SwimServiceClub extends Entity
{
    protected array $_accessible = [
        'service_identifier' => true,
        'club_code'          => true,
        'external_club_id'   => true,
        'club_name'          => true,
        'is_own_club'        => true,
    ];

    /** Codes are compared against imported entry data, so store them one way. */
    protected function _setClubCode(?string $value): ?string
    {
        $code = strtoupper(trim((string)$value));

        return $code === '' ? null : $code;
    }
}
