<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\TableRegistry;

/**
 * Event Entity
 *
 * @property int $id
 * @property int $season_id
 * @property int $club_event_type_id
 * @property \Cake\I18n\Date $date
 * @property \Cake\I18n\Time $start_time
 * @property \Cake\I18n\Time $end_time
 * @property bool|null $requires_travel
 * @property bool|null $is_tentative
 * @property string|null $legacy_location
 * @property int|null $place_id
 * @property int|null $club_committee_id
 * @property int|null $club_committee_objective_id
 * @property float|null $cost
 * @property bool|null $is_submitted
 * @property bool|null $is_approved
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $name
 * @property string|null $description
 * @property \App\Model\Entity\Season $season
 * @property \App\Model\Entity\ClubEventType $club_event_type
 * @property \App\Model\Entity\ClubCommittee $club_committee
 * @property \App\Model\Entity\ClubCommitteeObjective $club_committee_objective
 * @property \App\Model\Entity\ClubEventParticipant[] $club_event_participants
 * @property \App\Model\Entity\Place $place
 * @property string $name_en
 * @property string $name_fr
 * @property bool|null $requiresTravel
 * @property string $description_en
 * @property string $description_fr
 * @property string|null $location
 * @property string|null $url
 * @property \App\Model\Entity\User $createdBy
 * @property \App\Model\Entity\User $modifiedBy
 */
class ClubEvent extends Entity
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
        'season_id' => true,
        '_translations' => true,
        'name'          => true,
        'description'   => true,
        'club_event_type_id' => true,
        'date' => true,
        'start_time' => true,
        'end_time' => true,
        'requiresTravel' => true,
        'is_tentative' => true,
        'place_id' => true,
        'location' => true,
        'url' => true,
        'club_committee_id' => true,
        'club_committee_objective_id' => true,
        'cost' => true,
        'is_submitted' => true,
        'is_approved' => true,
        'created' => false,
        'created_by' => false,
        'modified' => false,
        'modified_by' => false,
        'createdBy' => true,
        'modifiedBy' => true,
        'season' => true,
        'event_type' => true,
        'committee' => true,
        'committee_objective' => true,
        'event_participants' => true,
    ];

    protected array $_virtual = [
        'committee_name',
        'committee_objective_name',
        'event_type_name',
        'season_name',
    ];

    protected function _getCommitteeName()
    {
        $t = TableRegistry::getTableLocator()->get('ClubCommittees');
        //get row property
        $v = $this->get('club_committee_id');
        //if not empty, get fk row, return name
        if(!empty($v))
            return $t->find()->where([$t->getAlias() . '.id' => $v])->first()?->name ?? '';
    else
            return "";
    }
    protected function _getCommitteeObjectiveName()
    {
        $t = TableRegistry::getTableLocator()->get('ClubCommitteeObjectives');
        //get row property
        $v = $this->get('club_committee_objective_id');
        //if not empty, get fk row, return name
        if(!empty($v))
            return $t->find()->where([$t->getAlias() . '.id' => $v])->first()?->name ?? '';
    else
            return "";
    }
    protected function _getEventTypeName()
    {
        $t = TableRegistry::getTableLocator()->get('ClubEventTypes');
        //get row property
        $v = $this->get('club_event_type_id');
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
}
