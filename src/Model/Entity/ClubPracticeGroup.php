<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * ClubPracticeGroup Entity
 *
 * @property int $id
 * @property int $sort_order
 * @property string|null $color
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $name
 * @property string|null $description
 * @property \App\Model\Entity\SeasonPractice[] $season_practices
 * @property \App\Model\Entity\SeasonMembershipPackage[] $season_membership_packages
 * @property \App\Model\Entity\SeasonMembership[] $season_memberships
 * @property string $name_en
 * @property string $name_fr
 * @property string $description_en
 * @property string $description_fr
 */
class ClubPracticeGroup extends Entity
{
    use TranslateTrait;

    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '_translations'    => true,
        'name'             => true,
        'description'      => true,
        'sort_order'       => true,
        'color'            => true,
        'created'          => false,
        'created_by'       => false,
        'modified'         => false,
        'modified_by'      => false,
        'season_practices'  => true,
        'season_memberships' => true,
    ];
}
