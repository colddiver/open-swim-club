<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * PlaceType Entity
 *
 * @property int $id
 * @property bool $is_system_type
 * @property \Cake\I18n\DateTime|null $created
 * @property int|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property int|null $modified_by
 * @property string|null $name
 * @property \App\Model\Entity\Place[] $places
 */
class PlaceType extends Entity
{
    use TranslateTrait;

    protected array $_accessible = [
        '_translations'  => true,
        'name'           => true,
        'is_system_type' => false,
        'created'        => false,
        'created_by'     => false,
        'modified'       => false,
        'modified_by'    => false,
    ];
}
