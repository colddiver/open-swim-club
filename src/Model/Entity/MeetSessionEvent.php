<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * MeetSessionEvent Entity
 *
 * @property int $id
 * @property int $meet_session_id
 * @property int $swim_event_id
 * @property int|null $event_number
 * @property string|null $event_letter
 * @property-read string|null $event_code
 * @property int|null $age_min
 * @property int|null $age_max
 * @property bool $is_open
 * @property int $display_order
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property \App\Model\Entity\MeetSession $meet_session
 * @property \App\Model\Entity\SwimEvent $swim_event
 * @property \App\Model\Entity\MeetRegistrationEvent[] $meet_registration_events
 * @property \App\Model\Entity\MeetEventComboItem[] $meet_event_combo_items
 * @property \App\Model\Entity\MeetRelayTeam[] $meet_relay_teams
 * @property int $meet_event_id
 */
class MeetSessionEvent extends Entity
{
    /**
     * The host's name for the event: the number and its letter (`1A`, `101U`), or the number alone,
     * or null when the event has no number. What an entry file and a heat sheet call it.
     */
    protected function _getEventCode(): ?string
    {
        if ($this->event_number === null) {
            return null;
        }

        return $this->event_number . (string)$this->event_letter;
    }

    protected function _getDistance(): string
    {
        $def = $this->swim_event?->swim_event_definition ?? null;
        if (!$def) { return '—'; }
        if ($def->is_custom_distance) {
            return ($def->custom_distance_original ?? '') . ' ' . ($def->custom_distance_unit ?? '');
        }
        return $def->distance ? $def->distance . 'm' : '—';
    }

    protected function _getStroke(): string
    {
        return $this->swim_event?->swim_event_definition?->swim_stroke?->name ?? '—';
    }

    protected function _getGenderId(): string
    {
        return $this->swim_event?->swim_gender?->name ?? '—';
    }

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
        'meet_session_id'    => true,
        'swim_event_id'      => true,
        'event_number'       => true,
        'event_letter'       => true,
        'age_min'            => true,
        'age_max'            => true,
        'is_open'            => true,
        'display_order'      => true,
        'created'            => false,
        'created_by'         => false,
        'modified'           => false,
        'modified_by'        => false,
        'meet_session'       => true,
        'swim_event'         => true,
        'meet_registration_events' => true,
        'meet_event_combo_items'   => true,
    ];
}
