<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Controller\AppController;
use App\Model\Table\MeetVolunteerAssignmentsTable;

class VolunteerAssignmentsController extends AppController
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
    protected MeetVolunteerAssignmentsTable $MeetVolunteerAssignments;

    public function initialize(): void
    {
        parent::initialize();
        $this->MeetVolunteerAssignments = $this->fetchTable('MeetVolunteerAssignments');
    }

    public function index()
    {
        $meetVolunteerAssignments = $this->paginate(
            $this->MeetVolunteerAssignments->find()->contain(['MeetVolunteers', 'MeetSessions', 'MeetRoles'])
        );
        $this->set(compact('meetVolunteerAssignments'));
    }

    public function view($id = null)
    {
        $meetVolunteerAssignment = $this->MeetVolunteerAssignments->get($id, contain: ['MeetVolunteers', 'MeetSessions', 'MeetRoles']);
        $this->set('meetVolunteerAssignment', $meetVolunteerAssignment);
    }

    public function add()
    {
        $meetVolunteerAssignment = $this->MeetVolunteerAssignments->newEmptyEntity();
        if ($this->request->is('post')) {
            $meetVolunteerAssignment = $this->MeetVolunteerAssignments->patchEntity(
                $meetVolunteerAssignment,
                $this->request->getData()
            );
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $meetVolunteerAssignment->created_by = $userId;
            $meetVolunteerAssignment->modified_by = $userId;
            if ($this->MeetVolunteerAssignments->save($meetVolunteerAssignment)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meetVolunteers = $this->MeetVolunteerAssignments->MeetVolunteers->find('list', keyField: 'id', valueField: 'last_name');
        $meetSessions = $this->MeetVolunteerAssignments->MeetSessions->find('list', keyField: 'id', valueField: 'name');
        $meetRoles = $this->MeetVolunteerAssignments->MeetRoles->find('list', keyField: 'id', valueField: 'name');
        $this->set(compact('meetVolunteerAssignment', 'meetVolunteers', 'meetSessions', 'meetRoles'));
    }

    public function edit($id = null)
    {
        $meetVolunteerAssignment = $this->MeetVolunteerAssignments->get($id);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $meetVolunteerAssignment = $this->MeetVolunteerAssignments->patchEntity(
                $meetVolunteerAssignment,
                $this->request->getData()
            );
            $meetVolunteerAssignment->modified_by = $this->request->getAttribute('identity')?->id ?? 0;
            if ($this->MeetVolunteerAssignments->save($meetVolunteerAssignment)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meetVolunteers = $this->MeetVolunteerAssignments->MeetVolunteers->find('list', keyField: 'id', valueField: 'last_name');
        $meetSessions = $this->MeetVolunteerAssignments->MeetSessions->find('list', keyField: 'id', valueField: 'name');
        $meetRoles = $this->MeetVolunteerAssignments->MeetRoles->find('list', keyField: 'id', valueField: 'name');
        $this->set(compact('meetVolunteerAssignment', 'meetVolunteers', 'meetSessions', 'meetRoles'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $meetVolunteerAssignment = $this->MeetVolunteerAssignments->get($id);
        if ($this->MeetVolunteerAssignments->delete($meetVolunteerAssignment)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
