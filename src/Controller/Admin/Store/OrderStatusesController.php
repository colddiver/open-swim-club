<?php
declare(strict_types=1);

namespace App\Controller\Admin\Store;

use App\Controller\AppController;
use App\Model\Table\StoreOrderStatusesTable;
use Cake\Core\Configure;

class OrderStatusesController extends AppController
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
    protected StoreOrderStatusesTable $StoreOrderStatuses;

    public function initialize(): void
    {
        parent::initialize();
        $this->StoreOrderStatuses = $this->fetchTable('StoreOrderStatuses');
    }

    public function index()
    {
        $storeOrderStatuss = $this->paginate($this->StoreOrderStatuses->find('translations'));
        $this->set(compact('storeOrderStatuss'));
    }

    public function view($id = null)
    {
        $storeOrderStatus = $this->StoreOrderStatuses->find('translations')->where(['StoreOrderStatuses.id' => $id])->firstOrFail();
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('storeOrderStatus', 'configuredLocales'));
    }

    public function add()
    {
        $storeOrderStatus = $this->StoreOrderStatuses->newEmptyEntity();
        if ($this->request->is('post')) {
            $storeOrderStatus = $this->StoreOrderStatuses->patchEntity($storeOrderStatus, $this->request->getData());
            if ($this->StoreOrderStatuses->save($storeOrderStatus)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('storeOrderStatus', 'configuredLocales'));
    }

    public function edit($id = null)
    {
        $storeOrderStatus = $this->StoreOrderStatuses->find('translations')->where(['StoreOrderStatuses.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $storeOrderStatus = $this->StoreOrderStatuses->patchEntity($storeOrderStatus, $this->request->getData());
            if ($this->StoreOrderStatuses->save($storeOrderStatus)) {
                $this->Flash->success(__('The form has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('storeOrderStatus', 'configuredLocales'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $storeOrderStatus = $this->StoreOrderStatuses->find('translations')->where(['StoreOrderStatuses.id' => $id])->firstOrFail();
        if ($this->StoreOrderStatuses->delete($storeOrderStatus)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
