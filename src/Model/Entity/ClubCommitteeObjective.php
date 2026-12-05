<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\TableRegistry;

/**
 * CommitteeObjective Entity
 *
 * @property int $id
 * @property int $club_committee_id
 * @property int $season_id
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $title
 * @property string|null $description
 * @property \App\Model\Entity\ClubCommittee $club_committee
 * @property \App\Model\Entity\Season $season
 * @property \App\Model\Entity\ClubEvent[] $club_events
 * @property string $title_en
 * @property string $title_fr
 * @property string $description_en
 * @property string $description_fr
 * @property int $committee_id
 */
class ClubCommitteeObjective extends Entity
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
        '_translations' => true,
        'title'         => true,
        'description'   => true,
        // Renamed in the schema refactor. The old name left here would be dropped on save
        // rather than rejected — mass-assignment protection doing exactly its job, silently —
        // and the insert then fails on a NOT NULL column. That is what broke adding a guest
        // to a practice; see App\Model\Entity\SeasonPracticeGuest.
        'club_committee_id' => true,
        'season_id' => true,
        'created' => false,
        'created_by' => false,
        'modified' => false,
        'modified_by' => false,
        'committee' => true,
        'season' => true,
        'events' => true,
    ];

    protected array $_virtual = [
        'committee_name',
        'season_name',
    ];

    protected function _getCommitteeName()
    {
        $t = TableRegistry::getTableLocator()->get('ClubCommittees');
        //get row property
        $v = $this->get('committee_id');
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
