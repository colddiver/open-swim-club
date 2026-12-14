<?php
declare(strict_types=1);

namespace App\Model\Entity;


/**
 * SiteStyle Entity
 *
 * @property int $id
 * @property string $style_key
 * @property string|null $css_content
 * @property string|null $deployed_hash
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 */
class SiteStyle extends AppEntity
{
    protected array $_accessible = [
        'style_key'     => true,
        'css_content'   => true,
        'deployed_hash' => true,
    ];
}
