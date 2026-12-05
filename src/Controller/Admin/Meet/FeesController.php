<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Controller\AppController;
use App\Model\Table\MeetFeesTable;

/**
 * MeetFees Controller
 *
 * @property \App\Model\Table\MeetFeesTable $MeetFees
 */
class FeesController extends AppController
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
    protected MeetFeesTable $MeetFees;

    public function initialize(): void
    {
        parent::initialize();
        $this->MeetFees = $this->fetchTable('MeetFees');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $meetFees = $this->paginate($this->MeetFees->find()->contain(['Meets']));

        $this->set(compact('meetFees'));
    }

    /**
     * View method
     *
     * @param string|null $id Meet Fee id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $meetFee = $this->MeetFees->get($id, contain: ['Meets']);

        $this->set('meetFee', $meetFee);
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $meetFee = $this->MeetFees->newEmptyEntity();
        if ($this->request->is('post')) {
            $meetFee = $this->MeetFees->patchEntity($meetFee, $this->request->getData());
            $userId = $this->request->getAttribute('identity')?->id ?? 0;
            $meetFee->created_by = $userId;
            $meetFee->modified_by = $userId;
            if ($this->MeetFees->save($meetFee)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meets = $this->MeetFees->Meets->find('list', keyField: 'id', valueField: 'name');
        $this->set(compact('meetFee', 'meets'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Meet Fee id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $meetFee = $this->MeetFees->get($id);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $meetFee = $this->MeetFees->patchEntity($meetFee, $this->request->getData());
            $meetFee->modified_by = $this->request->getAttribute('identity')?->id ?? 0;
            if ($this->MeetFees->save($meetFee)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $meets = $this->MeetFees->Meets->find('list', keyField: 'id', valueField: 'name');
        $this->set(compact('meetFee', 'meets'));
    }

    /**
     * Delete method
     *
     * @param string|null $id Meet Fee id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $meetFee = $this->MeetFees->get($id);
        if ($this->MeetFees->delete($meetFee)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
