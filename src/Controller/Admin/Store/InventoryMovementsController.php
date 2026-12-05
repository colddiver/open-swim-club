<?php
declare(strict_types=1);

namespace App\Controller\Admin\Store;

use App\Controller\AppController;
use App\Model\Table\StoreInventoryMovementsTable;
use Cake\Core\Configure;
use Cake\Log\Log;

class InventoryMovementsController extends AppController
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
    protected StoreInventoryMovementsTable $StoreInventoryMovements;

    public function initialize(): void
    {
        parent::initialize();
        $this->StoreInventoryMovements = $this->fetchTable('StoreInventoryMovements');
    }

    /**
     * Adjust quantities for all variants of a product in one form.
     * GET  /admin/store/inventory-movements/adjust/{productId}
     * POST /admin/store/inventory-movements/adjust/{productId}
     */
    public function adjust($productId = null)
    {
        $productsTable = $this->fetchTable('StoreProducts');
        $variantsTable = $this->fetchTable('StoreProductVariants');
        $reasonsTable  = $this->fetchTable('StoreInventoryMovementReasons');

        $product = $productsTable->find('translations')
            ->contain([
                // A plain contain: the colour comes back in the current locale,
                // which is all a stock picker needs.
                'StoreProductVariants' => function ($q) {
                    return $q->contain(['StoreProductPhotos']);
                },
            ])
            ->where(['StoreProducts.id' => $productId])
            ->firstOrFail();

        $reasons = $reasonsTable->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->all();

        // Read before the POST block, not after it: the two early returns inside pass this to
        // compact(), which quietly drops a name it cannot find and warns while doing it.
        $configuredLocales = Configure::read('App.configuredLocales', ['en']);

        if ($this->request->is('post')) {
            $adjustments = (array)($this->request->getData('adjustments') ?? []);
            $reasonId    = (int)$this->request->getData('reason_id');

            if (empty($reasonId)) {
                $this->Flash->error(__('Please select a reason for the adjustment.'));
                $this->set(compact('product', 'reasons', 'configuredLocales'));
                return;
            }

            $hasAny = false;
            foreach ($adjustments as $amount) {
                if ((int)$amount !== 0) {
                    $hasAny = true;
                    break;
                }
            }

            if (!$hasAny) {
                $this->Flash->error(__('No adjustments were entered. All values are zero.'));
                $this->set(compact('product', 'reasons', 'configuredLocales'));
                return;
            }

            try {
                $this->StoreInventoryMovements->getConnection()->transactional(
                    function () use ($adjustments, $reasonId, $variantsTable): void {
                        foreach ($adjustments as $variantId => $amount) {
                            $amount = (int)$amount;
                            if ($amount === 0) {
                                continue;
                            }

                            $movement = $this->StoreInventoryMovements->newEntity([
                                'store_product_variant_id'           => (int)$variantId,
                                'change_amount'                      => $amount,
                                'store_inventory_movement_reason_id' => $reasonId,
                            ]);
                            $this->StoreInventoryMovements->saveOrFail($movement);

                            $variant           = $variantsTable->get((int)$variantId);
                            $variant->quantity = max(0, ($variant->quantity ?? 0) + $amount);
                            $variantsTable->saveOrFail($variant);
                        }
                    }
                );

                $this->Flash->success(__('Inventory quantities have been updated.'));
                return $this->redirect([
                    'prefix'     => 'Admin/Store',
                    'controller' => 'Products',
                    'action'     => 'view',
                    $productId,
                ]);
            } catch (\Exception $e) {
                // The whole adjustment is transactional, so nothing was written —
                // but without a log there is no way to find out why stock did not
                // move. Record it before showing the generic message.
                Log::error(sprintf(
                    '[Store] inventory adjustment failed for product %s: %s (%s:%d)',
                    (string)$productId,
                    $e->getMessage(),
                    $e->getFile(),
                    $e->getLine()
                ));
                $this->Flash->error(__('Could not save inventory adjustments. Please try again.'));
            }
        }

        $this->set(compact('product', 'reasons', 'configuredLocales'));
    }
}
