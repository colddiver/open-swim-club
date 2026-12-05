<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * CmsMenu Entity
 *
 * @property int $id
 * @property string $handle
 * @property string $label
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \App\Model\Entity\CmsMenuItem[] $cms_menu_items
 */
class CmsMenu extends Entity
{
    protected array $_accessible = [
        'handle'         => true,
        'label'          => true,
        'cms_menu_items' => true,
    ];
}
