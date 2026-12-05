<?php
declare(strict_types=1);

namespace App\Controller\Admin\Swim;

use App\Controller\AppController;
use App\Model\Table\SwimEventDefinitionsTable;

class EventDefinitionsController extends AppController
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
    protected SwimEventDefinitionsTable $SwimEventDefinitions;

    public function initialize(): void
    {
        parent::initialize();
        $this->SwimEventDefinitions = $this->fetchTable('SwimEventDefinitions');
    }

    public function index()
    {
        $query = $this->SwimEventDefinitions->find()
            ->contain([
                'SwimStrokes'    => fn($q) => $q->find('translations'),
                'SwimEventTypes' => fn($q) => $q->find('translations'),
            ]);
        $swimEventDefinitions = $this->paginate($query);
        $this->set(compact('swimEventDefinitions'));
    }

    public function view($id = null)
    {
        $swimEventDefinition = $this->SwimEventDefinitions->get($id);
        $this->set(compact('swimEventDefinition'));
    }

    public function add()
    {
        $swimEventDefinition = $this->SwimEventDefinitions->newEmptyEntity();
        if ($this->request->is('post')) {
            $swimEventDefinition = $this->SwimEventDefinitions->patchEntity($swimEventDefinition, $this->request->getData());
            if ($this->SwimEventDefinitions->save($swimEventDefinition)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $swimEventTypes = $this->SwimEventDefinitions->SwimEventTypes->find('list', limit: 200);
        $swimStrokes = $this->SwimEventDefinitions->SwimStrokes->find('list', limit: 200);
        $swimRelaySizes = $this->SwimEventDefinitions->SwimRelaySizes->find('list', limit: 200);
        $this->set(compact('swimEventDefinition', 'swimEventTypes', 'swimStrokes', 'swimRelaySizes'));
    }

    public function edit($id = null)
    {
        $swimEventDefinition = $this->SwimEventDefinitions->get($id);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $swimEventDefinition = $this->SwimEventDefinitions->patchEntity($swimEventDefinition, $this->request->getData());
            if ($this->SwimEventDefinitions->save($swimEventDefinition)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $swimEventTypes = $this->SwimEventDefinitions->SwimEventTypes->find('list', limit: 200);
        $swimStrokes = $this->SwimEventDefinitions->SwimStrokes->find('list', limit: 200);
        $swimRelaySizes = $this->SwimEventDefinitions->SwimRelaySizes->find('list', limit: 200);
        $this->set(compact('swimEventDefinition', 'swimEventTypes', 'swimStrokes', 'swimRelaySizes'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $swimEventDefinition = $this->SwimEventDefinitions->get($id);
        if ($this->SwimEventDefinitions->delete($swimEventDefinition)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
