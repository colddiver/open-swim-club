<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * CmsThemeBlock Entity
 *
 * @property int $id
 * @property string $block_name
 * @property string|null $label
 * @property string|null $description
 * @property string|null $block_html
 * @property string|null $default_html
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $builder
 * @property array|null $config
 * @property string|null $generated_hash
 */
class CmsThemeBlock extends Entity
{
    protected array $_accessible = [
        'block_name'   => true,
        'label'        => true,
        'description'  => true,
        'block_html'   => true,
        'builder'      => true,
        'config'       => true,
        'generated_hash' => true,
        'default_html' => false,
    ];
}
