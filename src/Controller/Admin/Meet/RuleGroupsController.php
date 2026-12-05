<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Controller\AppController;
use App\Model\Table\MeetRuleGroupsTable;

/**
 * MeetRuleGroups Controller
 *
 * @property \App\Model\Table\MeetRuleGroupsTable $MeetRuleGroups
 */
class RuleGroupsController extends AppController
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
    protected MeetRuleGroupsTable $MeetRuleGroups;

    public function initialize(): void
    {
        parent::initialize();
        $this->MeetRuleGroups = $this->fetchTable('MeetRuleGroups');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $meetRuleGroups = $this->paginate($this->MeetRuleGroups->find()->contain(['Meets']));

        $this->set(compact('meetRuleGroups'));
    }

    /**
     * View method
     *
     * @param string|null $id Meet Rule Group id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $meetRuleGroup = $this->MeetRuleGroups->get($id, contain: ['Meets', 'MeetRuleItems']);

        $this->set('meetRuleGroup', $meetRuleGroup);
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $meetRuleGroup = $this->MeetRuleGroups->newEmptyEntity();
        if ($this->request->is('post')) {
            $meetRuleGroup = $this->MeetRuleGroups->patchEntity($meetRuleGroup, $this->request->getData());
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $meetRuleGroup->created_by = $userId;
            $meetRuleGroup->modified_by = $userId;
            if ($this->MeetRuleGroups->save($meetRuleGroup)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meets = $this->MeetRuleGroups->Meets->find('list', keyField: 'id', valueField: 'name');
        $this->set(compact('meetRuleGroup', 'meets'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Meet Rule Group id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $meetRuleGroup = $this->MeetRuleGroups->get($id);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $meetRuleGroup = $this->MeetRuleGroups->patchEntity($meetRuleGroup, $this->request->getData());
            $meetRuleGroup->modified_by = $this->request->getAttribute('identity')?->id ?? 0;
            if ($this->MeetRuleGroups->save($meetRuleGroup)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meets = $this->MeetRuleGroups->Meets->find('list', keyField: 'id', valueField: 'name');
        $this->set(compact('meetRuleGroup', 'meets'));
    }

    /**
     * Delete method
     *
     * @param string|null $id Meet Rule Group id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $meetRuleGroup = $this->MeetRuleGroups->get($id);
        if ($this->MeetRuleGroups->delete($meetRuleGroup)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
