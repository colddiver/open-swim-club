<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * MeetRuleItem Entity
 *
 * @property int $id
 * @property int $meet_rule_group_id
 * @property string $item_type
 * @property int|null $item_id
 * @property \App\Model\Entity\MeetRuleGroup $meet_rule_group
 */
class MeetRuleItem extends Entity
{
    protected array $_accessible = [
        'meet_rule_group_id' => true,
        'item_type' => true,
        'item_id' => true,
        'created_by' => false,
        'modified_by' => false,
        'meet_rule_group' => true,
    ];
}
