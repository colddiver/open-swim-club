<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * SeasonMembershipPackageFee Entity
 *
 * @property int $id
 * @property int $season_membership_package_id
 * @property int $club_fee_schedule_id
 * @property int $sort_order
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \App\Model\Entity\SeasonMembershipPackage $season_membership_package
 * @property \App\Model\Entity\ClubFeeSchedule $club_fee_schedule
 */
class SeasonMembershipPackageFee extends Entity
{
    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'season_membership_package_id' => true,
        'club_fee_schedule_id'         => true,
        'sort_order'                   => true,
        'created'                      => false,
        'modified'                     => false,
        'season_membership_package'    => true,
        'club_fee_schedule'            => true,
    ];
}
