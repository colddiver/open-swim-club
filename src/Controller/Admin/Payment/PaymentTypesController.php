<?php
declare(strict_types=1);

namespace App\Controller\Admin\Payment;

use App\Controller\AppController;
use App\Model\Table\PaymentTypesTable;

/**
 * PaymentTypes Controller
 *
 * @property \App\Model\Table\PaymentTypesTable $PaymentTypes
 */
class PaymentTypesController extends AppController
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
    protected PaymentTypesTable $PaymentTypes;

    public function initialize(): void
    {
        parent::initialize();
        $this->PaymentTypes = $this->fetchTable('PaymentTypes');
    }

    /**
     * Index method
     *
     * @return \Cake\Http\Response|null|void
     */
    public function index()
    {
        $paymentTypes = $this->paginate($this->PaymentTypes);

        $this->set(compact('paymentTypes'));
    }

    /**
     * View method
     *
     * @param string|null $id Payment Type id.
     * @return \Cake\Http\Response|null|void
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function view($id = null)
    {
        $paymentType = $this->PaymentTypes->find('translations')->where(['PaymentTypes.id' => $id])->contain(['Payments'])->firstOrFail();

        $this->set('paymentType', $paymentType);
        
    }

    /**
     * Add method
     *
     * @return \Cake\Http\Response|null|void Redirects on successful add, renders view otherwise.
     */
    public function add()
    {
        $paymentType = $this->PaymentTypes->newEmptyEntity();
        if ($this->request->is('post')) {
            $paymentType = $this->PaymentTypes->patchEntity($paymentType, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $paymentType->created_by = $user_id;
            $paymentType->modified_by = $user_id;
            
            if ($this->PaymentTypes->save($paymentType)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
                $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('paymentType'));
    }

    /**
     * Edit method
     *
     * @param string|null $id Payment Type id.
     * @return \Cake\Http\Response|null|void Redirects on successful edit, renders view otherwise.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function edit($id = null)
    {
        $paymentType = $this->PaymentTypes->find('translations')->where(['PaymentTypes.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $paymentType = $this->PaymentTypes->patchEntity($paymentType, $this->request->getData());
            
            $user_id = 0;
            if ( $this->request->getAttribute('identity')?->id ?? 0 ) {
                $user_id = $this->request->getAttribute('identity')?->id ?? 0;
            }
            $paymentType->modified_by = $user_id;
            
            if ($this->PaymentTypes->save($paymentType)) {
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->set(compact('paymentType'));
        
        
    }

    /**
     * Delete method
     *
     * @param string|null $id Payment Type id.
     * @return \Cake\Http\Response|null Redirects to index.
     * @throws \Cake\Datasource\Exception\RecordNotFoundException When record not found.
     */
    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $paymentType = $this->PaymentTypes->get($id);
        if ($paymentType->is_system_type) {
            $this->Flash->error(__('Built-in payment types cannot be deleted.'));
            return $this->redirect(['action' => 'index']);
        }
        if ($this->PaymentTypes->delete($paymentType)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }

}
