<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * ClubFeeSchedule Entity
 *
 * @property int $id
 * @property int $club_fee_type_id
 * @property int|null $season_id
 * @property int|null $club_governing_body_year_id
 * @property float|string $amount
 * @property float|string $non_refundable_amount
 * @property \Cake\I18n\Date|null $non_refundable_after
 * @property \Cake\I18n\Date|null $valid_from
 * @property \Cake\I18n\Date|null $valid_until
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property \App\Model\Entity\ClubFeeType $club_fee_type
 * @property \App\Model\Entity\Season $season
 * @property \App\Model\Entity\ClubGoverningBodyYear $club_governing_body_year
 * @property \App\Model\Entity\SeasonMembershipPackageFee[] $season_membership_package_fees
 */
class ClubFeeSchedule extends Entity
{
    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'club_fee_type_id'            => true,
        'season_id'                   => true,
        'club_governing_body_year_id' => true,
        'amount'                      => true,
        'non_refundable_amount'       => true,
        'non_refundable_after'        => true,
        'valid_from'                  => true,
        'valid_until'                 => true,
        'created'                     => false,
        'created_by'                  => false,
        'modified'                    => false,
        'modified_by'                 => false,
        'club_fee_type'               => true,
        'season'                      => true,
        'club_governing_body_year'    => true,
        'season_membership_package_fees' => true,
    ];
}
