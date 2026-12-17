<?php
declare(strict_types=1);

namespace App\Model\Entity;

use App\Lib\WebAddress;
use Cake\ORM\Behavior\Translate\TranslateTrait;

/**
 * CmsMenuItem Entity
 *
 * @property int $id
 * @property int $cms_menu_id
 * @property int|null $parent_id
 * @property int $sort_order
 * @property string $link_type
 * @property int|null $cms_page_id
 * @property string|null $url
 * @property bool $opens_new_tab
 * @property bool $is_visible
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $label
 * @property string|null $localized_url this language's address, when it differs from $url
 * @property-read string $href
 * @property \App\Model\Entity\CmsMenu $cms_menu
 * @property \App\Model\Entity\CmsPage $cms_page
 * @property \App\Model\Entity\CmsMenuItem $parent_item
 * @property \App\Model\Entity\CmsMenuItem[] $child_items
 */
class CmsMenuItem extends AppEntity
{
    use TranslateTrait;

    protected array $_accessible = [
        'cms_menu_id'   => true,
        'parent_id'     => true,
        'sort_order'    => true,
        'link_type'     => true,
        'cms_page_id'   => true,
        'url'           => true,
        'opens_new_tab' => true,
        'is_visible'    => true,
        'label'         => true,
        'localized_url' => true,
        '_translations' => true,
        'cms_page'      => true,
        'child_items'   => true,
    ];

    protected function _getHref(): string
    {
        if ($this->link_type === 'cms_page' && !empty($this->cms_page?->slug)) {
            return '/content/' . $this->cms_page->slug;
        }
        $localized = (string)($this->localized_url ?? '');

        return WebAddress::safe($localized !== '' ? $localized : $this->url) ?: '#';
    }
}
