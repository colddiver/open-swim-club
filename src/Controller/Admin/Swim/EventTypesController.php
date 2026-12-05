<?php
declare(strict_types=1);

namespace App\Controller\Admin\Swim;

use App\Controller\AppController;
use App\Model\Table\SwimEventTypesTable;
use Cake\Core\Configure;

class EventTypesController extends AppController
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
    protected SwimEventTypesTable $SwimEventTypes;

    public function initialize(): void
    {
        parent::initialize();
        $this->SwimEventTypes = $this->fetchTable('SwimEventTypes');
    }

    public function index()
    {
        $swimEventTypes = $this->paginate($this->SwimEventTypes->find('translations'));
        $this->set(compact('swimEventTypes'));
    }

    public function view($id = null)
    {
        $swimEventType = $this->SwimEventTypes->find('translations')->where(['SwimEventTypes.id' => $id])->firstOrFail();
        $this->set(compact('swimEventType'));
    }

    public function add()
    {
        $swimEventType = $this->SwimEventTypes->newEmptyEntity();
        if ($this->request->is('post')) {
            $swimEventType = $this->SwimEventTypes->patchEntity($swimEventType, $this->request->getData());
            if ($this->SwimEventTypes->save($swimEventType)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('swimEventType', 'configuredLocales'));
    }

    public function edit($id = null)
    {
        $swimEventType = $this->SwimEventTypes->find('translations')->where(['SwimEventTypes.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $swimEventType = $this->SwimEventTypes->patchEntity($swimEventType, $this->request->getData());
            if ($this->SwimEventTypes->save($swimEventType)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('swimEventType', 'configuredLocales'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $swimEventType = $this->SwimEventTypes->get($id);
        if ($this->SwimEventTypes->delete($swimEventType)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
