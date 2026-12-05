<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * CmsWidgetType Entity
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $created_by
 * @property string|null $modified_by
 * @property \App\Model\Entity\CmsWidgetTemplate[] $cms_widget_templates
 * @property \App\Model\Entity\CmsWidget[] $cms_widgets
 */
class CmsWidgetType extends Entity
{
    protected array $_accessible = [
        'name'     => true,
        'slug'     => true,
        'created'  => true,
        'modified' => true,
    ];
}
