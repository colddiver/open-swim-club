<?php
declare(strict_types=1);

namespace App\Model\Entity;

use Cake\ORM\Entity;

/**
 * CmsWidget Entity
 *
 * @property int $id
 * @property int|null $meet_id
 * @property string $name
 * @property int $cms_widget_type_id
 * @property int $cms_widget_template_id
 * @property string|null $html_content
 * @property bool $is_active
 * @property int $sort_order
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $created_by
 * @property string|null $modified_by
 * @property int|null $season_id
 * @property string $position
 * @property string|null $store_group_order_id
 * @property string|null $builder
 * @property array|null $config
 * @property string|null $generated_hash
 * @property \App\Model\Entity\CmsWidgetType $cms_widget_type
 * @property \App\Model\Entity\CmsWidgetTemplate $cms_widget_template
 * @property \App\Model\Entity\Meet $meet
 * @property \App\Model\Entity\Season $season
 */
class CmsWidget extends Entity
{
    protected array $_accessible = [
        'name'                   => true,
        'position'               => true,
        'meet_id'                => true,
        'season_id'              => true,
        'store_group_order_id'   => true,
        'cms_widget_type_id'     => true,
        'cms_widget_template_id' => true,
        'html_content'           => true,
        'builder'                => true,
        'config'                 => true,
        'generated_hash'         => true,
        'is_active'              => true,
        'sort_order'             => true,
        'created'                => true,
        'modified'               => true,
        'meet'                   => true,
        'season'                 => true,
        'cms_widget_type'        => true,
        'cms_widget_template'    => true,
    ];
}
