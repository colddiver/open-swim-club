<?php
declare(strict_types=1);

namespace App\Controller\Admin\Store;

use App\Controller\AppController;
use App\Model\Table\StoreProductVariantsTable;
use App\Service\StoreStockService;

class ProductVariantsController extends AppController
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
    protected StoreProductVariantsTable $StoreProductVariants;

    public function initialize(): void
    {
        parent::initialize();
        $this->StoreProductVariants = $this->fetchTable('StoreProductVariants');
    }

    public function index()
    {
        $storeProductVariants = $this->paginate(
            $this->StoreProductVariants->find()->contain(['StoreProducts'])
        );
        $this->set(compact('storeProductVariants'));
    }

    public function view($id = null)
    {
        $storeProductVariant = $this->StoreProductVariants->get($id, contain: ['StoreProducts', 'StoreOrderItems' => ['StoreOrders' => ['Users']]]);
        $this->set(compact('storeProductVariant'));
    }

    public function add()
    {
        $storeProductVariant = $this->StoreProductVariants->newEmptyEntity();

        // Pre-fill product from query string when arriving from product view
        $productId = $this->request->getQuery('product_id');
        if ($productId) {
            $storeProductVariant->store_product_id = (int)$productId;
        }

        if ($this->request->is('post')) {
            $storeProductVariant = $this->StoreProductVariants->patchEntity($storeProductVariant, $this->request->getData());
            if ($this->StoreProductVariants->save($storeProductVariant)) {
                $this->Flash->success(__('The variant has been saved.'));
                return $this->redirect('/admin/store/products/view/' . $storeProductVariant->store_product_id);
            }
            $this->Flash->error(__('The variant could not be saved because errors were found.'));
        }

        $storeProducts = $this->StoreProductVariants->StoreProducts
            ->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->toArray();

        $parentProduct = null;
        if ($productId) {
            try {
                $parentProduct = $this->StoreProductVariants->StoreProducts->get((int)$productId);
            } catch (\Cake\Datasource\Exception\RecordNotFoundException $e) {
                // Product not found — banner simply won't show
            }
        }

        $this->set(compact('storeProductVariant', 'storeProducts', 'parentProduct'));
    }

    public function edit($id = null)
    {
        // Every locale's colour, for the translation inputs on the form.
        $storeProductVariant = $this->StoreProductVariants->find('translations')
            ->where(['StoreProductVariants.id' => $id])
            ->contain(['StoreProducts', 'StoreProductPhotos'])
            ->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $data = $this->request->getData();
            // By how much the count was corrected, not what it was corrected to: goods may have been
            // sold since the page was opened, and what it says would put them back on the shelf.
            $correction = (int)($data['quantity'] ?? 0) - (int)($data['quantity_shown'] ?? $data['quantity'] ?? 0);
            unset($data['quantity'], $data['quantity_shown']);
            $storeProductVariant = $this->StoreProductVariants->patchEntity($storeProductVariant, $data);
            if ($this->StoreProductVariants->save($storeProductVariant)) {
                if ($correction !== 0) {
                    (new StoreStockService())->adjust(
                        (int)$storeProductVariant->get('id'),
                        $correction,
                        $this->fetchTable('StoreInventoryMovementReasons')->idForCode('correction'),
                        $this->request->getAttribute('identity')?->id,
                    );
                }
                $this->Flash->success(__('The variant has been saved.'));
                return $this->redirect('/admin/store/products/view/' . $storeProductVariant->store_product_id);
            }
            $this->Flash->error(__('The variant could not be saved because errors were found.'));
        }

        $storeProducts = $this->StoreProductVariants->StoreProducts
            ->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->toArray();
        $this->set(compact('storeProductVariant', 'storeProducts'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $storeProductVariant = $this->StoreProductVariants->get($id);
        $productId = $storeProductVariant->store_product_id;
        if ($this->StoreProductVariants->delete($storeProductVariant)) {
            $this->Flash->success(__('The variant has been deleted.'));
        } else {
            $this->Flash->error(__('The variant could not be deleted. Please, try again.'));
        }
        return $this->redirect('/admin/store/products/view/' . $productId);
    }
}
