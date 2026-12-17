<?php
declare(strict_types=1);

namespace App\Model\Entity;

use App\Lib\SwimTime;

/**
 * SwimTimeEntry Entity
 *
 * @property int $id
 * @property int|null $swim_age_group_id
 * @property int $swim_gender_id
 * @property int|null $meet_id
 * @property int|null $practice_id
 * @property int|null $meet_session_event_id
 * @property int|null $meet_relay_team_id
 * @property int $swim_event_id
 * @property int|null $swim_course_id
 * @property string|null $sub_event_name
 * @property string|null $club_name
 * @property string|null $club_code
 * @property \Cake\I18n\Date $date
 * @property int|null $time
 * @property bool $is_valid
 * @property string|null $invalid_reason_code
 * @property \Cake\I18n\Date|null $seed_time_date
 * @property int|null $seed_time
 * @property int|null $seed_time_improvement
 * @property string|null $notes
 * @property int|null $place
 * @property bool $is_personal_best
 * @property bool $is_editable
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property bool $counts_for_club_records
 * @property bool $club_records_locked
 * @property bool $splits_fetched
 * @property string|null $save_key
 * @property string|null $source_service
 * @property string|null $source_external_id
 * @property \App\Model\Entity\SwimAgeGroup|null $swim_age_group
 * @property \App\Model\Entity\SwimGender $swim_gender
 * @property \App\Model\Entity\Meet $meet
 * @property \App\Model\Entity\SeasonPractice $season_practice
 * @property \App\Model\Entity\MeetSessionEvent|null $meet_session_event
 * @property \App\Model\Entity\MeetRelayTeam|null $meet_relay_team
 * @property \App\Model\Entity\SwimEvent $swim_event
 * @property \App\Model\Entity\SwimCourse|null $swim_course
 * @property \App\Model\Entity\SwimTimeEntrySwimmer[] $swim_time_entry_swimmers
 * @property \App\Model\Entity\SwimTimeEntrySplit[] $swim_time_entry_splits
 */
class SwimTimeEntry extends AppEntity
{
    protected array $_accessible = [
        'swim_age_group_id'      => true,
        'swim_gender_id'         => true,
        'meet_id'                => true,
        'practice_id'            => true,
        'meet_session_event_id'  => true,
        'meet_relay_team_id'     => true,
        'swim_event_id'          => true,
        'swim_course_id'         => true,
        'sub_event_name'         => true,
        'club_name'              => true,
        'club_code'              => true,
        'date'                   => true,
        'time'                   => true,
        'is_valid'               => true,
        'invalid_reason_code'    => true,
        'seed_time_date'         => true,
        'seed_time'              => true,
        'seed_time_improvement'  => true,
        'notes'                  => true,
        'place'                  => true,
        'is_personal_best'       => true,
        'is_editable'            => true,
        'counts_for_club_records' => true,
        'club_records_locked'    => true,
        'splits_fetched'         => true,
        'save_key'               => true,
        'source_service'         => true,
        'source_external_id'     => true,
        'swim_age_group'         => true,
        'swim_gender'            => true,
        'meet'                   => true,
        'season_practice'        => true,
        'swim_event'             => true,
        'swim_time_entry_swimmers' => true,
    ];

    /**
     * Format time as m:ss.cc, e.g. 6345 → "1:03.45"
     */
    protected function _getFormattedTime(): ?string
    {
        return $this->_formatCentiseconds($this->time);
    }

    protected function _getFormattedSeedTime(): ?string
    {
        return $this->_formatCentiseconds($this->seed_time);
    }

    /**
     * Times are stored in centiseconds — MsoService::parseTime() returns
     * seconds * 100 + hundredths, and the record board and SwimTime::format()
     * both read them that way. This used to divide by 10 as though they were
     * milliseconds, which rendered a 31.00 s swim as 3.10.
     */
    private function _formatCentiseconds(?int $centiseconds): ?string
    {
        return SwimTime::format($centiseconds);
    }
}
