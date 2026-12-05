<?php
declare(strict_types=1);

use App\Seed\AppSeed;
use Cake\Log\Log;

/**
 * Seed the main navigation menu.
 *
 * templates/layout/default.php shows a hardcoded list of links whenever no menu
 * with the handle "main" exists — and nothing ever created one. The admin could
 * manage a menu's *items* but never the menu itself, so the navigation bar
 * looked editable while being, in fact, frozen in the template.
 *
 * This seeds that menu with the same links the fallback shows, so the visible
 * navigation does not change and the club can edit it from
 * /admin/cms/menus. Idempotent by handle: an install that already has a "main"
 * menu is left alone, items included.
 */
class CmsMenusSeed extends AppSeed
{
    public function run(): void
    {
        $menus = $this->ormTable('CmsMenus');
        $data  = $this->loadData('cms_menus');

        if ($menus->exists(['handle' => $data['handle']])) {
            return;
        }

        $this->withoutWhoDidIt('CmsMenus', function ($table) use ($data): void {
            $menu = $table->newEmptyEntity();
            $menu->set('handle', $data['handle']);
            $menu->set('label', $data['label']);

            if (!$table->save($menu, ['checkRules' => false])) {
                Log::warning('CmsMenusSeed: could not create the "' . $data['handle'] .
                    '" menu: ' . json_encode($menu->getErrors()));

                return;
            }

            $this->withoutWhoDidIt('CmsMenuItems', function ($items) use ($data, $menu): void {
                $sort = 0;
                foreach ($data['items'] as $row) {
                    $sort += 10;
                    $item = $items->newEmptyEntity();
                    $item->set('cms_menu_id', $menu->id);
                    $item->set('parent_id', null);
                    $item->set('sort_order', $sort);
                    $item->set('link_type', 'url');
                    $item->set('url', $row['url']);
                    $item->set('opens_new_tab', false);
                    $item->set('is_visible', true);

                    $translations = $this->buildTranslations($row, ['label']);
                    if (!empty($translations)) {
                        $item->set('_translations', $translations);
                    }

                    if (!$items->save($item, ['checkRules' => false])) {
                        Log::warning('CmsMenusSeed: could not seed menu item "' .
                            ($row['url'] ?? '?') . '": ' . json_encode($item->getErrors()));
                    }
                }
            });
        });
    }
}
