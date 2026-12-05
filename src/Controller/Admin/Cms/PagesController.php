<?php
declare(strict_types=1);

namespace App\Controller\Admin\Cms;

use App\Controller\AppController;
use App\Model\Table\CmsPagesTable;
use Cake\I18n\DateTime;

class PagesController extends AppController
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
    protected CmsPagesTable $CmsPages;

    public function initialize(): void
    {
        parent::initialize();
        $this->CmsPages = $this->fetchTable('CmsPages');
    }

    public function index(): void
    {
        $cmsPages = $this->paginate(
            $this->CmsPages->find('translations')
                ->orderBy(['CmsPages.status' => 'ASC', 'CmsPages.modified' => 'DESC'])
        );
        $this->set(compact('cmsPages'));
    }

    public function view($id = null): void
    {
        $cmsPage = $this->CmsPages->find('translations')
            ->where(['CmsPages.id' => $id])
            ->firstOrFail();
        $this->set(compact('cmsPage'));
    }

    public function add(): ?\Cake\Http\Response
    {
        $cmsPage = $this->CmsPages->newEmptyEntity();
        if ($this->request->is('post')) {
            $cmsPage = $this->CmsPages->patchEntity($cmsPage, $this->request->getData());
            if ($this->CmsPages->save($cmsPage)) {
                $this->Flash->success(__('Page saved.'));
                return $this->redirect(['action' => 'view', $cmsPage->id]);
            }
            $this->Flash->error(__('Could not save the page. Please check for errors.'));
        }
        $this->set(compact('cmsPage'));
        return null;
    }

    public function edit($id = null): ?\Cake\Http\Response
    {
        $cmsPage = $this->CmsPages->find('translations')
            ->where(['CmsPages.id' => $id])
            ->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $cmsPage = $this->CmsPages->patchEntity($cmsPage, $this->request->getData());
            if ($this->CmsPages->save($cmsPage)) {
                $this->Flash->success(__('Page saved.'));
                return $this->redirect(['action' => 'view', $cmsPage->id]);
            }
            $this->Flash->error(__('Could not save the page. Please check for errors.'));
        }
        $this->set(compact('cmsPage'));
        return null;
    }

    public function toggleStatus($id = null): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $cmsPage = $this->CmsPages->get($id);
        if ($cmsPage->status === 'published') {
            $cmsPage->status = 'draft';
            $msg = __('Page set back to draft.');
        } else {
            $cmsPage->status = 'published';
            if (!$cmsPage->published_at) {
                $cmsPage->published_at = new DateTime();
            }
            $msg = __('Page published.');
        }
        if ($this->CmsPages->save($cmsPage)) {
            $this->Flash->success($msg);
        } else {
            $this->Flash->error(__('Could not update status.'));
        }
        return $this->redirect(['action' => 'index']);
    }

    public function delete($id = null): \Cake\Http\Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $cmsPage = $this->CmsPages->get($id);
        if ($this->CmsPages->delete($cmsPage)) {
            $this->Flash->success(__('Page deleted.'));
        } else {
            $this->Flash->error(__('Could not delete the page.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
