<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * ClubBylawDoc Entity
 *
 * @property int $id
 * @property \Cake\I18n\DateTime|null $created
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $modified_by
 * @property string|null $title
 * @property string|null $body
 */
class ClubBylawDoc extends Entity
{
    use TranslateTrait;

    protected array $_accessible = [
        'title'         => true,
        'body'          => true,
        '_translations' => true,
        'created'       => true,
        'created_by'    => true,
        'modified'      => true,
        'modified_by'   => true,
    ];
}
