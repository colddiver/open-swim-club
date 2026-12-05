<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;
use Cake\ORM\Entity;

/**
 * MeetEventCombo Entity
 *
 * @property int $id
 * @property int $meet_session_id
 * @property int|null $event_number
 * @property float|string|null $fee
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $name
 * @property string|null $description
 * @property \App\Model\Entity\MeetSession $meet_session
 * @property \App\Model\Entity\MeetEventComboItem[] $meet_event_combo_items
 * @property \App\Model\Entity\MeetRegistrationEventCombo[] $meet_registration_event_combos
 */
class MeetEventCombo extends Entity
{
    // The table translates fields through TranslateBehavior, and
    // element/translation-row.php calls $entity->translation($locale),
    // which this trait provides.
    use TranslateTrait;

    protected array $_accessible = [
        'meet_session_id' => true,
        'event_number'    => true,
        'name'            => true,
        'description'     => true,
        'fee'             => true,
        'created_by' => false,
        'modified_by' => false,
        'meet_session' => true,
        'meet_event_combo_items' => true,
        'meet_swimmer_event_combos' => true,
    ];
}
