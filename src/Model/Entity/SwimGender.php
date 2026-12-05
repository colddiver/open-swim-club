<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * Gender Entity
 *
 * @property int $id
 * @property bool $applies_to_individuals
 * @property bool $applies_to_events
 * @property string|null $name
 * @property string|null $acronym
 */
class SwimGender extends Entity
{
    use TranslateTrait;

    protected array $_accessible = [
        '_translations'          => true,
        'name'                   => true,
        'applies_to_individuals' => true,
        'applies_to_events'      => true,
    ];
}
