<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Controller\AppController;
use App\Model\Table\MeetRegistrationEventCombosTable;

/**
 * MeetSwimmerEventCombos Controller
 *
 * @property \App\Model\Table\MeetRegistrationEventCombosTable $MeetRegistrationEventCombos
 */
class RegistrationEventCombosController extends AppController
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
    protected MeetRegistrationEventCombosTable $MeetRegistrationEventCombos;

    public function initialize(): void
    {
        parent::initialize();
        $this->MeetRegistrationEventCombos = $this->fetchTable('MeetRegistrationEventCombos');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $meetSwimmerEventCombos = $this->paginate($this->MeetRegistrationEventCombos->find()->contain(['MeetSwimmerRegistrations' => ['MeetSwimmers'], 'MeetEventCombos']));

        $this->set(compact('meetSwimmerEventCombos'));
    }

    /**
     * View method
     *
     * @param string|null $id Meet Swimmer Event Combo id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $meetSwimmerEventCombo = $this->MeetRegistrationEventCombos->get(
            $id,
            // The swimmer is reached through the registration, not directly.
            contain: ['MeetSwimmerRegistrations' => ['MeetSwimmers'], 'MeetEventCombos'],
        );

        $this->set('meetSwimmerEventCombo', $meetSwimmerEventCombo);
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $meetSwimmerEventCombo = $this->MeetRegistrationEventCombos->newEmptyEntity();
        if ($this->request->is('post')) {
            $meetSwimmerEventCombo = $this->MeetRegistrationEventCombos->patchEntity($meetSwimmerEventCombo, $this->request->getData());
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $meetSwimmerEventCombo->created_by = $userId;
            $meetSwimmerEventCombo->modified_by = $userId;
            if ($this->MeetRegistrationEventCombos->save($meetSwimmerEventCombo)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meetSwimmers = $this->fetchTable('MeetSwimmers')->find('list', keyField: 'id', valueField: 'last_name');
        $meetEventCombos = $this->MeetRegistrationEventCombos->MeetEventCombos->find('list', keyField: 'id', valueField: 'name');
        $this->set(compact('meetSwimmerEventCombo', 'meetSwimmers', 'meetEventCombos'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Meet Swimmer Event Combo id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $meetSwimmerEventCombo = $this->MeetRegistrationEventCombos->get($id);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $meetSwimmerEventCombo = $this->MeetRegistrationEventCombos->patchEntity($meetSwimmerEventCombo, $this->request->getData());
            $meetSwimmerEventCombo->modified_by = $this->request->getAttribute('identity')?->id ?? 0;
            if ($this->MeetRegistrationEventCombos->save($meetSwimmerEventCombo)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meetSwimmers = $this->fetchTable('MeetSwimmers')->find('list', keyField: 'id', valueField: 'last_name');
        $meetEventCombos = $this->MeetRegistrationEventCombos->MeetEventCombos->find('list', keyField: 'id', valueField: 'name');
        $this->set(compact('meetSwimmerEventCombo', 'meetSwimmers', 'meetEventCombos'));
    }

    /**
     * Delete method
     *
     * @param string|null $id Meet Swimmer Event Combo id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $meetSwimmerEventCombo = $this->MeetRegistrationEventCombos->get($id);
        if ($this->MeetRegistrationEventCombos->delete($meetSwimmerEventCombo)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
