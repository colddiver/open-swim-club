<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\TableRegistry;
use Cake\Core\Configure;

/**
 * Coach Entity
 *
 * @property int $id
 * @property string $user_id
 * @property int $season_id
 * @property float|string|null $fee
 * @property bool|null $is_swimmer_registration_paid
 * @property bool|null $is_coach_registration_paid
 * @property bool|null $is_place_pass_provided
 * @property bool|null $is_club_membership_waived
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string $fee_type
 * @property int|null $club_coach_role_id
 * @property string|null $biography
 * @property \App\Model\Entity\User $user
 * @property \App\Model\Entity\Season $season
 * @property \App\Model\Entity\ClubCoachRole $club_coach_role
 * @property \App\Model\Entity\SeasonPractice[] $season_practices
 * @property bool|null $is_facility_pass_provided
 * @property string|null $biography_en
 * @property string|null $biography_fr
 * @property \App\Model\Entity\User $createdBy
 * @property \App\Model\Entity\User $modifiedBy
 */
class ClubCoach extends Entity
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
        'user_id' => true,
        'season_id' => true,
        'fee' => true,
        'fee_type' => true,
        'club_coach_role_id' => true,
        'is_swimmer_registration_paid' => true,
        'is_coach_registration_paid' => true,
        'is_place_pass_provided' => true,
        'is_club_membership_waived' => true,
        'biography' => true,
        '_translations' => true,
        'created' => false,
        'created_by' => false,
        'modified' => false,
        'modified_by' => false,
        'createdBy' => true,
        'modifiedBy' => true,
        'user' => true,
        'season' => true,
        'practices' => true,
    ];

    protected array $_virtual = [
        'is_coach_registration_name',
        'is_swimmer_registration_name',
        'season_name',
        'user_name',
    ];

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
