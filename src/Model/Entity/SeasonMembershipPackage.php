<?php
declare(strict_types=1);

namespace App\Model\Entity;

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
 * @property string $labelled_name
 * @property \App\Model\Entity\Season $season
 * @property \App\Model\Entity\SeasonMembership[] $season_memberships
 * @property \App\Model\Entity\SeasonMembershipPackageFee[] $season_membership_package_fees
 * @property \App\Model\Entity\ClubFeeSchedule[] $club_fee_schedules
 * @property \App\Model\Entity\ClubPracticeGroup[] $club_practice_groups
 */
class SeasonMembershipPackage extends AppEntity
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
        'season_membership_package_fees' => true,
        'club_fee_schedules' => true,
    ];

    protected array $_virtual = [
        'season_name',
    ];

    /**
     * Who may buy it, going by whether they are registered with the governing body for the season's
     * year. Null is a season with no such year: nobody can tell, so nothing is held back.
     */
    public function isOpenTo(?bool $registered): bool
    {
        return $registered === null
            || $this->is_coach_package
            || $this->is_for_new_swimmers === null
            || $this->is_for_new_swimmers !== $registered;
    }

    /** "New swimmer" or "Returning swimmer"; null for a package that is for anybody, or for coaches. */
    public function audienceLabel(): ?string
    {
        if ($this->is_coach_package || $this->is_for_new_swimmers === null) {
            return null;
        }

        return $this->is_for_new_swimmers ? __('New swimmer') : __('Returning swimmer');
    }

    /**
     * The name with who it is for after it. A club sells the same package to new and to returning
     * swimmers under one name, at two prices, so the name alone does not say which one it is.
     */
    protected function _getLabelledName(): string
    {
        $name = (string)($this->name ?? '');
        $audience = $this->audienceLabel();

        return $audience === null ? $name : trim($name . ' (' . $audience . ')');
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
