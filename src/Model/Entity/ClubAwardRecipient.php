<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\TableRegistry;

/**
 * AwardRecipient Entity
 *
 * @property int $id
 * @property string|null $created_by
 * @property string|null $modified_by
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property int $season_id
 * @property string $user_id
 * @property int $club_award_id
 * @property string|null $message
 * @property \App\Model\Entity\Season $season
 * @property \App\Model\Entity\User $user
 * @property \App\Model\Entity\ClubAward $club_award
 * @property int $award_id
 * @property string $message_en
 * @property string $message_fr
 */
class ClubAwardRecipient extends Entity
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
        'created_by' => false,
        'modified_by' => false,
        'created' => false,
        'modified' => false,
        'season_id' => true,
        'user_id' => true,
        // Renamed in the schema refactor. The old name left here would be dropped on save
        // rather than rejected — mass-assignment protection doing exactly its job, silently —
        // and the insert then fails on a NOT NULL column. That is what broke adding a guest
        // to a practice; see App\Model\Entity\SeasonPracticeGuest.
        'club_award_id' => true,
        '_translations' => true,
        'message'       => true,
        'season' => true,
        'user' => true,
        'award' => true,
    ];

    protected array $_virtual = [
        'award_name',
        'season_name',
        'user_name',
    ];

    protected function _getAwardName()
    {
        $t = TableRegistry::getTableLocator()->get('ClubAwards');
        //get row property
        $v = $this->get('award_id');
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
    protected function _getUserName()
    {
        $t = TableRegistry::getTableLocator()->get('Users');
        //get row property
        $v = $this->get('user_id');
        //if not empty, get fk row, return name
        if(!empty($v))
            return $t->find()->where([$t->getAlias() . '.id' => $v])->first()?->FullName ?? '';
        else
            return "";
    }
}
