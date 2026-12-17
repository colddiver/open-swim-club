<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubExecutiveRolesTable;

/**
 * ClubRoles Controller
 *
 * @property \App\Model\Table\ClubExecutiveRolesTable $ClubExecutiveRoles
 */
class ExecutiveRolesController extends AppController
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
    protected ClubExecutiveRolesTable $ClubExecutiveRoles;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubExecutiveRoles = $this->fetchTable('ClubExecutiveRoles');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $clubRoles = $this->paginate($this->ClubExecutiveRoles);

        $this->set(compact('clubRoles'));
    }

    /**
     * View method
     *
     * @param string|null $id Club Role id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $clubRole = $this->ClubExecutiveRoles->find('translations')->where(['ClubExecutiveRoles.id' => $id])->contain(['ClubExecutives'])->firstOrFail();

        $this->set('clubRole', $clubRole);
        
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $clubRole = $this->ClubExecutiveRoles->newEmptyEntity();
        if ($this->request->is('post')) {
            $clubRole = $this->ClubExecutiveRoles->patchEntity($clubRole, $this->request->getData());

            if ($this->ClubExecutiveRoles->save($clubRole)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
            }
                $this->Flash->error(__('The form could not be saved because errors were found.'));
        }
        $this->set(compact('clubRole'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Club Role id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $clubRole = $this->ClubExecutiveRoles->find('translations')->where(['ClubExecutiveRoles.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $clubRole = $this->ClubExecutiveRoles->patchEntity($clubRole, $this->request->getData());

            if ($this->ClubExecutiveRoles->save($clubRole)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
            }
            $this->Flash->error(__('The form could not be saved because errors were found.'));
        }
        $this->set(compact('clubRole'));

    }

    /**
     * Quick-add a club role via AJAX (used by the season wizard).
     *
     * @return \Cake\Http\Response
     */
    public function quickAdd(): \Cake\Http\Response
    {
        return $this->_quickAdded($this->ClubExecutiveRoles);
    }

    /**
     * Delete method
     *
     * @param string|null $id Club Role id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $clubRole = $this->ClubExecutiveRoles->get($id);
        if ($this->ClubExecutiveRoles->delete($clubRole)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect($this->_safeRedirect(['action' => 'index']));
    }

}
