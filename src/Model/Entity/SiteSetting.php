<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * SiteSetting Entity
 *
 * @property int $id
 * @property string $setting_key
 * @property string|null $setting_value
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 */
class SiteSetting extends Entity
{
    protected array $_accessible = [
        'setting_key' => true,
        'setting_value' => true,
        'created' => true,
        'modified' => true,
    ];
}
