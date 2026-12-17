<?php
declare(strict_types=1);

namespace App\Model\Entity;

use App\Lib\LocalDate;
use Cake\ORM\TableRegistry;

/**
 * Practice Entity
 *
 * @property int $id
 * @property \Cake\I18n\Date $date
 * @property \Cake\I18n\Time $start_time
 * @property \Cake\I18n\Time $end_time
 * @property int $season_id
 * @property int|null $place_id
 * @property int|null $place_type_id
 * @property int|null $club_workout_id
 * @property int|null $distance
 * @property int|null $attendance
 * @property bool $is_cancelled
 * @property bool|null $is_not_regular_datetime
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $lanes
 * @property int|null $lane_capacity
 * @property \Cake\I18n\Date|null $regular_date
 * @property \Cake\I18n\Time|null $regular_start_time
 * @property \Cake\I18n\Time|null $regular_end_time
 * @property int|null $regular_place_id
 * @property \App\Model\Entity\Season $season
 * @property \App\Model\Entity\Place $place
 * @property \App\Model\Entity\ClubWorkout $club_workout
 * @property \App\Model\Entity\SeasonPracticeGuest[] $season_practice_guests
 * @property \App\Model\Entity\ClubCoach[] $club_coaches
 * @property \App\Model\Entity\SeasonMembership[] $season_memberships
 * @property \App\Model\Entity\ClubPracticeGroup[] $club_practice_groups
 * @property \App\Model\Entity\User $createdBy
 * @property \App\Model\Entity\User $modifiedBy
 */
class SeasonPractice extends AppEntity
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
        'date' => true,
        'start_time' => true,
        'end_time' => true,
        'season_id' => true,
        'place_id' => true,
        'place_type_id' => true,
        'club_workout_id' => true,
        'distance' => true,
        'lanes' => true,
        'lane_capacity' => true,
        'attendance' => true,
        'is_cancelled' => true,
        'is_not_regular_datetime' => true,
        'created' => false,
        'created_by' => false,
        'modified' => false,
        'modified_by' => false,
        'createdBy' => false,
        'modifiedBy' => false,
        'season' => true,
        'place' => true,
        // The add form's practice groups (club_practice_groups._ids).
        'club_practice_groups' => true,
    ];

    protected array $_virtual = [
        'place_name',
        'season_name',
        'workout_name',
    ];

    protected function _getPlaceName()
    {
        $t = TableRegistry::getTableLocator()->get('Places');
        //get row property
        $v = $this->get('place_id');
        //if not empty, get fk row, return name
        if(!empty($v))
            return $t->find()->where([$t->getAlias() . '.id' => $v])->first()?->name ?? '';
    else
            return "";
    }
    protected function _getSeasonName()
    {
        $t = TableRegistry::getTableLocator()->get('Seasons');
        //get row property
        $v = $this->get('season_id');
        //if not empty, get fk row, return name
        if(!empty($v))
            return $t->find()->where([$t->getAlias() . '.id' => $v])->first()?->name ?? '';
    else
            return "";
    }

    /**
     * The attached workout's type: a workout has no name of its own.
     */
    protected function _getWorkoutName(): string
    {
        $id = $this->get('club_workout_id');
        if (empty($id)) {
            return '';
        }
        /** @var \App\Model\Entity\ClubWorkout|null $workout */
        $workout = TableRegistry::getTableLocator()->get('ClubWorkouts')->find()
            ->where(['ClubWorkouts.id' => $id])
            ->first();

        return $workout === null ? '' : (string)$workout->workout_type_name;
    }
    public function _getName() {
        // "Tuesday (Feb 7) 7:30 PM - 9:00 PM", "Mardi (7 févr.) 19:30 - 21:00"
        $date = $this->get('date');

        return ucfirst(LocalDate::parts($date, 'EEEE')) . ' (' . LocalDate::parts($date, 'MMMd') . ') '
            . LocalDate::time($this->get('start_time')) . ' - ' . LocalDate::time($this->get('end_time'));
    }
}
