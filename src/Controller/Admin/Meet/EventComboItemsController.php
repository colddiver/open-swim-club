<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Controller\AppController;
use App\Model\Table\MeetEventComboItemsTable;

/**
 * MeetEventComboItems Controller
 *
 * @property \App\Model\Table\MeetEventComboItemsTable $MeetEventComboItems
 */
class EventComboItemsController extends AppController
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
    protected MeetEventComboItemsTable $MeetEventComboItems;

    public function initialize(): void
    {
        parent::initialize();
        $this->MeetEventComboItems = $this->fetchTable('MeetEventComboItems');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $meetEventComboItems = $this->paginate($this->MeetEventComboItems->find()->contain(['MeetEventCombos', 'MeetSessionEvents']));

        $this->set(compact('meetEventComboItems'));
    }

    /**
     * View method
     *
     * @param string|null $id Meet Event Combo Item id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $meetEventComboItem = $this->MeetEventComboItems->get($id, contain: ['MeetEventCombos', 'MeetSessionEvents']);

        $this->set('meetEventComboItem', $meetEventComboItem);
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $meetEventComboItem = $this->MeetEventComboItems->newEmptyEntity();
        if ($this->request->is('post')) {
            $meetEventComboItem = $this->MeetEventComboItems->patchEntity($meetEventComboItem, $this->request->getData());
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $meetEventComboItem->created_by = $userId;
            $meetEventComboItem->modified_by = $userId;
            if ($this->MeetEventComboItems->save($meetEventComboItem)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meetEventCombos = $this->MeetEventComboItems->MeetEventCombos->find('list', keyField: 'id', valueField: 'name');
        $meetSessionEvents = $this->MeetEventComboItems->MeetSessionEvents->find('list');
        $this->set(compact('meetEventComboItem', 'meetEventCombos', 'meetSessionEvents'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Meet Event Combo Item id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $meetEventComboItem = $this->MeetEventComboItems->get($id);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $meetEventComboItem = $this->MeetEventComboItems->patchEntity($meetEventComboItem, $this->request->getData());
            $meetEventComboItem->modified_by = $this->request->getAttribute('identity')?->id ?? 0;
            if ($this->MeetEventComboItems->save($meetEventComboItem)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meetEventCombos = $this->MeetEventComboItems->MeetEventCombos->find('list', keyField: 'id', valueField: 'name');
        $meetSessionEvents = $this->MeetEventComboItems->MeetSessionEvents->find('list');
        $this->set(compact('meetEventComboItem', 'meetEventCombos', 'meetSessionEvents'));
    }

    /**
     * Delete method
     *
     * @param string|null $id Meet Event Combo Item id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $meetEventComboItem = $this->MeetEventComboItems->get($id);
        if ($this->MeetEventComboItems->delete($meetEventComboItem)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
