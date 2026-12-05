<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Controller\AppController;
use App\Model\Table\MeetRegistrationEventsTable;

/**
 * MeetSwimmerEvents Controller
 *
 * @property \App\Model\Table\MeetRegistrationEventsTable $MeetRegistrationEvents
 */
class RegistrationEventsController extends AppController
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
    protected MeetRegistrationEventsTable $MeetRegistrationEvents;

    public function initialize(): void
    {
        parent::initialize();
        $this->MeetRegistrationEvents = $this->fetchTable('MeetRegistrationEvents');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $meetSwimmerEvents = $this->paginate(
            $this->MeetRegistrationEvents->find()->contain(['MeetSwimmerRegistrations' => ['MeetSwimmers'], 'MeetSessionEvents'])
        );

        $this->set(compact('meetSwimmerEvents'));
    }

    /**
     * View method
     *
     * @param string|null $id MeetSwimmerEvent id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $meetSwimmerEvent = $this->MeetRegistrationEvents->get($id, contain: [
            'MeetSwimmerRegistrations' => ['MeetSwimmers'],
            // Stroke lives on the definition; SwimEvents has no SwimCourses assoc.
            'MeetSessionEvents' => [
                'SwimEvents' => ['SwimEventDefinitions' => ['SwimStrokes']],
                'MeetSessions',
            ],
        ]);

        $this->set(compact('meetSwimmerEvent'));
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $meetSwimmerEvent = $this->MeetRegistrationEvents->newEmptyEntity();
        if ($this->request->is('post')) {
            $meetSwimmerEvent = $this->MeetRegistrationEvents->patchEntity($meetSwimmerEvent, $this->request->getData());

            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $meetSwimmerEvent->created_by = $userId;
            $meetSwimmerEvent->modified_by = $userId;

            if ($this->MeetRegistrationEvents->save($meetSwimmerEvent)) {
                $this->Flash->success(__('The swimmer event entry has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The swimmer event entry could not be saved because error(s) were found.'));
        }

        $meetSwimmers = $this->fetchTable('MeetSwimmers')->find('list', keyField: 'id', valueField: 'last_name');
        $meetSessionEvents = $this->MeetRegistrationEvents->MeetSessionEvents->find('list');

        $this->set(compact('meetSwimmerEvent', 'meetSwimmers', 'meetSessionEvents'));
    }

    /**
     * Edit method
     *
     * @param string|null $id MeetSwimmerEvent id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $meetSwimmerEvent = $this->MeetRegistrationEvents->get($id);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $meetSwimmerEvent = $this->MeetRegistrationEvents->patchEntity($meetSwimmerEvent, $this->request->getData());

            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $meetSwimmerEvent->modified_by = $userId;

            if ($this->MeetRegistrationEvents->save($meetSwimmerEvent)) {
                $this->Flash->success(__('The swimmer event entry has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The swimmer event entry could not be saved because error(s) were found.'));
        }

        $meetSwimmers = $this->fetchTable('MeetSwimmers')->find('list', keyField: 'id', valueField: 'last_name');
        $meetSessionEvents = $this->MeetRegistrationEvents->MeetSessionEvents->find('list');

        $this->set(compact('meetSwimmerEvent', 'meetSwimmers', 'meetSessionEvents'));
    }

    /**
     * Delete method
     *
     * @param string|null $id MeetSwimmerEvent id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $meetSwimmerEvent = $this->MeetRegistrationEvents->get($id);
        if ($this->MeetRegistrationEvents->delete($meetSwimmerEvent)) {
            $this->Flash->success(__('The swimmer event entry has been deleted.'));
        } else {
            $this->Flash->error(__('The swimmer event entry could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }
}
