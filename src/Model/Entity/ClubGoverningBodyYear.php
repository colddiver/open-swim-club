<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * ClubGoverningBodyYear Entity
 *
 * @property int $id
 * @property int $club_governing_body_id
 * @property string $year_label
 * @property \Cake\I18n\Date $start_date
 * @property \Cake\I18n\Date $end_date
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $club_registration_number
 * @property \Cake\I18n\Date|null $club_registered_on
 * @property \App\Model\Entity\ClubGoverningBody $club_governing_body
 * @property \App\Model\Entity\ClubFeeSchedule[] $club_fee_schedules
 * @property \App\Model\Entity\ClubGoverningBodyRegistration[] $club_governing_body_registrations
 */
class ClubGoverningBodyYear extends Entity
{
    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'club_governing_body_id' => true,
        'year_label'             => true,
        'start_date'             => true,
        'end_date'               => true,
        // The club's own registration with the governing body for this year.
        // Recording it is what makes the annual club fee real in the books.
        'club_registration_number' => true,
        'club_registered_on'       => true,
        'created'                => false,
        'created_by'             => false,
        'modified'               => false,
        'modified_by'            => false,
        'club_governing_body'              => true,
        'club_fee_schedules'               => true,
        'club_governing_body_registrations' => true,
    ];
}
