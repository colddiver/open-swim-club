<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * SwimEvent Entity
 *
 * @property int $id
 * @property int $swim_event_definition_id
 * @property int $swim_gender_id
 * @property float|string|null $custom_distance_original
 * @property string|null $custom_distance_unit
 * @property float|string|null $custom_distance_in_metres
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property \App\Model\Entity\SwimEventDefinition $swim_event_definition
 * @property \App\Model\Entity\SwimGender $swim_gender
 * @property \App\Model\Entity\MeetSessionEvent[] $meet_session_events
 */
class SwimEvent extends Entity
{
    protected array $_accessible = [
        'swim_event_definition_id' => true,
        'swim_gender_id'           => true,
        'swim_event_definition'    => true,
        'swim_gender'              => true,
    ];

    /**
     * Human-readable label, e.g. "100m Freestyle (Women)" or "200m IM".
     * Requires SwimEventDefinitions.SwimStrokes and SwimGenders to be contained.
     */
    protected function _getLabel(): string
    {
        $def    = $this->swim_event_definition ?? null;
        $gender = $this->swim_gender ?? null;

        if (!$def) {
            return "Event #{$this->id}";
        }

        if ($def->is_custom_distance) {
            $distance = trim(($def->custom_distance_original ?? '') . ' ' . ($def->custom_distance_unit ?? ''));
        } else {
            $distance = $def->distance ? ((int)$def->distance) . 'm' : '';
        }

        $stroke = $def->swim_stroke?->name ?? '';
        $parts  = array_filter([$distance, $stroke]);
        $label  = implode(' ', $parts);

        if ($gender?->name) {
            $label .= ' (' . $gender->name . ')';
        }

        return $label ?: "Event #{$this->id}";
    }
}
