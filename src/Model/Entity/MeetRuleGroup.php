<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * MeetRuleGroup Entity
 *
 * @property int $id
 * @property int $meet_id
 * @property int|null $session_id
 * @property string|null $rule_type
 * @property string|null $event_category
 * @property string $scope
 * @property string $logic
 * @property int|null $min_required
 * @property int|null $max_allowed
 * @property string|null $description
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property \App\Model\Entity\Meet $meet
 * @property \App\Model\Entity\MeetSession $meet_session
 * @property \App\Model\Entity\MeetRuleItem[] $meet_rule_items
 */
class MeetRuleGroup extends Entity
{
    protected array $_accessible = [
        'meet_id'      => true,
        'session_id'   => true,
        'rule_type'      => true,
        'event_category' => true,
        'scope'          => true,
        'logic'          => true,
        'min_required' => true,
        'max_allowed'  => true,
        'description'  => true,
        'created_by'   => false,
        'modified_by'  => false,
        'meet'         => true,
        'meet_session' => true,
        'meet_rule_items' => true,
    ];
}
