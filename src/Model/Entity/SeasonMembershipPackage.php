<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\TableRegistry;

/**
 * MembershipPackage Entity
 *
 * @property int $id
 * @property int $season_id
 * @property float|string|null $fee
 * @property \Cake\I18n\Date $available_start_date
 * @property \Cake\I18n\Date $available_end_date
 * @property \Cake\I18n\Date|null $validity_start_date
 * @property \Cake\I18n\Date|null $validity_end_date
 * @property \Cake\I18n\DateTime|null $expiry_date
 * @property bool|null $is_for_new_swimmers
 * @property bool $is_coach_package
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property float|string|null $weekly_practice_limit
 * @property float|string|null $total_practice_limit
 * @property string|null $name
 * @property string|null $description
 * @property \App\Model\Entity\Season $season
 * @property \App\Model\Entity\SeasonMembership[] $season_memberships
 * @property \App\Model\Entity\SeasonMembershipPackageFee[] $season_membership_package_fees
 * @property \App\Model\Entity\ClubFeeSchedule[] $club_fee_schedules
 * @property \App\Model\Entity\ClubPracticeGroup[] $club_practice_groups
 * @property string $name_en
 * @property string $name_fr
 * @property string $description_en
 * @property string $description_fr
 * @property float $cost
 */
class SeasonMembershipPackage extends Entity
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
        'name'          => true,
        'description'   => true,
        'season_id' => true,
        'available_start_date' => true,
        'available_end_date' => true,
        // When the package *covers*, as opposed to when it may be bought. Null
        // means the whole season -- see App\Lib\PackageValidity.
        'validity_start_date' => true,
        'validity_end_date'   => true,
        'cost' => true,
        'fee' => true,
        'expiry_date' => true,
        'is_for_new_swimmers' => true,
        'is_coach_package'    => true,
        'weekly_practice_limit' => true,
        'total_practice_limit'  => true,
        'created' => false,
        'created_by' => false,
        'modified' => false,
        'modified_by' => false,
        'season' => true,
        'memberships' => true,
        'season_membership_package_fees' => true,
        'club_fee_schedules' => true,
    ];

    protected array $_virtual = [
        'season_name',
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
}
