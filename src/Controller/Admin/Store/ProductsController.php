<?php
declare(strict_types=1);

namespace App\Controller\Admin\Store;

use App\Controller\AppController;
use App\Model\Table\StoreProductsTable;

/**
 * @property \App\Model\Table\StoreProductsTable $StoreProducts
 */
class ProductsController extends AppController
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
    protected StoreProductsTable $StoreProducts;

    public function initialize(): void
    {
        parent::initialize();
        $this->StoreProducts = $this->fetchTable('StoreProducts');
    }

    public function index()
    {
        $products = $this->paginate(
            $this->StoreProducts->find('translations')
                ->contain(['StoreProductVariants'])
        );
        $this->set(compact('products'));
    }

    public function view($id = null)
    {
        $product = $this->StoreProducts->find('translations')
            ->where(['StoreProducts.id' => $id])
            ->contain([
                'StoreProductPhotos',
                // Each variant's colour is translated; TranslateBehavior fills it in
                // for the current locale on a plain contain, which is all this
                // page shows. find('translations') is for editing every locale.
                'StoreProductVariants' => function ($q) {
                    return $q->contain(['StoreProductPhotos']);
                },
            ])
            ->firstOrFail();

        $variantIds = array_map(fn($v) => $v->id, $product->store_product_variants ?? []);

        $variantOrderCounts = [];
        $orderItems = [];

        if (!empty($variantIds)) {
            // Cheap per-variant order count
            $variantOrderCounts = $this->fetchTable('StoreOrderItems')
                ->unhydratedFind()
                ->select(fn($q) => ['store_product_variant_id', 'cnt' => $q->func()->count('*')])
                ->where(['StoreOrderItems.store_product_variant_id IN' => $variantIds])
                ->groupBy(['StoreOrderItems.store_product_variant_id'])
                ->all()
                ->combine('store_product_variant_id', 'cnt')
                ->toArray();

            // Flat order history with minimal fields only
            $variantMap = [];
            foreach ($product->store_product_variants as $v) {
                $variantMap[$v->id] = $v;
            }

            $orderItems = $this->fetchTable('StoreOrderItems')
                ->find()
                ->select([
                    'StoreOrderItems.id',
                    'StoreOrderItems.store_order_id',
                    'StoreOrderItems.store_product_variant_id',
                    'StoreOrderItems.quantity',
                    'StoreOrderItems.unit_price',
                ])
                ->where(['StoreOrderItems.store_product_variant_id IN' => $variantIds])
                ->contain([
                    'StoreOrders' => fn($q) => $q
                        ->select(['StoreOrders.id', 'StoreOrders.user_id', 'StoreOrders.created'])
                        ->contain(['Users' => fn($q) => $q->select(['Users.id', 'Users.first_name', 'Users.last_name'])]),
                ])
                ->all();

            foreach ($orderItems as $item) {
                $item->_variant = $variantMap[$item->store_product_variant_id] ?? null;
            }
        }

        // Recent inventory movements for all variants of this product
        $movements = [];
        if (!empty($variantIds)) {
            $movements = $this->fetchTable('StoreInventoryMovements')
                ->find()
                ->contain([
                    'StoreInventoryMovementReasons',
                    'StoreProductVariants',
                ])
                ->where(['StoreInventoryMovements.store_product_variant_id IN' => $variantIds])
                ->orderBy(['StoreInventoryMovements.created' => 'DESC'])
                ->limit(50)
                ->all();
        }

        // What is on the shelf is not all for sale: some of it is owed to people
        // who have already ordered it, and the club needs to see whose it is --
        // and whether it has been paid for, since that is what lets it be handed
        // over.
        $claimsByVariant = !empty($variantIds)
            ? (new \App\Service\StoreStockService())->claimsByVariant(array_map('intval', $variantIds))
            : [];

        $this->set(compact('product', 'variantOrderCounts', 'orderItems', 'movements', 'claimsByVariant'));
    }

    public function add()
    {
        $product = $this->StoreProducts->newEmptyEntity();
        if ($this->request->is('post')) {
            $product = $this->StoreProducts->patchEntity($product, $this->request->getData());
            $userId = $this->request->getAttribute('identity')?->id ?? null;
            $product->created_by  = $userId;
            $product->modified_by = $userId;
            if ($product->is_discontinued) {
                $product->is_active = false;
            }

            if ($this->StoreProducts->save($product)) {
                $this->StoreProducts->saveEntitlements($product->id, (array)$this->request->getData('entitlements'));
                $this->Flash->success(__('The product has been saved.'));
                return $this->redirect(['action' => 'view', $product->id]);
            }
            $this->Flash->error(__('The product could not be saved because error(s) were found.'));
        }
        $selectedAudiences = array_values((array)$this->request->getData('entitlements'));
        $this->set(compact('product', 'selectedAudiences'));
    }

    public function edit($id = null)
    {
        $product = $this->StoreProducts->find('translations')
            ->where(['StoreProducts.id' => $id])
            ->contain(['StoreProductVariants', 'StoreProductPhotos', 'StoreProductEntitlements'])
            ->firstOrFail();

        if ($this->request->is(['patch', 'post', 'put'])) {
            $product = $this->StoreProducts->patchEntity($product, $this->request->getData());
            $product->modified_by = $this->request->getAttribute('identity')?->id ?? null;
            // Discontinued products must never be active
            if ($product->is_discontinued) {
                $product->is_active = false;
            }

            if ($this->StoreProducts->save($product)) {
                $this->StoreProducts->saveEntitlements($product->id, (array)$this->request->getData('entitlements'));
                $this->Flash->success(__('The product has been saved.'));
                return $this->redirect(['action' => 'view', $product->id]);
            }
            $this->Flash->error(__('The product could not be saved because error(s) were found.'));
        }
        $selectedAudiences = $this->request->is(['patch', 'post', 'put'])
            ? array_values((array)$this->request->getData('entitlements'))
            : array_map(fn($e) => $e->audience, $product->store_product_entitlements ?? []);
        $this->set(compact('product', 'selectedAudiences'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $product = $this->StoreProducts->get($id);
        if ($this->StoreProducts->delete($product)) {
            $this->Flash->success(__('The product has been deleted.'));
        } else {
            $this->Flash->error(__('The product could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }

    /**
     * New Product Wizard — 3-step guided setup.
     *
     * Step 1: Basic info (name, description, base_price, is_active, product photo)
     * Step 2: Variants  (size, colour, price override, quantity per row)
     * Step 3: Review & Create
     */
    public function wizard(int $step = 1): ?\Cake\Http\Response
    {
        $session    = $this->request->getSession();
        $wizardData = $session->read('StoreProductWizard') ?? [];
        $totalSteps = 3;
        $wizardBase = '/admin/store/products/wizard';

        if ($this->request->is(['post', 'put'])) {
            $postData = $this->request->getData();
            $action   = $postData['_wizard_action'] ?? 'next';
            unset($postData['_wizard_action']);

            // Step 1: handle product photo upload to temp dir
            if ($step === 1) {
                // Only this action names the temp file: a posted path was unlinked by the next upload.
                unset($postData['_tmp_photo'], $postData['_tmp_photo_client_name']);
                $upload = $this->request->getUploadedFile('photo');
                if ($upload && $upload->getError() === UPLOAD_ERR_OK) {
                    $tmpDir = TMP . 'store_wizard' . DS;
                    if (!is_dir($tmpDir)) {
                        mkdir($tmpDir, 0755, true);
                    }
                    // Clear any previous temp photo
                    if (!empty($wizardData['step1']['_tmp_photo'])) {
                        @unlink($wizardData['step1']['_tmp_photo']);
                    }
                    $ext     = pathinfo($upload->getClientFilename(), PATHINFO_EXTENSION);
                    $tmpName = uniqid('product_', true) . '.' . $ext;
                    $tmpPath = $tmpDir . $tmpName;
                    $upload->moveTo($tmpPath);
                    $postData['_tmp_photo']            = $tmpPath;
                    $postData['_tmp_photo_client_name'] = $upload->getClientFilename();
                } elseif (!empty($wizardData['step1']['_tmp_photo'])) {
                    // Keep existing temp photo across navigation
                    $postData['_tmp_photo']            = $wizardData['step1']['_tmp_photo'];
                    $postData['_tmp_photo_client_name'] = $wizardData['step1']['_tmp_photo_client_name'] ?? '';
                }
                unset($postData['photo']);
            }

            $wizardData["step{$step}"] = $postData;
            $session->write('StoreProductWizard', $wizardData);

            if ($action === 'back' && $step > 1) {
                return $this->redirect($wizardBase . '/' . ($step - 1));
            } elseif ($action === 'create') {
                return $this->_finalizeProductWizard($wizardData);
            } else {
                return $this->redirect($wizardBase . '/' . min($step + 1, $totalSteps));
            }
        }

        // Build a pre-populated entity so the translation-row element has values to render
        $d1      = $wizardData['step1'] ?? [];
        $product = $this->StoreProducts->newEntity([
            '_translations' => $d1['_translations'] ?? [],
        ]);

        $this->set(compact('step', 'totalSteps', 'wizardData', 'wizardBase', 'product'));
        return null;
    }

    private function _finalizeProductWizard(array $data): \Cake\Http\Response
    {
        $s1     = $data['step1'] ?? [];
        $s2     = $data['step2'] ?? [];
        $userId = $this->request->getAttribute('identity')?->id ?? null;

        // Build product entity
        $product = $this->StoreProducts->newEntity([
            '_translations' => $s1['_translations'] ?? [],
            'base_price'    => $s1['base_price'] ?? null,
            'is_active'     => !empty($s1['is_active']) ? 1 : 0,
        ]);
        $product->created_by  = $userId;
        $product->modified_by = $userId;

        if (!$this->StoreProducts->save($product)) {
            $this->Flash->error(__('Could not create the product. Please try again.'));
            return $this->redirect('/admin/store/products/wizard/1');
        }

        // The photo chosen in step 1 becomes the product's first photo, stored the way the photo
        // manager stores one. Only a path this action wrote is used (step 1 never takes it from
        // the form); storeFile() uses the temp file up whether or not it is kept.
        $tmpPhoto = (string)($s1['_tmp_photo'] ?? '');
        if ($tmpPhoto !== '' && dirname($tmpPhoto) === rtrim(TMP . 'store_wizard', DS) && is_file($tmpPhoto)) {
            $extension = strtolower(pathinfo($tmpPhoto, PATHINFO_EXTENSION));
            $photos = $this->fetchTable('StoreProductPhotos');
            if ($photos->storeFile($tmpPhoto, $extension, (int)$product->id, null) === null) {
                $this->Flash->warning(
                    __('The product was created, but its photo could not be kept. Add it from the product page.'),
                );
            }
        }

        // Save variants
        $variantsTable = $this->fetchTable('StoreProductVariants');
        foreach ($s2['variants'] ?? [] as $vd) {
            // The colour is translated: one value per language, any of which may be blank.
            $colours = array_filter(
                array_map(fn($t) => ['color' => trim((string)($t['color'] ?? ''))], $vd['_translations'] ?? []),
                fn($t) => $t['color'] !== '',
            );
            if (empty($vd['size']) && !$colours) {
                continue; // skip blank rows
            }
            $variant = $variantsTable->newEntity([
                'store_product_id' => $product->id,
                'size'             => $vd['size'] ?: null,
                '_translations'    => $colours,
                'price'            => $vd['price'] ?: null,
                'quantity'         => (int)($vd['quantity'] ?? 0),
            ]);
            $variantsTable->save($variant);
        }

        // Clear wizard session
        $this->request->getSession()->delete('StoreProductWizard');

        $this->Flash->success(__('Product created successfully. You can now upload photos for each variant.'));
        return $this->redirect('/admin/store/products/view/' . $product->id);
    }

}
