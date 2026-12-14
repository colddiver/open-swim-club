<?php
declare(strict_types=1);

namespace App\Model\Entity;


/**
 * MeetRuleItem Entity
 *
 * @property int $id
 * @property int $meet_rule_group_id
 * @property string $item_type
 * @property int|null $item_id
 * @property \App\Model\Entity\MeetRuleGroup $meet_rule_group
 */
class MeetRuleItem extends AppEntity
{
    protected array $_accessible = [
        'meet_rule_group_id' => true,
        'item_type' => true,
        'item_id' => true,
        'meet_rule_group' => true,
    ];
}
