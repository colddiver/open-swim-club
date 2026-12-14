<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * Course Entity
 *
 * @property int $id
 * @property int|null $distance
 * @property string|null $name
 * @property string|null $acronym
 * @property \App\Model\Entity\Meet[] $meets
 * @property \App\Model\Entity\Place[] $places
 */
class SwimCourse extends AppEntity
{
    use TranslateTrait;
    protected array $_accessible = [
        '_translations' => true,
        'name'          => true,
        'acronym'       => true,
        'distance'      => true,
    ];
}
