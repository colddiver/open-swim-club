<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Model\Table\GroupsTable;

/**
 * Groups Controller
 *
 * @property \App\Model\Table\GroupsTable $Groups
 */
class GroupsController extends AppController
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
    protected GroupsTable $Groups;

    public function initialize(): void
    {
        parent::initialize();
        $this->Groups = $this->fetchTable('Groups');
    }

    public function index()
    {
        $groups = $this->paginate($this->Groups->find('translations'));

        $this->set(compact('groups'));
    }

    public function view($id = null)
    {
        $group = $this->Groups->find('translations')->where(['Groups.id' => $id])->contain(['Users'])->firstOrFail();

        $this->set('group', $group);
    }

    public function add()
    {
        $group = $this->Groups->newEmptyEntity();
        if ($this->request->is('post')) {
            $group = $this->Groups->patchEntity($group, $this->request->getData());

            $user_id = 0;
            if ($this->request->getAttribute('identity')?->id ?? 0) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $group->created_by = $user_id;
            $group->modified_by = $user_id;

            if ($this->Groups->save($group)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('group'));
    }

    public function edit($id = null)
    {
        $group = $this->Groups->find('translations')->where(['Groups.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $group = $this->Groups->patchEntity($group, $this->request->getData());

            $user_id = 0;
            if ($this->request->getAttribute('identity')?->id ?? 0) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $group->modified_by = $user_id;

            if ($this->Groups->save($group)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('group'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $group = $this->Groups->get($id);
        if ($this->Groups->delete($group)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }
}
