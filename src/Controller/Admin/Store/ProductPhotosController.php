<?php
declare(strict_types=1);

namespace App\Controller\Admin\Store;

use App\Controller\AppController;
use App\Model\Table\StoreProductPhotosTable;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;

/**
 * AJAX controller for store product photo management.
 *
 * All actions respond with JSON. Accessible only to admins.
 *
 * Routes (under /admin/store/):
 *   POST product-photos/upload/{ownerType}/{ownerId}
 *   POST product-photos/delete/{id}
 *   POST product-photos/reorder/{ownerType}/{ownerId}
 *
 * @property \App\Model\Table\StoreProductPhotosTable $StoreProductPhotos
 */
class ProductPhotosController extends AppController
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
    protected StoreProductPhotosTable $StoreProductPhotos;

    public function initialize(): void
    {
        parent::initialize();
        $this->StoreProductPhotos = $this->fetchTable('StoreProductPhotos');
    }

    // ── Upload ────────────────────────────────────────────────────────────────

    /**
     * POST /admin/store/product-photos/upload/{ownerType}/{ownerId}
     *
     * Expects a multipart upload with field "photo".
     * Saves the file to webroot/files/store_product_photos/{ownerType}/{ownerId}/
     * Creates a StoreProductPhoto record.
     * Returns JSON: {success, photo: {id, file_path, display_order}}
     */
    public function upload(string $ownerType, int $ownerId): void
    {
        $this->request->allowMethod('post');
        $this->viewBuilder()->setClassName('Json');
        $this->viewBuilder()->setOption('serialize', ['success', 'photo', 'error']);

        [$productId, $variantId] = $this->_resolveOwner($ownerType, $ownerId);

        $upload = $this->request->getUploadedFile('photo');
        if (!$upload || $upload->getError() !== UPLOAD_ERR_OK) {
            $this->set(['success' => false, 'error' => __('No valid file received.'), 'photo' => null]);
            return;
        }

        $ext = strtolower(pathinfo((string)$upload->getClientFilename(), PATHINFO_EXTENSION));
        if (!in_array($ext, StoreProductPhotosTable::EXTENSIONS, true)) {
            $this->set(['success' => false, 'error' => __('Invalid file type.'), 'photo' => null]);
            return;
        }

        // Landed in TMP first, then stored by the table, so the wizard and this share one way in.
        $landed = TMP . 'store_photo_' . bin2hex(random_bytes(8));
        $upload->moveTo($landed);
        $photo = $this->StoreProductPhotos->storeFile($landed, $ext, $productId, $variantId);
        if ($photo === null) {
            $this->set(['success' => false, 'error' => __('Could not save photo record.'), 'photo' => null]);
            return;
        }
        $filePath = $photo->file_path;
        $nextOrder = $photo->display_order;

        $this->set([
            'success' => true,
            'error'   => null,
            'photo'   => [
                'id'            => $photo->id,
                'file_path'     => $filePath,
                'display_order' => $nextOrder,
            ],
        ]);
    }

    // ── Delete ────────────────────────────────────────────────────────────────

    /**
     * POST /admin/store/product-photos/delete/{id}
     *
     * Deletes the photo record and its file from disk.
     * Returns JSON: {success, error}
     */
    public function delete(int $id): void
    {
        $this->request->allowMethod('post');
        $this->viewBuilder()->setClassName('Json');
        $this->viewBuilder()->setOption('serialize', ['success', 'error']);

        $photo = $this->StoreProductPhotos->find()
            ->where(['id' => $id])
            ->first();

        if (!$photo) {
            $this->set(['success' => false, 'error' => __('Photo not found.')]);
            return;
        }

        // Delete file from disk (only files under our managed directory)
        $absPath = $photo->absolute_path;
        if ($absPath && str_contains($absPath, 'store_product_photos') && file_exists($absPath)) {
            unlink($absPath);
        }

        if ($this->StoreProductPhotos->delete($photo)) {
            $this->set(['success' => true, 'error' => null]);
        } else {
            $this->set(['success' => false, 'error' => __('Could not delete photo record.')]);
        }
    }

    // ── Alt text ──────────────────────────────────────────────────────────────

    /**
     * GET|POST /admin/store/product-photos/alt/{id}
     *
     * One photograph's alt text, in every language: what it shows, for a member who cannot see
     * it. The storefront reads it, and falls back to the product's name where there is none.
     */
    public function alt(int $id): ?Response
    {
        $photo = $this->StoreProductPhotos->find('translations')
            ->contain(['StoreProducts', 'StoreProductVariants'])
            ->where(['StoreProductPhotos.id' => $id])
            ->first();
        if ($photo === null) {
            throw new NotFoundException(__('Photo not found.'));
        }
        /** @var \App\Model\Entity\StoreProductPhoto $photo */
        $back = $photo->store_product_variant_id !== null
            ? '/admin/store/product-variants/edit/' . $photo->store_product_variant_id
            : '/admin/store/products/edit/' . $photo->store_product_id;

        if ($this->request->is(['post', 'put'])) {
            $data = $this->request->getData();
            $photo = $this->StoreProductPhotos->patchEntity($photo, $data, ['fields' => ['_translations']]);
            if ($this->StoreProductPhotos->save($photo)) {
                $this->Flash->success(__('Alt text saved.'));

                return $this->redirect($back);
            }
            $this->Flash->error(__('The alt text could not be saved.'));
        }
        $this->set(compact('photo', 'back'));
        $this->set('title', __('Alt text'));

        return null;
    }

    // ── Reorder ───────────────────────────────────────────────────────────────

    /**
     * POST /admin/store/product-photos/reorder/{ownerType}/{ownerId}
     *
     * Expects POST body: {"ids": [3, 1, 2]}  (ordered array of photo IDs)
     * Updates display_order to match the submitted order.
     * Returns JSON: {success, error}
     */
    public function reorder(string $ownerType, int $ownerId): void
    {
        $this->request->allowMethod('post');
        $this->viewBuilder()->setClassName('Json');
        $this->viewBuilder()->setOption('serialize', ['success', 'error']);

        [$productId, $variantId] = $this->_resolveOwner($ownerType, $ownerId);

        $ids = $this->request->getData('ids');
        if (!is_array($ids) || empty($ids)) {
            $this->set(['success' => false, 'error' => __('No photo IDs provided.')]);
            return;
        }

        // Validate that all IDs belong to this owner
        $whereOwner = $productId !== null
            ? ['store_product_id' => $productId, 'store_product_variant_id IS' => null]
            : ['store_product_variant_id' => $variantId];

        $ownedPhotos = $this->StoreProductPhotos->find()
            ->where($whereOwner)
            ->select(['id'])
            ->all()
            ->map(fn($p) => $p->id)
            ->toList();

        foreach ($ids as $id) {
            if (!in_array((int)$id, $ownedPhotos, true)) {
                $this->set(['success' => false, 'error' => __('Invalid photo ID.')]);
                return;
            }
        }

        $this->StoreProductPhotos->getConnection()->transactional(function () use ($ids) {
            foreach ($ids as $order => $id) {
                $this->StoreProductPhotos->updateAll(
                    ['display_order' => $order],
                    ['id' => (int)$id]
                );
            }
        });

        $this->set(['success' => true, 'error' => null]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Validates ownerType and returns [productId, variantId] with one null.
     */
    private function _resolveOwner(string $ownerType, int $ownerId): array
    {
        if ($ownerType === 'product') {
            $this->fetchTable('StoreProducts')->get($ownerId); // 404 if not found
            return [$ownerId, null];
        }
        if ($ownerType === 'variant') {
            $this->fetchTable('StoreProductVariants')->get($ownerId); // 404 if not found
            return [null, $ownerId];
        }
        throw new BadRequestException(__('Invalid owner type.'));
    }
}
