<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubBylawDocsTable;
use Cake\Core\Configure;

class BylawDocsController extends AppController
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
    protected ClubBylawDocsTable $ClubBylawDocs;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubBylawDocs = $this->fetchTable('ClubBylawDocs');
    }

    public function index()
    {
        $bylawDocs = $this->paginate($this->ClubBylawDocs->find('translations'));
        $this->set(compact('bylawDocs'));
    }

    public function view($id = null)
    {
        $bylawDoc = $this->ClubBylawDocs->find('translations')->where(['ClubBylawDocs.id' => $id])->firstOrFail();
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('bylawDoc', 'configuredLocales'));
    }

    public function add()
    {
        $bylawDoc = $this->ClubBylawDocs->newEmptyEntity();
        if ($this->request->is('post')) {
            $bylawDoc = $this->ClubBylawDocs->patchEntity($bylawDoc, $this->request->getData());
            if ($this->ClubBylawDocs->save($bylawDoc)) {
                $this->Flash->success(__('Bylaw document saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('Could not save the bylaw document. Please try again.'));
        }
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('bylawDoc', 'configuredLocales'));
    }

    public function edit($id = null)
    {
        $bylawDoc = $this->ClubBylawDocs->find('translations')->where(['ClubBylawDocs.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $bylawDoc = $this->ClubBylawDocs->patchEntity($bylawDoc, $this->request->getData());
            if ($this->ClubBylawDocs->save($bylawDoc)) {
                $this->Flash->success(__('Bylaw document saved.'));
                return $this->redirect(['action' => 'view', $id]);
            }
            $this->Flash->error(__('Could not save the bylaw document. Please try again.'));
        }
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('bylawDoc', 'configuredLocales'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $bylawDoc = $this->ClubBylawDocs->get($id);
        if ($this->ClubBylawDocs->delete($bylawDoc)) {
            $this->Flash->success(__('Bylaw document deleted.'));
        } else {
            $this->Flash->error(__('Could not delete the bylaw document. Please try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
