<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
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
 * @property string $name_en
 * @property string $name_fr
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 */
class SwimCourse extends Entity
{
    use TranslateTrait;
    protected array $_accessible = [
        '_translations' => true,
        'name'          => true,
        'acronym'       => true,
        'distance'      => true,
        'created'       => false,
        'created_by'    => false,
        'modified'      => false,
        'modified_by'   => false,
    ];
}
