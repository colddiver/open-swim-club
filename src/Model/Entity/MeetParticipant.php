<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * MeetParticipant Entity
 *
 * @property int $id
 * @property string $user_id
 * @property int $meet_id
 * @property bool $is_attending
 * @property bool $is_needing_transportation
 * @property bool $is_providing_transportation
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property \App\Model\Entity\User $user
 * @property \App\Model\Entity\Meet $meet
 */
class MeetParticipant extends Entity
{
    protected array $_accessible = [
        'user_id'                    => true,
        'meet_id'                    => true,
        'is_attending'               => true,
        'is_needing_transportation'  => true,
        'is_providing_transportation'=> true,
        'user'                       => true,
        'meet'                       => true,
    ];
}
