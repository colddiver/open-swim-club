<?php
declare(strict_types=1);

namespace App\Controller\Admin\Store;

use App\Controller\AppController;
use App\Model\Table\StoreInventoryMovementReasonsTable;
use Cake\Core\Configure;

class InventoryMovementReasonsController extends AppController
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
    protected StoreInventoryMovementReasonsTable $StoreInventoryMovementReasons;

    public function initialize(): void
    {
        parent::initialize();
        $this->StoreInventoryMovementReasons = $this->fetchTable('StoreInventoryMovementReasons');
    }

    public function index()
    {
        $storeInventoryMovementReasons = $this->paginate(
            $this->StoreInventoryMovementReasons->find('translations')
        );
        $this->set(compact('storeInventoryMovementReasons'));
    }

    public function add()
    {
        $reason = $this->StoreInventoryMovementReasons->newEmptyEntity();
        if ($this->request->is('post')) {
            $reason = $this->StoreInventoryMovementReasons->patchEntity($reason, $this->request->getData());
            if ($this->StoreInventoryMovementReasons->save($reason)) {
                $this->Flash->success(__('Reason saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('Could not save. Please try again.'));
        }
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('reason', 'configuredLocales'));
    }

    public function edit($id = null)
    {
        $reason = $this->StoreInventoryMovementReasons->find('translations')
            ->where(['StoreInventoryMovementReasons.id' => $id])
            ->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $reason = $this->StoreInventoryMovementReasons->patchEntity($reason, $this->request->getData());
            if ($this->StoreInventoryMovementReasons->save($reason)) {
                $this->Flash->success(__('Reason saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('Could not save. Please try again.'));
        }
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);
        $this->set(compact('reason', 'configuredLocales'));
    }

    /**
     * Quick-add a reason via AJAX from the inventory adjust page.
     * POST /admin/store/inventory-movement-reasons/quick-add
     * Returns JSON {success, id, name} or {success, error}.
     */
    public function quickAdd()
    {
        $this->request->allowMethod(['post']);

        $reason = $this->StoreInventoryMovementReasons->newEmptyEntity();
        $reason = $this->StoreInventoryMovementReasons->patchEntity($reason, $this->request->getData());

        if ($this->StoreInventoryMovementReasons->save($reason)) {
            // Pull display name from submitted translations (first non-empty locale wins)
            $translations = (array)($this->request->getData('_translations') ?? []);
            $displayName  = '';
            foreach ($translations as $fields) {
                if (!empty($fields['name'])) {
                    $displayName = $fields['name'];
                    break;
                }
            }
            return $this->response
                ->withType('application/json')
                ->withStringBody(json_encode([
                    'success' => true,
                    'id'      => $reason->id,
                    'name'    => $displayName ?: ($reason->name ?? ''),
                ]));
        }

        return $this->response
            ->withStatus(422)
            ->withType('application/json')
            ->withStringBody(json_encode([
                'success' => false,
                'error'   => __('Could not save the reason. Please try again.'),
            ]));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $reason = $this->StoreInventoryMovementReasons->get($id);
        if ($this->StoreInventoryMovementReasons->delete($reason)) {
            $this->Flash->success(__('Reason deleted.'));
        } else {
            $this->Flash->error(__('Could not delete. Please try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
