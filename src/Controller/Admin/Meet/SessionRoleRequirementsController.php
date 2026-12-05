<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Controller\AppController;
use App\Model\Table\MeetSessionRoleRequirementsTable;

class SessionRoleRequirementsController extends AppController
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
    protected MeetSessionRoleRequirementsTable $MeetSessionRoleRequirements;

    public function initialize(): void
    {
        parent::initialize();
        $this->MeetSessionRoleRequirements = $this->fetchTable('MeetSessionRoleRequirements');
    }

    public function index()
    {
        $meetSessionRoleRequirements = $this->paginate(
            $this->MeetSessionRoleRequirements->find()->contain(['MeetSessions', 'MeetRoles'])
        );
        $this->set(compact('meetSessionRoleRequirements'));
    }

    public function view($id = null)
    {
        $meetSessionRoleRequirement = $this->MeetSessionRoleRequirements->get($id, contain: ['MeetSessions', 'MeetRoles']);
        $this->set('meetSessionRoleRequirement', $meetSessionRoleRequirement);
    }

    public function add()
    {
        $meetSessionRoleRequirement = $this->MeetSessionRoleRequirements->newEmptyEntity();
        if ($this->request->is('post')) {
            $meetSessionRoleRequirement = $this->MeetSessionRoleRequirements->patchEntity(
                $meetSessionRoleRequirement,
                $this->request->getData()
            );
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $meetSessionRoleRequirement->created_by = $userId;
            $meetSessionRoleRequirement->modified_by = $userId;
            if ($this->MeetSessionRoleRequirements->save($meetSessionRoleRequirement)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meetSessions = $this->MeetSessionRoleRequirements->MeetSessions->find('list', keyField: 'id', valueField: 'name');
        $meetRoles = $this->MeetSessionRoleRequirements->MeetRoles->find('list', keyField: 'id', valueField: 'name');
        $this->set(compact('meetSessionRoleRequirement', 'meetSessions', 'meetRoles'));
    }

    public function edit($id = null)
    {
        $meetSessionRoleRequirement = $this->MeetSessionRoleRequirements->get($id);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $meetSessionRoleRequirement = $this->MeetSessionRoleRequirements->patchEntity(
                $meetSessionRoleRequirement,
                $this->request->getData()
            );
            $meetSessionRoleRequirement->modified_by = $this->request->getAttribute('identity')?->id ?? 0;
            if ($this->MeetSessionRoleRequirements->save($meetSessionRoleRequirement)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meetSessions = $this->MeetSessionRoleRequirements->MeetSessions->find('list', keyField: 'id', valueField: 'name');
        $meetRoles = $this->MeetSessionRoleRequirements->MeetRoles->find('list', keyField: 'id', valueField: 'name');
        $this->set(compact('meetSessionRoleRequirement', 'meetSessions', 'meetRoles'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $meetSessionRoleRequirement = $this->MeetSessionRoleRequirements->get($id);
        if ($this->MeetSessionRoleRequirements->delete($meetSessionRoleRequirement)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
