<?php
declare(strict_types=1);

namespace App\Controller\Admin\Club;

use App\Controller\AppController;
use App\Model\Table\ClubExpenseTypesTable;

/**
 * ExpenseTypes Controller
 *
 * @property \App\Model\Table\ClubExpenseTypesTable $ClubExpenseTypes
 */
class ExpenseTypesController extends AppController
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
    protected ClubExpenseTypesTable $ClubExpenseTypes;

    public function initialize(): void
    {
        parent::initialize();
        $this->ClubExpenseTypes = $this->fetchTable('ClubExpenseTypes');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $expenseTypes = $this->paginate($this->ClubExpenseTypes);

        $this->set(compact('expenseTypes'));
    }

    /**
     * View method
     *
     * @param string|null $id Expense Type id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $expenseType = $this->ClubExpenseTypes->find('translations')->where(['ClubExpenseTypes.id' => $id])->contain(['ClubExpenses'])->firstOrFail();

        $this->set('expenseType', $expenseType);
        
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $expenseType = $this->ClubExpenseTypes->newEmptyEntity();
        if ($this->request->is('post')) {
            $expenseType = $this->ClubExpenseTypes->patchEntity($expenseType, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $expenseType->created_by = $user_id;
            $expenseType->modified_by = $user_id;
            
            if ($this->ClubExpenseTypes->save($expenseType)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
                $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('expenseType'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Expense Type id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $expenseType = $this->ClubExpenseTypes->find('translations')->where(['ClubExpenseTypes.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $expenseType = $this->ClubExpenseTypes->patchEntity($expenseType, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $expenseType->modified_by = $user_id;
            
            if ($this->ClubExpenseTypes->save($expenseType)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('expenseType'));
        
        
    }

    /**
     * Delete method
     *
     * @param string|null $id Expense Type id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $expenseType = $this->ClubExpenseTypes->get($id);
        if ($this->ClubExpenseTypes->delete($expenseType)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }

}
