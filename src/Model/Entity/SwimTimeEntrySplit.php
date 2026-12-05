<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * SwimTimeEntrySplit Entity
 *
 * @property int $id
 * @property int $swim_time_entry_id
 * @property float|string $distance
 * @property int $lap_time
 * @property int $cumulative_time
 * @property \App\Model\Entity\SwimTimeEntry $swim_time_entry
 */
class SwimTimeEntrySplit extends Entity
{
    protected array $_accessible = [
        'swim_time_entry_id' => true,
        'distance'           => true,
        'lap_time'           => true,
        'cumulative_time'    => true,
        'swim_time_entry'    => true,
    ];
}
