<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * UserDuplicateDismissal Entity
 *
 * @property int $id
 * @property string $user_a_id
 * @property string $user_b_id
 * @property string|null $note
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 *
 * @property \App\Model\Entity\User $user_a
 * @property \App\Model\Entity\User $user_b
 */
class UserDuplicateDismissal extends Entity
{
    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'user_a_id' => true,
        'user_b_id' => true,
        'note' => true,
        'created' => false,
        'created_by' => false,
        'user_a' => true,
        'user_b' => true,
    ];
}
