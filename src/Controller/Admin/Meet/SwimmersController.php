<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Controller\AppController;
use App\Model\Table\MeetSwimmersTable;

/**
 * MeetSwimmers Controller
 *
 * @property \App\Model\Table\MeetSwimmersTable $MeetSwimmers
 */
class SwimmersController extends AppController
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
    protected MeetSwimmersTable $MeetSwimmers;

    public function initialize(): void
    {
        parent::initialize();
        $this->MeetSwimmers = $this->fetchTable('MeetSwimmers');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $meetSwimmers = $this->paginate(
            $this->MeetSwimmers->find()->contain(['Meets'])
        );

        $this->set(compact('meetSwimmers'));
    }

    /**
     * View method
     *
     * @param string|null $id MeetSwimmer id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        // Event entries hang off the swimmer's registrations, not off the swimmer
        // directly — containing them directly threw "association is not defined".
        // SwimGenders is contained because the view renders the gender name.
        $meetSwimmer = $this->MeetSwimmers->get($id, contain: [
            'Meets',
            'SwimGenders',
            'MeetSwimmerRegistrations' => [
                'MeetRegistrationEvents',
                'MeetRegistrationEventCombos',
            ],
        ]);

        // Flatten across registrations so the view can list entries in one table.
        $eventEntries = [];
        foreach ($meetSwimmer->meet_swimmer_registrations ?? [] as $registration) {
            foreach ($registration->meet_registration_events ?? [] as $entry) {
                $eventEntries[] = $entry;
            }
        }

        $this->set(compact('meetSwimmer', 'eventEntries'));
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $meetSwimmer = $this->MeetSwimmers->newEmptyEntity();
        if ($this->request->is('post')) {
            $meetSwimmer = $this->MeetSwimmers->patchEntity($meetSwimmer, $this->request->getData());

            // Auto-generate registration token
            $meetSwimmer->token = bin2hex(random_bytes(24));

            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $meetSwimmer->created_by = $userId;
            $meetSwimmer->modified_by = $userId;

            if ($this->MeetSwimmers->save($meetSwimmer)) {
                $this->Flash->success(__('The swimmer registration has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The swimmer registration could not be saved because error(s) were found.'));
        }

        $meets = $this->MeetSwimmers->Meets->find('list', keyField: 'id', valueField: 'name');
        $genders = $this->MeetSwimmers->SwimGenders->listForIndividuals();

        $this->set(compact('meetSwimmer', 'meets', 'genders'));
    }

    /**
     * Edit method
     *
     * @param string|null $id MeetSwimmer id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $meetSwimmer = $this->MeetSwimmers->get($id);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $meetSwimmer = $this->MeetSwimmers->patchEntity($meetSwimmer, $this->request->getData());

            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $meetSwimmer->modified_by = $userId;

            if ($this->MeetSwimmers->save($meetSwimmer)) {
                $this->Flash->success(__('The swimmer registration has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The swimmer registration could not be saved because error(s) were found.'));
        }

        $meets = $this->MeetSwimmers->Meets->find('list', keyField: 'id', valueField: 'name');
        $genders = $this->MeetSwimmers->SwimGenders->listForIndividuals();

        $this->set(compact('meetSwimmer', 'meets', 'genders'));
    }

    /**
     * Delete method
     *
     * @param string|null $id MeetSwimmer id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $meetSwimmer = $this->MeetSwimmers->get($id);
        if ($this->MeetSwimmers->delete($meetSwimmer)) {
            $this->Flash->success(__('The swimmer registration has been deleted.'));
        } else {
            $this->Flash->error(__('The swimmer registration could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }
}
