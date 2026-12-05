<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * EventType Entity
 *
 * @property int $id
 * @property string|null $created_by
 * @property string|null $modified_by
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property string $icon
 * @property bool $is_retired
 * @property string|null $name
 * @property \App\Model\Entity\ClubEvent[] $club_events
 * @property string $name_en
 * @property string $name_fr
 */
class ClubEventType extends Entity
{
    use TranslateTrait;
    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * Note that when '*' is set to true, this allows all unspecified fields to
     * be mass assigned. For security purposes, it is advised to set '*' to false
     * (or remove it), and explicitly make individual fields accessible as needed.
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'is_retired' => true,
        'created_by' => false,
        'modified_by' => false,
        'created' => false,
        'modified' => false,
        '_translations' => true,
        'name'          => true,
        'icon' => true,
        'events' => true,
    ];
}
