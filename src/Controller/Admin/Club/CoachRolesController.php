<?php
declare(strict_types=1);
namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubCoachRolesTable;

class CoachRolesController extends AppController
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
    protected ClubCoachRolesTable $ClubCoachRoles;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubCoachRoles = $this->fetchTable('ClubCoachRoles');
    }

    public function index()
    {
        $coachRoles = $this->paginate($this->ClubCoachRoles);
        $this->set(compact('coachRoles'));
    }

    public function view($id = null)
    {
        $coachRole = $this->ClubCoachRoles->find('translations')->where(['ClubCoachRoles.id' => $id])->firstOrFail();
        $this->set('coachRole', $coachRole);
    }

    public function add()
    {
        $coachRole = $this->ClubCoachRoles->newEmptyEntity();
        if ($this->request->is('post')) {
            $coachRole = $this->ClubCoachRoles->patchEntity($coachRole, $this->request->getData());
            if ($this->ClubCoachRoles->save($coachRole)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
            }
            $this->Flash->error(__('The form could not be saved because errors were found.'));
        }
        $this->set(compact('coachRole'));
    }

    public function edit($id = null)
    {
        $coachRole = $this->ClubCoachRoles->find('translations')->where(['ClubCoachRoles.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $coachRole = $this->ClubCoachRoles->patchEntity($coachRole, $this->request->getData());
            if ($this->ClubCoachRoles->save($coachRole)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
            }
            $this->Flash->error(__('The form could not be saved because errors were found.'));
        }
        $this->set(compact('coachRole'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $coachRole = $this->ClubCoachRoles->get($id);
        if ($this->ClubCoachRoles->delete($coachRole)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect($this->_safeRedirect(['action' => 'index']));
    }

    public function quickAdd(): \Cake\Http\Response
    {
        return $this->_quickAdded($this->ClubCoachRoles);
    }
}
