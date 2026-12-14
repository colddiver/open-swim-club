<?php
declare(strict_types=1);

namespace App\Model\Entity;


/**
 * MeetVolunteer Entity
 *
 * @property int $id
 * @property string|null $user_id
 * @property int $meet_id
 * @property string $first_name
 * @property string $last_name
 * @property string $email
 * @property string|null $city
 * @property string|null $phone
 * @property string|null $comments
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \App\Model\Entity\Meet $meet
 * @property \App\Model\Entity\MeetVolunteerAssignment[] $meet_volunteer_assignments
 */
class MeetVolunteer extends AppEntity
{
    protected array $_accessible = [
        'user_id' => true,
        'meet_id' => true,
        'first_name' => true,
        'last_name' => true,
        'email' => true,
        'city' => true,
        'phone' => true,
        'comments' => true,
        'meet' => true,
        'meet_volunteer_assignments' => true,
    ];

    protected function _getFullName(): string
    {
        return $this->first_name . ' ' . $this->last_name;
    }
}
