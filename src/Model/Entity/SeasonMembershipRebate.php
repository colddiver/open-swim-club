<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * SeasonMembershipRebate Entity
 *
 * @property int $id
 * @property string $season_membership_id
 * @property int $season_rebate_type_id
 * @property float|string $amount
 * @property string|null $notes
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property \App\Model\Entity\SeasonMembership $season_membership
 * @property \App\Model\Entity\SeasonRebateType $season_rebate_type
 */
class SeasonMembershipRebate extends Entity
{
    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'season_membership_id'   => true,
        'season_rebate_type_id'  => true,
        'amount'                 => true,
        'notes'                  => true,
        'created'                => false,
        'created_by'             => false,
        'modified'               => false,
        'modified_by'            => false,
        'season_membership'      => true,
        'season_rebate_type'     => true,
    ];
}
