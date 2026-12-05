<?php
declare(strict_types=1);

namespace App\Service\Cms;

use App\Model\Entity\CmsMenuItem;
use Cake\I18n\I18n;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\View\View;

/**
 * A menu as the public site shows it: its visible items, one level of children, in order, with
 * their labels in the reader's language.
 *
 * Shared by the navigation bar and by `{{menu.<handle>}}`, the placeholder the footer block uses
 * to show the `footer` menu as columns of links.
 */
class MenuTree
{
    use LocatorAwareTrait;

    /** The menu the navigation bar shows. */
    public const MAIN_HANDLE = 'main';

    /** The prefix a menu placeholder carries: `{{menu.footer}}`. */
    public const TOKEN_PREFIX = 'menu.';

    /**
     * Top-level items of a menu, each with `child_items` set, or [] when there is no such menu.
     *
     * A label with no translation in this language shows the English one. TranslateBehavior's EAV
     * strategy does not fall back when the default locale is '' -- which is every table here -- so
     * a menu whose items were created in English rendered as a row of empty links in French.
     *
     * @return array<int, \App\Model\Entity\CmsMenuItem>
     */
    public function items(string $handle): array
    {
        $menu = $this->fetchTable('CmsMenus')->find()->where(['handle' => $handle])->first();
        if ($menu === null) {
            return [];
        }

        $all = $this->fetchTable('CmsMenuItems')
            ->find('translations')
            ->contain(['CmsPages'])
            ->where([
                'CmsMenuItems.cms_menu_id' => $menu->get('id'),
                'CmsMenuItems.is_visible'  => true,
            ])
            ->orderBy(['CmsMenuItems.parent_id' => 'ASC', 'CmsMenuItems.sort_order' => 'ASC'])
            ->all();

        $lang = substr((string)I18n::getLocale(), 0, 2);
        $top = [];
        $children = [];
        foreach ($all as $item) {
            if (!$item instanceof CmsMenuItem) {
                continue;
            }
            $translations = (array)($item->get('_translations') ?? []);
            $label = (string)($translations[$lang]->label ?? '');
            if ($label === '') {
                $label = (string)($translations['en']->label ?? $item->label ?? '');
            }
            $item->set('label', $label);
            $item->setDirty('label', false);

            if ($item->parent_id === null) {
                $item->set('child_items', []);
                $top[$item->id] = $item;
            } else {
                $children[$item->parent_id][] = $item;
            }
        }
        foreach ($children as $parentId => $list) {
            if (isset($top[$parentId])) {
                $top[$parentId]->set('child_items', $list);
            }
        }

        return array_values($top);
    }

    /**
     * The `{{menu.<handle>}}` placeholders in this markup, rendered, as [key => html].
     *
     * @return array<string, string>
     */
    public function tokensIn(string $html, ?View $view = null): array
    {
        if (!str_contains($html, '{{' . self::TOKEN_PREFIX)) {
            return [];
        }
        preg_match_all('/\{\{\s*menu\.([a-z0-9_-]+)\s*\}\}/', $html, $m);

        $view ??= new View();
        $out = [];
        foreach (array_unique($m[1]) as $handle) {
            $out[self::TOKEN_PREFIX . $handle] = $view->element('menus/columns', [
                'items' => $this->items($handle),
            ]);
        }

        return $out;
    }
}
