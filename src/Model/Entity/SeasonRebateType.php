<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * SeasonRebateType Entity
 *
 * @property int $id
 * @property string $code
 * @property bool $is_percentage
 * @property float|string $amount
 * @property float|string|null $max_amount
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $name
 * @property string|null $notes
 * @property string|null $description
 * @property \App\Model\Entity\SeasonRebateRule[] $season_rebate_rules
 * @property \App\Model\Entity\SeasonMembershipRebate[] $season_membership_rebates
 * @property string $description_en
 * @property string $description_fr
 */
class SeasonRebateType extends Entity
{
    use TranslateTrait;

    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '_translations'           => true,
        'name'                    => true,
        'notes'                   => true,
        'code'                    => true,
        'description'             => true,
        'is_percentage'           => true,
        'amount'                  => true,
        'max_amount'              => true,
        'created'                 => false,
        'created_by'              => false,
        'modified'                => false,
        'modified_by'             => false,
        'season_rebate_rules'     => true,
        'season_membership_rebates' => true,
    ];
}
