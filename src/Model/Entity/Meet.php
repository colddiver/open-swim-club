<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * Meet Entity
 *
 * @property int $id
 * @property bool $is_externally_hosted
 * @property bool $has_club_registration
 * @property int|null $place_id
 * @property int|null $swim_course_id
 * @property \Cake\I18n\DateTime|null $start_datetime
 * @property \Cake\I18n\DateTime|null $end_datetime
 * @property \Cake\I18n\DateTime|null $registration_deadline
 * @property \Cake\I18n\DateTime|null $registration_change_deadline
 * @property float|string|null $per_meet_sanction_fee
 * @property float|string|null $per_swimmer_fee
 * @property float|string|null $club_charge_percent
 * @property float|string|null $club_charge_fixed
 * @property bool $is_published
 * @property int|null $place_type_id
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $manager_name
 * @property string|null $manager_email
 * @property string $age_rule
 * @property \Cake\I18n\Date|null $age_rule_date
 * @property string|null $meet_package_file
 * @property string|null $meet_package_dir
 * @property \Cake\I18n\DateTime|null $financials_locked_at
 * @property \Cake\I18n\DateTime|null $financials_unlocked_at
 * @property string|null $name
 * @property string|null $description
 * @property string|null $url
 * @property \App\Model\Entity\PlaceType $place_type
 * @property \App\Model\Entity\Place $place
 * @property \App\Model\Entity\SwimCourse|null $swim_course
 * @property \App\Model\Entity\MeetSession[] $meet_sessions
 * @property \App\Model\Entity\MeetFee[] $meet_fees
 * @property \App\Model\Entity\MeetRuleGroup[] $meet_rule_groups
 * @property \App\Model\Entity\MeetSwimmer[] $meet_swimmers
 * @property \App\Model\Entity\SwimTimeEntry[] $swim_time_entries
 * @property \Cake\Datasource\EntityInterface[] $meet_external_ids
 * @property \App\Model\Entity\MeetVolunteer[] $meet_volunteers
 * @property \App\Model\Entity\MeetParticipant[] $meet_participants
 * @property \App\Model\Entity\StoreGroupOrder[] $store_group_orders
 * @property \App\Model\Entity\StoreProduct[] $store_products
 * @property string $name_en
 * @property string $name_fr
 * @property string|null $description_en
 * @property string|null $description_fr
 * @property int|null $course_id
 * @property float|null $place_hourly_cost
 * @property \App\Model\Entity\MeetEventCombo[] $meet_event_combos
 */
class Meet extends Entity
{
    use TranslateTrait;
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
        '_translations'                => true,
        'name'                         => true,
        'description'                  => true,
        'start_datetime'               => true,
        'end_datetime'                 => true,
        'place_type_id'             => true,
        'registration_deadline'        => true,
        'registration_change_deadline' => true,
        'manager_name'                 => true,
        'manager_email'                => true,
        'age_rule'                     => true,
        'age_rule_date'                => true,
        'place_id'                  => true,
        'facility'                     => true,
        'swim_course_id'               => true,
        'swim_course'                  => true,
        'is_externally_hosted'         => true,
        'has_club_registration'        => true,
        'url'                          => true,
        'per_meet_sanction_fee'        => true,
        'per_swimmer_fee'              => true,
        'club_charge_percent'          => true,
        'club_charge_fixed'            => true,
        'place_hourly_cost'         => true,
        'is_published'                 => true,
        'meet_package_file'            => true,
        'meet_package_dir'             => true,
        'created'                      => false,
        'created_by'                   => false,
        'modified'                     => false,
        'modified_by'                  => false,
        'meet_sessions'                => true,
        'meet_fees'                    => true,
        'meet_event_combos'            => true,
        'meet_rule_groups'             => true,
        'meet_swimmers'                => true,
        'meet_volunteers'              => true,
        'store_products'               => true,
    ];
}
