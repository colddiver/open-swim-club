<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Controller\AppController;
use App\Model\Table\MeetRuleItemsTable;

/**
 * MeetRuleItems Controller
 *
 * @property \App\Model\Table\MeetRuleItemsTable $MeetRuleItems
 */
class RuleItemsController extends AppController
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
    protected MeetRuleItemsTable $MeetRuleItems;

    public function initialize(): void
    {
        parent::initialize();
        $this->MeetRuleItems = $this->fetchTable('MeetRuleItems');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $meetRuleItems = $this->paginate($this->MeetRuleItems->find()->contain(['MeetRuleGroups']));

        $this->set(compact('meetRuleItems'));
    }

    /**
     * View method
     *
     * @param string|null $id Meet Rule Item id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $meetRuleItem = $this->MeetRuleItems->get($id, contain: ['MeetRuleGroups']);

        $this->set('meetRuleItem', $meetRuleItem);
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $meetRuleItem = $this->MeetRuleItems->newEmptyEntity();
        if ($this->request->is('post')) {
            $meetRuleItem = $this->MeetRuleItems->patchEntity($meetRuleItem, $this->request->getData());
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $meetRuleItem->created_by = $userId;
            $meetRuleItem->modified_by = $userId;
            if ($this->MeetRuleItems->save($meetRuleItem)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meetRuleGroups = $this->MeetRuleItems->MeetRuleGroups->find('list', keyField: 'id', valueField: 'description');
        $this->set(compact('meetRuleItem', 'meetRuleGroups'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Meet Rule Item id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $meetRuleItem = $this->MeetRuleItems->get($id);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $meetRuleItem = $this->MeetRuleItems->patchEntity($meetRuleItem, $this->request->getData());
            $meetRuleItem->modified_by = $this->request->getAttribute('identity')?->id ?? 0;
            if ($this->MeetRuleItems->save($meetRuleItem)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meetRuleGroups = $this->MeetRuleItems->MeetRuleGroups->find('list', keyField: 'id', valueField: 'description');
        $this->set(compact('meetRuleItem', 'meetRuleGroups'));
    }

    /**
     * Delete method
     *
     * @param string|null $id Meet Rule Item id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $meetRuleItem = $this->MeetRuleItems->get($id);
        if ($this->MeetRuleItems->delete($meetRuleItem)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
