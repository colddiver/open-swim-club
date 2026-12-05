<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Controller\AppController;
use App\Model\Table\MeetSessionsTable;

/**
 * MeetSessions Controller
 *
 * @property \App\Model\Table\MeetSessionsTable $MeetSessions
 */
class SessionsController extends AppController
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
    protected MeetSessionsTable $MeetSessions;

    public function initialize(): void
    {
        parent::initialize();
        $this->MeetSessions = $this->fetchTable('MeetSessions');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $meetSessions = $this->paginate($this->MeetSessions->find()->contain(['Meets', 'Places']));

        $this->set(compact('meetSessions'));
    }

    /**
     * View method
     *
     * @param string|null $id Meet Session id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $meetSession = $this->MeetSessions->find('translations')->where(['MeetSessions.id' => $id])->contain([
            'Meets',
            'Places',
            'MeetSessionEvents' => [
                'SwimEvents' => [
                    'SwimEventDefinitions' => ['SwimStrokes'],
                    'SwimGenders',
                ],
            ],
        ])->firstOrFail();

        $this->set(compact('meetSession'));
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $meetSession = $this->MeetSessions->newEmptyEntity();
        if ($this->request->is('post')) {
            $meetSession = $this->MeetSessions->patchEntity($meetSession, $this->request->getData());

            $user_id = 0;
            if ($this->request->getAttribute('identity')?->id ?? 0) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $meetSession->created_by = $user_id;
            $meetSession->modified_by = $user_id;

            if ($this->MeetSessions->save($meetSession)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meets = $this->MeetSessions->Meets->find('list', keyField: 'id', valueField: 'name');
        $places = $this->MeetSessions->Places->find('translations')->find('list', keyField: 'id', valueField: 'name')->toArray();
        $placesWithLanes = $this->MeetSessions->Places->find()->select(['id', 'lanes'])->all();

        $this->set(compact('meetSession', 'meets', 'places', 'placesWithLanes'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Meet Session id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $meetSession = $this->MeetSessions->find('translations')->where(['MeetSessions.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $meetSession = $this->MeetSessions->patchEntity($meetSession, $this->request->getData());

            $user_id = 0;
            if ($this->request->getAttribute('identity')?->id ?? 0) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $meetSession->modified_by = $user_id;

            if ($this->MeetSessions->save($meetSession)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meets = $this->MeetSessions->Meets->find('list', keyField: 'id', valueField: 'name');
        $places = $this->MeetSessions->Places->find('translations')->find('list', keyField: 'id', valueField: 'name')->toArray();
        $placesWithLanes = $this->MeetSessions->Places->find()->select(['id', 'lanes'])->all();

        $this->set(compact('meetSession', 'meets', 'places', 'placesWithLanes'));
    }

    /**
     * Delete method
     *
     * @param string|null $id Meet Session id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $meetSession = $this->MeetSessions->get($id);
        if ($this->MeetSessions->delete($meetSession)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }
}
