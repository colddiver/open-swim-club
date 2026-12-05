<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Controller\AppController;
use App\Model\Table\MeetVolunteersTable;

class VolunteersController extends AppController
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
    protected MeetVolunteersTable $MeetVolunteers;

    public function initialize(): void
    {
        parent::initialize();
        $this->MeetVolunteers = $this->fetchTable('MeetVolunteers');
    }

    public function index()
    {
        $meetVolunteers = $this->paginate(
            $this->MeetVolunteers->find()->contain(['Meets'])
        );
        $this->set(compact('meetVolunteers'));
    }

    public function view($id = null)
    {
        $meetVolunteer = $this->MeetVolunteers->get($id, contain: ['Meets', 'MeetVolunteerAssignments' => ['MeetSessions', 'MeetRoles']]);
        $this->set('meetVolunteer', $meetVolunteer);
    }

    public function add()
    {
        $meetVolunteer = $this->MeetVolunteers->newEmptyEntity();
        if ($this->request->is('post')) {
            $meetVolunteer = $this->MeetVolunteers->patchEntity($meetVolunteer, $this->request->getData());
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $meetVolunteer->created_by = $userId;
            $meetVolunteer->modified_by = $userId;
            if ($this->MeetVolunteers->save($meetVolunteer)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meets = $this->MeetVolunteers->Meets->find('list', keyField: 'id', valueField: 'name');
        $this->set(compact('meetVolunteer', 'meets'));
    }

    public function edit($id = null)
    {
        $meetVolunteer = $this->MeetVolunteers->get($id);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $meetVolunteer = $this->MeetVolunteers->patchEntity($meetVolunteer, $this->request->getData());
            $meetVolunteer->modified_by = $this->request->getAttribute('identity')?->id ?? 0;
            if ($this->MeetVolunteers->save($meetVolunteer)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meets = $this->MeetVolunteers->Meets->find('list', keyField: 'id', valueField: 'name');
        $this->set(compact('meetVolunteer', 'meets'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $meetVolunteer = $this->MeetVolunteers->get($id);
        if ($this->MeetVolunteers->delete($meetVolunteer)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
