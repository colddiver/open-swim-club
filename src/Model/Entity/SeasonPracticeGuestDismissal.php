<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * Somebody's answer that a guest row is not the member whose name it resembles.
 *
 * @property int $id
 * @property int $season_practice_guest_id
 * @property string $user_id
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 *
 * @property \App\Model\Entity\SeasonPracticeGuest $season_practice_guest
 * @property \App\Model\Entity\User $user
 */
class SeasonPracticeGuestDismissal extends Entity
{
    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * Note that when '*' is set to true, this allows all unspecified fields to
     * be mass assigned. For security purposes, it is advised to set '*' to false
     * (or remove it), and explicitly make individual fields accessible as needed.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'season_practice_guest_id' => true,
        'user_id' => true,
        'created_by' => true,
        'season_practice_guest' => true,
        'user' => true,
    ];
}
