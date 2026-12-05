<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * MeetSwimmer Entity
 *
 * @property string $id
 * @property int $meet_id
 * @property string $first_name
 * @property string $last_name
 * @property \Cake\I18n\Date|null $date_of_birth
 * @property int|null $swim_gender_id
 * @property string|null $club_name
 * @property string|null $club_code
 * @property string|null $email
 * @property string|null $user_id
 * @property \Cake\I18n\DateTime|null $email_verified_at
 * @property bool $is_registered_with_governing_body
 * @property string|null $registration_number
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \App\Model\Entity\SwimGender $swim_gender
 * @property \App\Model\Entity\Meet $meet
 * @property \App\Model\Entity\MeetSwimmerRegistration[] $meet_swimmer_registrations
 */
class MeetSwimmer extends Entity
{
    protected array $_accessible = [
        'meet_id'                            => true,
        'first_name'                         => true,
        'last_name'                          => true,
        'date_of_birth'                      => true,
        'swim_gender_id'                     => true,
        'swim_gender'                        => true,
        'club_name'                          => true,
        'club_code'                          => true,
        'email'                              => true,
        'user_id'                            => true,
        'email_verification_token'           => true,
        'email_verified_at'                  => true,
        'is_registered_with_governing_body'  => true,
        'registration_number'                => true,
        'meet'                               => true,
        'meet_swimmer_registrations'         => true,
    ];

    protected function _getFullName(): string
    {
        return $this->first_name . ' ' . $this->last_name;
    }
}
