<?php
declare(strict_types=1);

namespace App\Controller\Admin\Cms;

use App\Controller\AppController;
use App\Model\Table\CmsMenuItemsTable;
use App\Model\Table\CmsMenusTable;
use App\Service\Cms\MenuEditor;
use App\Service\Cms\MenuTree;
use App\Service\Cms\VisualBlocks;
use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;

class MenusController extends AppController
{
    /**
     * Tables this controller reaches for, held as properties so its actions can read
     * `$this->Thing` rather than fetching one each time.
     *
     * Declared rather than conjured: PHP 8.2 deprecates creating a property that was never
     * declared, and in debug mode CakePHP renders each deprecation into the page before any header
     * is sent -- which then makes every redirect from the controller fail with "headers already
     * sent". The assignments themselves are unchanged.
     */
    protected CmsMenusTable $CmsMenus;
    protected CmsMenuItemsTable $CmsMenuItems;

    /** The handle AppController looks up to build the public navigation. */
    public const MAIN_HANDLE = MenuTree::MAIN_HANDLE;


    public function initialize(): void
    {
        parent::initialize();
        $this->CmsMenus     = $this->fetchTable('CmsMenus');
        $this->CmsMenuItems = $this->fetchTable('CmsMenuItems');
    }

    public function index(): void
    {
        $cmsMenus = $this->CmsMenus->find()
            ->contain(['CmsMenuItems'])
            ->all();
        $this->set(compact('cmsMenus'));
    }

    /**
     * A menu in the visual editor: its links as cards to drag, nest and open, with the menu's
     * preview beside them. POST saves the whole menu at once.
     */
    public function view(?string $id = null): ?Response
    {
        /** @var \App\Model\Entity\CmsMenu $cmsMenu */
        $cmsMenu = $this->CmsMenus->get((int)$id);
        $editor  = new MenuEditor();
        $builder = $editor->builder();
        $locales = $this->_locales();

        if ($this->request->is(['post', 'put'])) {
            $state = json_decode((string)$this->request->getData('state'), true);
            if (!is_array($state)) {
                $this->Flash->error(__('Nothing was received from the editor. Your changes were not saved.'));
            } else {
                $visual = new VisualBlocks();
                $state  = $visual->normalise($builder, $state, $locales);
                foreach ($visual->warnings() as $warning) {
                    $this->Flash->warning($warning);
                }
                if ($editor->save($cmsMenu, $state, $locales)) {
                    $this->Flash->success(__('Menu saved.'));

                    return $this->redirect(['action' => 'view', $cmsMenu->id]);
                }
                $this->Flash->error(__('The menu could not be saved. Please try again.'));
            }
        }

        $this->set('cmsMenu', $cmsMenu);
        $this->set('schema', $builder->schema());
        $this->set('state', $editor->state($cmsMenu, $locales));
        $this->set('locales', $locales);
        $this->set('where', MenuEditor::known()[$cmsMenu->handle] ?? null);

        return null;
    }

    /**
     * The menu as it would look, from the editor's unsaved state, in one language.
     */
    public function preview(?string $id = null): Response
    {
        $this->request->allowMethod(['post']);
        /** @var \App\Model\Entity\CmsMenu $cmsMenu */
        $cmsMenu = $this->CmsMenus->get((int)$id);
        $editor  = new MenuEditor();
        $locales = $this->_locales();
        $lang    = (string)$this->request->getData('lang');
        if (!in_array($lang, $locales, true)) {
            $lang = $locales[0];
        }
        $raw   = json_decode((string)$this->request->getData('state'), true);
        $state = (new VisualBlocks())->normalise($editor->builder(), $raw, $locales);

        $this->viewBuilder()->setLayout('block_preview');
        $this->set('html', $editor->preview($cmsMenu, $state, $lang, $locales));
        $this->set('wrapper', $cmsMenu->handle === MenuTree::MAIN_HANDLE ? 'nav' : 'footer');
        $this->set('lang', $lang);

        return $this->render('/Admin/BlockEditor/preview');
    }

    /**
     * Open one of the menus the site shows, by its handle: `/admin/cms/menus/open/footer`. The
     * footer block's editor links here, and does not know the menu's id.
     */
    public function open(string $handle): Response
    {
        $menu = $this->CmsMenus->find()->where(['handle' => $handle])->first();
        if ($menu !== null) {
            return $this->redirect(['action' => 'view', $menu->id]);
        }
        if (!isset(MenuEditor::KNOWN[$handle])) {
            throw new NotFoundException();
        }
        $this->Flash->info(__('This menu does not exist yet. Create it below.'));

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Create one of the menus the site shows, filled with what it shows today (POST).
     */
    public function create(string $handle): Response
    {
        $this->request->allowMethod(['post']);
        $menu = (new MenuEditor())->create($handle, $this->_locales());
        if ($menu === null) {
            $this->Flash->error(__('Could not create the menu.'));

            return $this->redirect(['action' => 'index']);
        }
        $this->Flash->success(__('Menu created. Its links are below.'));

        return $this->redirect(['action' => 'view', $menu->id]);
    }

    /**
     * Create a menu.
     *
     * There was no way to do this at all: the controller managed a menu's items
     * but never the menu itself, so on a site with none the index rendered an
     * empty grid and offered nothing to click. The public layout looks for the
     * menu whose handle is "main", so that is offered as the default.
     */
    public function add(): ?\Cake\Http\Response
    {
        // Only the "main" menu is rendered anywhere — AppController looks up that
        // one handle and there is no second slot — so once it exists there is
        // nothing a further menu could do but sit in the admin looking real. The
        // button is hidden too; this guards the URL.
        if ($this->CmsMenus->exists(['handle' => self::MAIN_HANDLE])) {
            $this->Flash->error(__('The navigation menu already exists. Edit it instead.'));

            return $this->redirect(['action' => 'index']);
        }

        $cmsMenu = $this->CmsMenus->newEmptyEntity();

        if ($this->request->is('post')) {
            $data = $this->request->getData();
            $cmsMenu = $this->CmsMenus->patchEntity($cmsMenu, $data);
            if ($this->CmsMenus->save($cmsMenu)) {
                $seeded = 0;
                if (!empty($data['seed_defaults'])) {
                    $editor = new MenuEditor();
                    $state  = $editor->defaultMainState($this->_locales());
                    $seeded = $editor->save($cmsMenu, $state, $this->_locales()) ? count($state['items']) : 0;
                }

                $this->Flash->success($seeded
                    ? __('Menu created with the {0} links the site was already showing. Edit them below.', $seeded)
                    : __('Menu created. Add its items below.'));

                // Straight to the new menu: a menu with no items does nothing,
                // so creating one is only ever the first half of the job.
                return $this->redirect(['action' => 'view', $cmsMenu->id]);
            }
            $this->Flash->error(__('Could not save the menu.'));
        }

        $this->set(compact('cmsMenu'));

        return null;
    }

    /**
     * Rename a menu or change its handle.
     */
    public function edit($id = null): ?\Cake\Http\Response
    {
        $cmsMenu = $this->CmsMenus->get((int)$id);

        if ($this->request->is(['patch', 'post', 'put'])) {
            $cmsMenu = $this->CmsMenus->patchEntity($cmsMenu, $this->request->getData());
            if ($this->CmsMenus->save($cmsMenu)) {
                $this->Flash->success(__('Menu updated.'));

                return $this->redirect(['action' => 'view', $cmsMenu->id]);
            }
            $this->Flash->error(__('Could not save the menu.'));
        }

        $this->set(compact('cmsMenu'));

        return $this->render('add');

    }

    /**
     * Delete a menu and everything hanging off it.
     *
     * Superuser-only, like every other admin delete (see config/permissions.php).
     */
    public function delete($id = null): \Cake\Http\Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $cmsMenu = $this->CmsMenus->get((int)$id);

        // The items would otherwise be left pointing at a menu that no longer
        // exists — there is no cascade on this association.
        // Change History says the menu was deleted, not each of its items.
        $this->CmsMenuItems->deleteAll(['cms_menu_id' => $cmsMenu->id]);

        if ($this->CmsMenus->delete($cmsMenu)) {
            $this->Flash->success(__('Menu deleted.'));
        } else {
            $this->Flash->error(__('Could not delete the menu.'));
        }

        return $this->redirect(['action' => 'index']);
    }

    /** @return array<string> */
    private function _locales(): array
    {
        return array_values((array)Configure::read('App.configuredLocales', ['en']));
    }
}
