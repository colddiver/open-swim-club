<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * CmsWidgetTemplate Entity
 *
 * @property int $id
 * @property int $cms_widget_type_id
 * @property string $name
 * @property string|null $description
 * @property string $template_html
 * @property string|null $helper_html
 * @property bool $is_system
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $created_by
 * @property string|null $modified_by
 * @property \App\Model\Entity\CmsWidgetType $cms_widget_type
 * @property \App\Model\Entity\CmsWidget[] $cms_widgets
 */
class CmsWidgetTemplate extends Entity
{
    protected array $_accessible = [
        'cms_widget_type_id' => true,
        'name'           => true,
        'description'    => true,
        'template_html'  => true,
        'created'        => true,
        'modified'       => true,
    ];
}
