<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubEventTypesTable;

/**
 * EventTypes Controller
 *
 * @property \App\Model\Table\ClubEventTypesTable $ClubEventTypes
 */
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
    protected ClubEventTypesTable $ClubEventTypes;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubEventTypes = $this->fetchTable('ClubEventTypes');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $eventTypes = $this->paginate($this->ClubEventTypes->find('translations'));

        $this->set(compact('eventTypes'));
    }

    /**
     * View method
     *
     * @param string|null $id Event Type id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $eventType = $this->ClubEventTypes->find('translations')->where(['ClubEventTypes.id' => $id])->contain(['ClubEvents'])->firstOrFail();

        $this->set('eventType', $eventType);
        
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $eventType = $this->ClubEventTypes->newEmptyEntity();
        if ($this->request->is('post')) {
            $eventType = $this->ClubEventTypes->patchEntity($eventType, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $eventType->created_by = $user_id;
            $eventType->modified_by = $user_id;
            
            if ($this->ClubEventTypes->save($eventType)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
                $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('eventType'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Event Type id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $eventType = $this->ClubEventTypes->find('translations')->where(['ClubEventTypes.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $eventType = $this->ClubEventTypes->patchEntity($eventType, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $eventType->modified_by = $user_id;
            
            if ($this->ClubEventTypes->save($eventType)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('eventType'));
        
        
    }

    /**
     * Delete method
     *
     * @param string|null $id Event Type id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $eventType = $this->ClubEventTypes->get($id);
        if ($this->ClubEventTypes->delete($eventType)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }

}
