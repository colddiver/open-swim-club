<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Controller\AppController;
use App\Model\Table\MeetEventCombosTable;

/**
 * MeetEventCombos Controller
 *
 * @property \App\Model\Table\MeetEventCombosTable $MeetEventCombos
 */
class EventCombosController extends AppController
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
    protected MeetEventCombosTable $MeetEventCombos;

    public function initialize(): void
    {
        parent::initialize();
        $this->MeetEventCombos = $this->fetchTable('MeetEventCombos');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $meetEventCombos = $this->paginate($this->MeetEventCombos->find()->contain(['MeetSessions' => ['Meets']]));

        $this->set(compact('meetEventCombos'));
    }

    /**
     * View method
     *
     * @param string|null $id Meet Event Combo id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $meetEventCombo = $this->MeetEventCombos->get(
            $id,
            // A combo belongs to a session; the meet hangs off that, and there is no
            // meet_id column on meet_event_combos.
            contain: ['MeetSessions' => ['Meets'], 'MeetEventComboItems' => ['MeetSessionEvents']],
        );

        $this->set('meetEventCombo', $meetEventCombo);
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $meetEventCombo = $this->MeetEventCombos->newEmptyEntity();
        if ($this->request->is('post')) {
            $meetEventCombo = $this->MeetEventCombos->patchEntity($meetEventCombo, $this->request->getData());
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $meetEventCombo->created_by = $userId;
            $meetEventCombo->modified_by = $userId;
            if ($this->MeetEventCombos->save($meetEventCombo)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meets = $this->fetchTable('Meets')->find('list', keyField: 'id', valueField: 'name');
        $this->set(compact('meetEventCombo', 'meets'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Meet Event Combo id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $meetEventCombo = $this->MeetEventCombos->get($id);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $meetEventCombo = $this->MeetEventCombos->patchEntity($meetEventCombo, $this->request->getData());
            $meetEventCombo->modified_by = $this->request->getAttribute('identity')?->id ?? 0;
            if ($this->MeetEventCombos->save($meetEventCombo)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meets = $this->fetchTable('Meets')->find('list', keyField: 'id', valueField: 'name');
        $this->set(compact('meetEventCombo', 'meets'));
    }

    /**
     * Delete method
     *
     * @param string|null $id Meet Event Combo id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $meetEventCombo = $this->MeetEventCombos->get($id);
        if ($this->MeetEventCombos->delete($meetEventCombo)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
