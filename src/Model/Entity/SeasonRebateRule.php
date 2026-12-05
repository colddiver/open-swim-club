<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * SeasonRebateRule Entity
 *
 * @property int $id
 * @property int $season_rebate_type_id
 * @property int|null $season_id
 * @property int|null $min_family_members
 * @property int|null $min_age
 * @property int|null $max_age
 * @property bool|null $requires_student_status
 * @property bool|null $requires_senior_status
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \App\Model\Entity\SeasonRebateType $season_rebate_type
 * @property \App\Model\Entity\Season $season
 */
class SeasonRebateRule extends Entity
{
    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'season_rebate_type_id'   => true,
        'season_id'               => true,
        'min_family_members'      => true,
        'min_age'                 => true,
        'max_age'                 => true,
        'requires_student_status' => true,
        'requires_senior_status'  => true,
        'created'                 => false,
        'modified'                => false,
        'season_rebate_type'      => true,
        'season'                  => true,
    ];
}
