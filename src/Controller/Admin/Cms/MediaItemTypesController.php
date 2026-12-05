<?php
declare(strict_types=1);

namespace App\Controller\Admin\Cms;

use App\Controller\AppController;
use App\Model\Table\CmsMediaItemTypesTable;
use Cake\Core\Configure;

class MediaItemTypesController extends AppController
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
    protected CmsMediaItemTypesTable $CmsMediaItemTypes;

    public function initialize(): void
    {
        parent::initialize();
        $this->CmsMediaItemTypes = $this->fetchTable('CmsMediaItemTypes');
    }

    public function index()
    {
        $cmsMediaItemTypes = $this->paginate($this->CmsMediaItemTypes->find('translations'));
        $this->set(compact('cmsMediaItemTypes'));
    }

    public function view($id = null)
    {
        $cmsMediaItemType = $this->CmsMediaItemTypes->find('translations')->where(['CmsMediaItemTypes.id' => $id])->firstOrFail();
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('cmsMediaItemType', 'configuredLocales'));
    }

    public function add()
    {
        $cmsMediaItemType = $this->CmsMediaItemTypes->newEmptyEntity();
        if ($this->request->is('post')) {
            $cmsMediaItemType = $this->CmsMediaItemTypes->patchEntity($cmsMediaItemType, $this->request->getData());
            if ($this->CmsMediaItemTypes->save($cmsMediaItemType)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('cmsMediaItemType', 'configuredLocales'));
    }

    public function edit($id = null)
    {
        $cmsMediaItemType = $this->CmsMediaItemTypes->find('translations')->where(['CmsMediaItemTypes.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $cmsMediaItemType = $this->CmsMediaItemTypes->patchEntity($cmsMediaItemType, $this->request->getData());
            if ($this->CmsMediaItemTypes->save($cmsMediaItemType)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('cmsMediaItemType', 'configuredLocales'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $cmsMediaItemType = $this->CmsMediaItemTypes->find('translations')->where(['CmsMediaItemTypes.id' => $id])->firstOrFail();
        if ($this->CmsMediaItemTypes->delete($cmsMediaItemType)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
