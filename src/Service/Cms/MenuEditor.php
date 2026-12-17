<?php
declare(strict_types=1);

namespace App\Service\Cms;

use App\Model\Entity\CmsMenu;
use App\Model\Entity\CmsMenuItem;
use App\Model\Entity\CmsPage;
use App\Service\Cms\Builder\FooterBuilder;
use App\Service\Cms\Builder\MenuBuilder;
use App\Service\ContentTokens;
use Cake\I18n\I18n;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\View\View;

/**
 * A menu in the visual editor: its rows as editor state, and editor state back into rows.
 *
 * An item's label is translated per language. Its address is the `url` column -- one address for
 * every language -- plus `localized_url` for a language whose address differs; the editor's
 * "same address in every language" box is simply that override being empty.
 */
class MenuEditor
{
    use LocatorAwareTrait;

    /** The menus the site shows, by handle, and where. */
    public const KNOWN = [
        MenuTree::MAIN_HANDLE       => 'Main navigation',
        FooterBuilder::MENU_HANDLE  => 'Footer links',
    ];

    /** @return array<string, string> handle => what it is, for people */
    public static function known(): array
    {
        return [
            MenuTree::MAIN_HANDLE      => __('The navigation bar at the top of every page'),
            FooterBuilder::MENU_HANDLE => __('The links in the site footer, in columns'),
        ];
    }

    /** The schema, with this site's published pages to link to. */
    public function builder(): MenuBuilder
    {
        $pages = [];
        $wording = new Wording(substr((string)I18n::getLocale(), 0, 2));
        $rows = $this->fetchTable('CmsPages')->find('translations')
            ->where(['status' => 'published'])
            ->orderBy(['CmsPages.slug' => 'ASC'])
            ->all();
        foreach ($rows as $page) {
            $title = $wording->of($page, 'title');
            $path  = '/content/' . $page->get('slug');
            $pages[(int)$page->get('id')] = $title !== '' ? $title . ' (' . $path . ')' : $path;
        }

        return new MenuBuilder($pages);
    }

    // ── Rows → state ─────────────────────────────────────────────────────────

    /**
     * @param array<string> $locales
     * @return array<string, mixed>
     */
    public function state(CmsMenu $menu, array $locales): array
    {
        $rows = $this->fetchTable('CmsMenuItems')->find('translations')
            ->where(['CmsMenuItems.cms_menu_id' => $menu->id])
            ->orderBy([
                'CmsMenuItems.parent_id'  => 'ASC',
                'CmsMenuItems.sort_order' => 'ASC',
                'CmsMenuItems.id'         => 'ASC',
            ])
            ->all();

        $top = [];
        $children = [];
        foreach ($rows as $row) {
            if (!$row instanceof CmsMenuItem) {
                continue;
            }
            $item = $this->itemState($row, $locales);
            if ($row->parent_id === null) {
                $top[(int)$row->id] = $item;
            } else {
                $children[(int)$row->parent_id][] = $item;
            }
        }
        foreach ($children as $parentId => $list) {
            if (isset($top[$parentId])) {
                $top[$parentId]['items'] = $list;
            } else {
                // An orphan (its parent deleted by hand) is shown at the top rather than lost.
                foreach ($list as $orphan) {
                    $top[] = $orphan;
                }
            }
        }

        return ['meta' => [], 'settings' => [], 'items' => array_values($top)];
    }

    /**
     * @param array<string> $locales
     * @return array<string, mixed>
     */
    private function itemState(CmsMenuItem $row, array $locales): array
    {
        $translations = (array)($row->get('_translations') ?? []);
        $labels = [];
        $urls = [];
        foreach ($locales as $i => $locale) {
            $labels[$locale] = (string)($translations[$locale]->label ?? '');
            $urls[$locale] = $i === 0
                ? (string)($row->url ?? '')
                : (string)($translations[$locale]->localized_url ?? '');
        }

        return [
            'uid'    => 'm' . $row->id,
            'id'     => (int)$row->id,
            'type'   => 'item',
            'fields' => [
                'label'         => ['values' => $labels],
                'link_type'     => (string)$row->link_type,
                'url'           => ['values' => $urls],
                'cms_page_id'   => $row->cms_page_id !== null ? (string)$row->cms_page_id : '',
                'opens_new_tab' => (bool)$row->opens_new_tab,
                'is_visible'    => (bool)$row->is_visible,
            ],
            'items'  => [],
        ];
    }

    // ── State → rows ─────────────────────────────────────────────────────────

    /**
     * Make the menu's rows what the state says: update the ones it names, create the new ones,
     * delete the ones it no longer has. One transaction.
     *
     * @param array<string, mixed> $state normalised against builder()
     * @param array<string> $locales
     */
    public function save(CmsMenu $menu, array $state, array $locales): bool
    {
        $table = $this->fetchTable('CmsMenuItems');

        return (bool)$table->getConnection()->transactional(function () use ($table, $menu, $state, $locales): bool {
            $existing = [];
            foreach ($table->find('translations')->where(['CmsMenuItems.cms_menu_id' => $menu->id])->all() as $row) {
                if ($row instanceof CmsMenuItem) {
                    $existing[(int)$row->id] = $row;
                }
            }

            $kept = [];
            $write = function (array $items, ?int $parentId) use (&$write, &$kept, $menu, $existing, $locales): bool {
                foreach (array_values($items) as $i => $item) {
                    $row = $existing[(int)($item['id'] ?? 0)] ?? new CmsMenuItem([], ['source' => 'CmsMenuItems']);
                    $id = $this->writeItem($row, $item, $menu, $parentId, ($i + 1) * 10, $locales);
                    if ($id === null) {
                        return false;
                    }
                    $kept[$id] = true;
                    if (!$write((array)($item['items'] ?? []), $id)) {
                        return false;
                    }
                }

                return true;
            };
            if (!$write((array)($state['items'] ?? []), null)) {
                return false;
            }

            // Children first, so nothing is left pointing at a deleted parent.
            $gone = array_diff_key($existing, $kept);
            uasort($gone, function (CmsMenuItem $a, CmsMenuItem $b): int {
                return ($b->parent_id !== null) <=> ($a->parent_id !== null);
            });
            foreach ($gone as $row) {
                if (!$table->delete($row)) {
                    return false;
                }
            }

            return true;
        });
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string> $locales
     */
    private function writeItem(
        CmsMenuItem $row,
        array $item,
        CmsMenu $menu,
        ?int $parentId,
        int $sort,
        array $locales,
    ): ?int {
        $table  = $this->fetchTable('CmsMenuItems');
        $f      = (array)$item['fields'];
        $labels = (array)($f['label']['values'] ?? []);
        $urls   = (array)($f['url']['values'] ?? []);
        $first  = $locales[0];
        $pageId = (string)($f['cms_page_id'] ?? '');
        $type   = ($f['link_type'] ?? 'url') === 'cms_page' && $pageId !== '' ? 'cms_page' : 'url';

        $row->patch([
            'cms_menu_id'   => $menu->id,
            'parent_id'     => $parentId,
            'sort_order'    => $sort,
            'link_type'     => $type,
            'cms_page_id'   => $pageId !== '' ? (int)$pageId : null,
            'url'           => ($urls[$first] ?? '') !== '' ? $urls[$first] : null,
            'opens_new_tab' => (bool)($f['opens_new_tab'] ?? false),
            'is_visible'    => (bool)($f['is_visible'] ?? true),
        ], ['guard' => false]);

        $clear = [];
        foreach ($locales as $locale) {
            $label = (string)($labels[$locale] ?? '');
            $url   = $locale === $first ? '' : (string)($urls[$locale] ?? '');
            if ($url === (string)($urls[$first] ?? '')) {
                $url = '';      // the same address is no override
            }
            if ($label === '' && $url === '') {
                $clear[$locale] = ['label', 'localized_url'];
                continue;
            }
            $translation = $row->translation($locale);
            $translation->set('label', $label);
            $translation->set('localized_url', $url);
            if ($label === '') {
                $clear[$locale][] = 'label';
            }
            if ($url === '') {
                $clear[$locale][] = 'localized_url';
            }
        }
        $row->setDirty('_translations', true);

        $saved = $table->save($row);
        if ($saved === false) {
            return null;
        }

        // A blank is no translation, not an empty one: the English shows instead (see MenuTree).
        foreach ($clear as $locale => $fields) {
            // Change History has the item itself.
            $this->fetchTable('ContentTranslations')->deleteAll([
                'model'       => 'CmsMenuItems',
                'foreign_key' => $saved->id,
                'locale'      => $locale,
                'field IN'    => $fields,
            ]);
        }

        return (int)$saved->id;
    }

    // ── Preview ──────────────────────────────────────────────────────────────

    /**
     * The menu as the site would show it in one language, from unsaved state.
     *
     * @param array<string, mixed> $state normalised
     */
    public function preview(CmsMenu $menu, array $state, string $lang, array $locales): string
    {
        $slugs = [];
        foreach ($this->fetchTable('CmsPages')->unhydratedFind()->select(['id', 'slug'])->all() as $p) {
            $slugs[(int)$p['id']] = (string)$p['slug'];
        }

        $build = function (array $items) use (&$build, $lang, $locales, $slugs): array {
            $out = [];
            foreach ($items as $item) {
                $f = (array)$item['fields'];
                if (empty($f['is_visible'])) {
                    continue;
                }
                $pick = function (array $values) use ($lang, $locales): string {
                    $v = (string)($values[$lang] ?? '');

                    return $v !== '' ? $v : (string)($values[$locales[0]] ?? '');
                };
                $pageId = (int)($f['cms_page_id'] ?? 0);
                $entity = new CmsMenuItem([
                    'label'         => $pick((array)($f['label']['values'] ?? [])),
                    'link_type'     => ($f['link_type'] ?? 'url') === 'cms_page' && $pageId ? 'cms_page' : 'url',
                    'url'           => $pick((array)($f['url']['values'] ?? [])),
                    'opens_new_tab' => !empty($f['opens_new_tab']),
                    'cms_page'      => isset($slugs[$pageId]) ? new CmsPage(['slug' => $slugs[$pageId]]) : null,
                    'child_items'   => $build((array)($item['items'] ?? [])),
                ]);
                $out[] = $entity;
            }

            return $out;
        };

        $items = $build((array)($state['items'] ?? []));
        $element = $menu->handle === MenuTree::MAIN_HANDLE ? 'menus/navbar' : 'menus/columns';

        return (new View())->element($element, ['items' => $items]);
    }

    // ── Creating the known menus ─────────────────────────────────────────────

    /**
     * Create one of the menus the site shows, already filled in with what the site shows today:
     * the navigation bar's built-in links, or the footer's links read out of its HTML.
     *
     * @param array<string> $locales
     */
    public function create(string $handle, array $locales): ?CmsMenu
    {
        if (!isset(self::KNOWN[$handle])) {
            return null;
        }
        $menus = $this->fetchTable('CmsMenus');
        /** @var \App\Model\Entity\CmsMenu|null $existing */
        $existing = $menus->find()->where(['handle' => $handle])->first();
        if ($existing !== null) {
            return $existing;
        }

        /** @var \App\Model\Entity\CmsMenu $menu */
        $menu = $menus->newEntity(['handle' => $handle, 'label' => self::KNOWN[$handle]]);
        if (!$menus->save($menu)) {
            return null;
        }

        $state = $handle === MenuTree::MAIN_HANDLE
            ? $this->defaultMainState($locales)
            : $this->legacyFooterState($locales);
        if ($state['items'] && !$this->save($menu, $state, $locales)) {
            return null;
        }

        return $menu;
    }

    /**
     * The links the navigation bar shows while no "main" menu exists, as editor state. Read from
     * the seed's data file, which is also what CmsMenusSeed installs -- one list, not two.
     *
     * @param array<string> $locales
     * @return array<string, mixed>
     */
    public function defaultMainState(array $locales): array
    {
        $file = CONFIG . 'Seeds/data/cms_menus_seed.php';
        $data = is_file($file) ? include $file : null;
        $items = [];
        foreach ((array)(is_array($data) ? ($data['items'] ?? []) : []) as $row) {
            $labels = [];
            foreach ($locales as $locale) {
                $labels[$locale] = (string)($row["{$locale}_label"] ?? '');
            }
            $items[] = $this->newItem($labels, [$locales[0] => (string)$row['url']], $locales);
        }

        return ['meta' => [], 'settings' => [], 'items' => $items];
    }

    /**
     * The footer's links, read out of the site_footer block's HTML, as editor state: each column
     * heading a top-level item, each link under it a child. Wording that is a token comes in with
     * the token's value in every language. Empty when the footer is not HTML of that shape (or is
     * already the visual editor's).
     *
     * @param array<string> $locales
     * @return array<string, mixed>
     */
    public function legacyFooterState(array $locales): array
    {
        $block = $this->fetchTable('CmsThemeBlocks')->find()->where(['block_name' => 'site_footer'])->first();
        $columns = $block !== null && $block->get('builder') === null
            ? FooterBuilder::legacyColumns((string)$block->get('block_html'))
            : null;
        if (!$columns) {
            return ['meta' => [], 'settings' => [], 'items' => []];
        }

        $keys = [];
        array_walk_recursive($columns, function ($v, $k) use (&$keys): void {
            if ($k === 'key') {
                $keys[] = (string)$v;
            }
        });
        $values = (new ContentTokens())->valuesFor($keys, $locales);
        $read = function (?array $field) use ($values, $locales): array {
            $out = array_fill_keys($locales, '');
            if ($field === null) {
                return $out;
            }
            if (isset($field['key'])) {
                return array_merge($out, $values[$field['key']] ?? []);
            }

            return array_merge($out, array_intersect_key((array)($field['values'] ?? []), $out));
        };

        $items = [];
        foreach ($columns as $column) {
            $children = [];
            foreach ($column['links'] as $link) {
                $children[] = $this->newItem($read($link['text']), $read($link['url']), $locales);
            }
            $heading = $this->newItem($read($column['heading']), [], $locales);
            $heading['items'] = $children;
            $items[] = $heading;
        }

        return ['meta' => [], 'settings' => [], 'items' => $items];
    }

    /**
     * @param array<string, string> $labels
     * @param array<string, string> $urls
     * @param array<string> $locales
     * @return array<string, mixed>
     */
    private function newItem(array $labels, array $urls, array $locales): array
    {
        $blank = array_fill_keys($locales, '');

        return [
            'uid'    => AbstractBlockBuilder::uid(),
            'type'   => 'item',
            'fields' => [
                'label'         => ['values' => array_merge($blank, array_intersect_key($labels, $blank))],
                'link_type'     => 'url',
                'url'           => ['values' => array_merge($blank, array_intersect_key($urls, $blank))],
                'cms_page_id'   => '',
                'opens_new_tab' => false,
                'is_visible'    => true,
            ],
            'items'  => [],
        ];
    }
}
