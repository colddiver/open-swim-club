<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * SwimEventDefinition Entity
 *
 * @property int $id
 * @property int $swim_event_type_id
 * @property int $swim_stroke_id
 * @property float|string|null $distance
 * @property bool $is_custom_distance
 * @property bool $is_relay
 * @property int|null $swim_relay_size_id
 * @property float|string|null $max_course_length
 * @property \App\Model\Entity\SwimEventType $swim_event_type
 * @property \App\Model\Entity\SwimStroke $swim_stroke
 * @property \App\Model\Entity\SwimRelaySize $swim_relay_size
 * @property \App\Model\Entity\SwimEvent[] $swim_events
 */
class SwimEventDefinition extends Entity
{
}
