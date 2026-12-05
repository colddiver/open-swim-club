<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Controller\AppController;
use App\Model\Table\MeetRolesTable;

class RolesController extends AppController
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
    protected MeetRolesTable $MeetRoles;

    public function initialize(): void
    {
        parent::initialize();
        $this->MeetRoles = $this->fetchTable('MeetRoles');
    }

    public function index()
    {
        $meetRoles = $this->paginate($this->MeetRoles);
        $this->set(compact('meetRoles'));
    }

    public function view($id = null)
    {
        $meetRole = $this->MeetRoles->find('translations')->where(['MeetRoles.id' => $id])->contain(['MeetSessionRoleRequirements', 'MeetVolunteerAssignments'])->firstOrFail();
        $this->set('meetRole', $meetRole);
    }

    public function add()
    {
        $meetRole = $this->MeetRoles->newEmptyEntity();
        if ($this->request->is('post')) {
            $meetRole = $this->MeetRoles->patchEntity($meetRole, $this->request->getData());
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $meetRole->created_by = $userId;
            $meetRole->modified_by = $userId;
            if ($this->MeetRoles->save($meetRole)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('meetRole'));
    }

    public function edit($id = null)
    {
        $meetRole = $this->MeetRoles->find('translations')->where(['MeetRoles.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $meetRole = $this->MeetRoles->patchEntity($meetRole, $this->request->getData());
            $meetRole->modified_by = $this->request->getAttribute('identity')?->id ?? 0;
            if ($this->MeetRoles->save($meetRole)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('meetRole'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $meetRole = $this->MeetRoles->get($id);
        if ($this->MeetRoles->delete($meetRole)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
