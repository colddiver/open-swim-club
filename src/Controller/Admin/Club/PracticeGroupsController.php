<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubPracticeGroupsTable;

/**
 * PracticeGroups Controller
 *
 * @property \App\Model\Table\ClubPracticeGroupsTable $ClubPracticeGroups
 */
class PracticeGroupsController extends AppController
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
    protected ClubPracticeGroupsTable $ClubPracticeGroups;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubPracticeGroups = $this->fetchTable('ClubPracticeGroups');
    }

    public function index()
    {
        $practiceGroups = $this->paginate($this->ClubPracticeGroups->find('translations'));
        $this->set(compact('practiceGroups'));
    }

    public function view($id = null)
    {
        $practiceGroup = $this->ClubPracticeGroups->find('translations')->where(['ClubPracticeGroups.id' => $id])->firstOrFail();
        $this->set('practiceGroup', $practiceGroup);
    }

    public function add()
    {
        $practiceGroup = $this->ClubPracticeGroups->newEmptyEntity();
        if ($this->request->is('post')) {
            $practiceGroup = $this->ClubPracticeGroups->patchEntity($practiceGroup, $this->request->getData());
            $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            $practiceGroup->created_by = $user_id;
            $practiceGroup->modified_by = $user_id;
            if ($this->ClubPracticeGroups->save($practiceGroup)) {
                $this->Flash->success(__('Practice group added.'));
                $redirectTo = $this->request->getData('redirect_to');
                return $this->redirect($redirectTo ?: ['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('practiceGroup'));
    }

    public function edit($id = null)
    {
        $practiceGroup = $this->ClubPracticeGroups->find('translations')->where(['ClubPracticeGroups.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $practiceGroup = $this->ClubPracticeGroups->patchEntity($practiceGroup, $this->request->getData());
            $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            $practiceGroup->modified_by = $user_id;
            if ($this->ClubPracticeGroups->save($practiceGroup)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('practiceGroup'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $practiceGroup = $this->ClubPracticeGroups->get($id);
        if ($this->ClubPracticeGroups->delete($practiceGroup)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
