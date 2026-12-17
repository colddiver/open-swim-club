<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubEventParticipantsTable;
use IntlDateFormatter;

/**
 * EventParticipants Controller
 *
 * @property \App\Model\Table\ClubEventParticipantsTable $ClubEventParticipants
 */
class EventParticipantsController extends AppController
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
    protected ClubEventParticipantsTable $ClubEventParticipants;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubEventParticipants = $this->fetchTable('ClubEventParticipants');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $eventParticipants = $this->paginate($this->ClubEventParticipants->find()->contain(['CreatedBy', 'ModifiedBy', 'Users', 'ClubEvents']));

        $this->set(compact('eventParticipants'));
    }

    /**
     * View method
     *
     * @param string|null $id Event Participant id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $eventParticipant = $this->ClubEventParticipants->get($id, contain: ['CreatedBy', 'ModifiedBy', 'Users', 'ClubEvents']);

        $this->set('eventParticipant', $eventParticipant);
        
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $eventParticipant = $this->ClubEventParticipants->newEmptyEntity();
        if ($this->request->is('post')) {
            $eventParticipant = $this->ClubEventParticipants->patchEntity($eventParticipant, $this->request->getData());

            if ($this->ClubEventParticipants->save($eventParticipant)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
                $this->Flash->error(__('The form could not be saved because errors were found.'));
        }
        $users = $this->ClubEventParticipants->Users->find('list', keyField: 'id', valueField: 'full_name')
            ->orderBy(['Users.last_name' => 'ASC'])
            ->toArray();
        
        $events = $this->_eventsByDate();

        $this->set(compact('eventParticipant', 'users', 'events'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Event Participant id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $eventParticipant = $this->ClubEventParticipants->get($id, contain: []);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $eventParticipant = $this->ClubEventParticipants->patchEntity($eventParticipant, $this->request->getData());

            if ($this->ClubEventParticipants->save($eventParticipant)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because errors were found.'));
        }
        $users = $this->ClubEventParticipants->Users->find('list', keyField: 'id', valueField: 'full_name')
            ->orderBy(['Users.last_name' => 'ASC'])
            ->toArray();
        
        $events = $this->_eventsByDate();

        $this->set(compact('eventParticipant', 'users', 'events'));
    }

    /**
     * Every event, the newest first, each with its day: a club has the same ones every year.
     *
     * @return array<int, string>
     */
    private function _eventsByDate(): array
    {
        return $this->ClubEventParticipants->ClubEvents->find()
            ->orderBy(['ClubEvents.date' => 'DESC', 'ClubEvents.id' => 'DESC'])
            ->all()
            ->combine('id', fn($event) => implode(' — ', array_filter([
                (string)$event->get('name'),
                $event->get('date')?->i18nFormat(IntlDateFormatter::MEDIUM),
            ])))
            ->toArray();
    }

    /**
     * Delete method
     *
     * @param string|null $id Event Participant id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $eventParticipant = $this->ClubEventParticipants->get($id);
        if ($this->ClubEventParticipants->delete($eventParticipant)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }

}
