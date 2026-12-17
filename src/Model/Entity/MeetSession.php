<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * MeetSession Entity
 *
 * @property int $id
 * @property int $meet_id
 * @property \Cake\I18n\Date|null $date
 * @property \Cake\I18n\Time|null $start_time
 * @property \Cake\I18n\Time|null $end_time
 * @property \Cake\I18n\Time|null $warm_up_start_time
 * @property \Cake\I18n\Time|null $warm_up_end_time
 * @property int|null $place_id
 * @property int|null $tech_meeting_place_id
 * @property \Cake\I18n\DateTime|null $tech_meeting_datetime
 * @property string|null $additional_instructions
 * @property int $swim_course_id
 * @property float|string|null $place_hourly_cost
 * @property string|null $pauses
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $lanes
 * @property string|null $heat_sheet_json
 * @property string|null $timekeeper_json
 * @property string|null $name
 * @property string|null $event_notes
 * @property \App\Model\Entity\Meet $meet
 * @property \App\Model\Entity\Place $place
 * @property \App\Model\Entity\Place $tech_meeting_place
 * @property \App\Model\Entity\SwimCourse $swim_course
 * @property \App\Model\Entity\MeetSessionEvent[] $meet_session_events
 * @property \App\Model\Entity\MeetSessionRoleRequirement[] $meet_session_role_requirements
 * @property \App\Model\Entity\MeetVolunteerAssignment[] $meet_volunteer_assignments
 * @property \App\Model\Entity\MeetEventCombo[] $meet_event_combos
 */
class MeetSession extends AppEntity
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
        'meet_id' => true,
        // Missing until December 2026, so every session the wizard or a meet package made was
        // saved in the column's default course, whatever the form or the file said.
        'swim_course_id' => true,
        '_translations' => true,
        'name'          => true,
        'date' => true,
        'start_time' => true,
        'end_time' => true,
        'warm_up_start_time' => true,
        'warm_up_end_time' => true,
        'place_id' => true,
        'place_hourly_cost' => true,
        // Missing until December 2026 too: heats were seeded into all of the pool's lanes.
        'lanes' => true,
        'tech_meeting_place_id' => true,
        'tech_meeting_datetime'    => true,
        'additional_instructions'  => true,
        'event_notes' => true,
        'pauses'           => true,
        'heat_sheet_json'  => true,
        'timekeeper_json'  => true,
        'created' => false,
        'created_by' => false,
        'modified' => false,
        'modified_by' => false,
        'meet' => true,
        'place' => true,
        'meet_session_events' => true,
        'meet_session_role_requirements' => true,
    ];
}
