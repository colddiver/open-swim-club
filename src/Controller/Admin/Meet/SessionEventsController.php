<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Controller\AppController;
use App\Model\Table\MeetSessionEventsTable;

/**
 * MeetSessionEvents Controller
 *
 * @property \App\Model\Table\MeetSessionEventsTable $MeetSessionEvents
 */
class SessionEventsController extends AppController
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
    protected MeetSessionEventsTable $MeetSessionEvents;

    public function initialize(): void
    {
        parent::initialize();
        $this->MeetSessionEvents = $this->fetchTable('MeetSessionEvents');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $meetSessionEvents = $this->paginate(
            $this->MeetSessionEvents->find()->contain(['MeetSessions', 'SwimEvents' => ['SwimEventDefinitions' => ['SwimStrokes']]])
        );

        $this->set(compact('meetSessionEvents'));
    }

    /**
     * View method
     *
     * @param string|null $id MeetSessionEvent id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $meetSessionEvent = $this->MeetSessionEvents->get($id, contain: [
            'MeetSessions',
            // Stroke lives on the definition; SwimEvents has no SwimCourses assoc.
            'SwimEvents' => ['SwimEventDefinitions' => ['SwimStrokes']],
            'MeetRegistrationEvents',
        ]);

        $this->set(compact('meetSessionEvent'));
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $meetSessionEvent = $this->MeetSessionEvents->newEmptyEntity();
        if ($this->request->is('post')) {
            $meetSessionEvent = $this->MeetSessionEvents->patchEntity($meetSessionEvent, $this->request->getData());

            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $meetSessionEvent->created_by = $userId;
            $meetSessionEvent->modified_by = $userId;

            if ($this->MeetSessionEvents->save($meetSessionEvent)) {
                $this->Flash->success(__('The meet session event has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The meet session event could not be saved because error(s) were found.'));
        }

        $meetSessions = $this->MeetSessionEvents->MeetSessions->find('list', keyField: 'id', valueField: 'name');
        $meetEvents = $this->fetchTable('SwimEvents')->find('list');

        $this->set(compact('meetSessionEvent', 'meetSessions', 'meetEvents'));
    }

    /**
     * Edit method
     *
     * @param string|null $id MeetSessionEvent id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $meetSessionEvent = $this->MeetSessionEvents->get($id);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $meetSessionEvent = $this->MeetSessionEvents->patchEntity($meetSessionEvent, $this->request->getData());

            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $meetSessionEvent->modified_by = $userId;

            if ($this->MeetSessionEvents->save($meetSessionEvent)) {
                $this->Flash->success(__('The meet session event has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The meet session event could not be saved because error(s) were found.'));
        }

        $meetSessions = $this->MeetSessionEvents->MeetSessions->find('list', keyField: 'id', valueField: 'name');
        $meetEvents = $this->fetchTable('SwimEvents')->find('list');

        $this->set(compact('meetSessionEvent', 'meetSessions', 'meetEvents'));
    }

    /**
     * Delete method
     *
     * @param string|null $id MeetSessionEvent id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $meetSessionEvent = $this->MeetSessionEvents->get($id);
        if ($this->MeetSessionEvents->delete($meetSessionEvent)) {
            $this->Flash->success(__('The meet session event has been deleted.'));
        } else {
            $this->Flash->error(__('The meet session event could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }
}
