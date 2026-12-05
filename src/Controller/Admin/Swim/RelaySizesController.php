<?php
declare(strict_types=1);

namespace App\Controller\Admin\Swim;

use App\Controller\AppController;
use App\Model\Table\SwimRelaySizesTable;

class RelaySizesController extends AppController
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
    protected SwimRelaySizesTable $SwimRelaySizes;

    public function initialize(): void
    {
        parent::initialize();
        $this->SwimRelaySizes = $this->fetchTable('SwimRelaySizes');
    }

    public function index()
    {
        $swimRelaySizes = $this->paginate($this->SwimRelaySizes);
        $this->set(compact('swimRelaySizes'));
    }

    public function view($id = null)
    {
        $swimRelaySize = $this->SwimRelaySizes->get($id);
        $this->set(compact('swimRelaySize'));
    }

    public function add()
    {
        $swimRelaySize = $this->SwimRelaySizes->newEmptyEntity();
        if ($this->request->is('post')) {
            $swimRelaySize = $this->SwimRelaySizes->patchEntity($swimRelaySize, $this->request->getData());
            if ($this->SwimRelaySizes->save($swimRelaySize)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('swimRelaySize'));
    }

    public function edit($id = null)
    {
        $swimRelaySize = $this->SwimRelaySizes->get($id);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $swimRelaySize = $this->SwimRelaySizes->patchEntity($swimRelaySize, $this->request->getData());
            if ($this->SwimRelaySizes->save($swimRelaySize)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('swimRelaySize'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $swimRelaySize = $this->SwimRelaySizes->get($id);
        if ($this->SwimRelaySizes->delete($swimRelaySize)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
