<?php
declare(strict_types=1);

namespace App\Model\Entity;

/**
 * SwimEvent Entity
 *
 * @property int $id
 * @property int $swim_event_definition_id
 * @property int $swim_gender_id
 * @property float|string|null $custom_distance_original
 * @property string|null $custom_distance_unit
 * @property float|string|null $custom_distance_in_metres
 * @property-read string $distance_label
 * @property-read string $wizard_label
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property \App\Model\Entity\SwimEventDefinition $swim_event_definition
 * @property \App\Model\Entity\SwimGender $swim_gender
 * @property \App\Model\Entity\MeetSessionEvent[] $meet_session_events
 * @property-read string $label
 */
class SwimEvent extends AppEntity
{
    /** Its definition's `swim_event_type_id`; a pool event's is 1. */
    private const OPEN_WATER = 2;

    protected array $_accessible = [
        'swim_event_definition_id' => true,
        'swim_gender_id'           => true,
        'swim_event_definition'    => true,
        'swim_gender'              => true,
        'custom_distance_original' => true,
        'custom_distance_unit'     => true,
        'custom_distance_in_metres' => true,
    ];

    /**
     * The distance as people say it: as it was typed for an open-water event ("10 km"), or in metres.
     * Requires SwimEventDefinitions to be contained.
     */
    protected function _getDistanceLabel(): string
    {
        if ((float)$this->custom_distance_original > 0 && $this->custom_distance_unit) {
            $typed = rtrim(rtrim(number_format((float)$this->custom_distance_original, 2, '.', ''), '0'), '.');

            return $typed . ($this->custom_distance_unit === 'm' ? '' : ' ') . $this->custom_distance_unit;
        }
        $metres = $this->swim_event_definition?->distance;

        return $metres ? (int)$metres . 'm' : '';
    }

    /**
     * The event as the meet wizard lists it: "100m Freestyle — Women", "400m Freestyle (Relay 8×) — Women",
     * "10 km — Women" (open water is all freestyle).
     * Requires what `label` does, and SwimRelaySizes for a relay.
     */
    protected function _getWizardLabel(): string
    {
        $def = $this->swim_event_definition;
        $name = $this->distance_label;
        if ((int)$def?->swim_event_type_id !== self::OPEN_WATER) {
            $name .= ' ' . ($def?->swim_stroke->name ?? '');
            if ($def?->is_relay) {
                $size = $def->swim_relay_size?->team_size;
                $name .= ' (' . __('Relay') . ($size && $size !== 4 ? ' ' . $size . '×' : '') . ')';
            }
        }

        return $name . ' — ' . ($this->swim_gender->name ?? '');
    }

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

        $distance = $this->distance_label;

        $stroke = $def->swim_stroke?->name ?? '';
        $parts  = array_filter([$distance, $stroke]);
        $label  = implode(' ', $parts);

        if ($gender?->name) {
            $label .= ' (' . $gender->name . ')';
        }

        return $label ?: "Event #{$this->id}";
    }
}
