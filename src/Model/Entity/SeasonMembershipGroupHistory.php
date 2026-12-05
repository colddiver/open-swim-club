<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * SeasonMembershipGroupHistory Entity
 *
 * @property int $id
 * @property string $season_membership_id
 * @property int|null $from_group_id
 * @property int|null $to_group_id
 * @property \Cake\I18n\DateTime $changed_at
 * @property string|null $changed_by
 * @property string|null $reason
 * @property \App\Model\Entity\SeasonMembership $season_membership
 * @property \App\Model\Entity\ClubPracticeGroup $from_club_practice_group
 * @property \App\Model\Entity\ClubPracticeGroup $to_club_practice_group
 * @property string|null $reason_en
 * @property string|null $reason_fr
 */
class SeasonMembershipGroupHistory extends Entity
{
    use TranslateTrait;

    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        '_translations'             => true,
        'season_membership_id'      => true,
        'from_group_id'             => true,
        'to_group_id'               => true,
        'changed_at'                => true,
        'changed_by'                => true,
        'reason'                    => true,
        'season_membership'         => true,
        'from_club_practice_group'  => true,
        'to_club_practice_group'    => true,
    ];
}
