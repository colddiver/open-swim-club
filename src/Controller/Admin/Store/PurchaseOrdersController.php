<?php
declare(strict_types=1);

namespace App\Controller\Admin\Store;

use App\Controller\AppController;
use App\Model\Table\StorePurchaseOrdersTable;
use App\Service\StoreCostingService;

/**
 * Restocking: what the club ordered, what it cost all in, and whether the shelf
 * price covers that.
 *
 * The store could always say how many jackets it had and never what they cost,
 * so nobody could answer the only question that matters when pricing one. An
 * order records the supplier's per-unit prices, then the tax and shipping
 * charged across the whole lot, and the screens work out each product's real
 * landed cost from there.
 *
 * @property \App\Model\Table\StorePurchaseOrdersTable $StorePurchaseOrders
 */
class PurchaseOrdersController extends AppController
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
    protected StorePurchaseOrdersTable $StorePurchaseOrders;

    public function initialize(): void
    {
        parent::initialize();
        $this->StorePurchaseOrders = $this->fetchTable('StorePurchaseOrders');
    }

    public function index(): void
    {
        $orders = $this->paginate(
            $this->StorePurchaseOrders->find()
                ->contain(['StorePurchaseOrderItems'])
                ->orderBy(['StorePurchaseOrders.ordered_on' => 'DESC'])
        );

        $costing = new StoreCostingService();
        $totals  = [];
        foreach ($orders as $order) {
            $totals[$order->id] = $costing->orderTotals($order);
        }

        $this->set(compact('orders', 'totals'));
    }

    public function view(string $id): void
    {
        $order = $this->_orderWithItems($id);

        $costing = new StoreCostingService();
        $lines   = $costing->landedCosts($order);
        $totals  = $costing->orderTotals($order);

        // What each product's shelf price would earn at the cost this order
        // established, once the processor has taken its cut.
        $margins = [];
        foreach ($lines as $line) {
            $variant = $line['item']->store_product_variant ?? null;
            $price   = (float)($variant->price ?? $variant->store_product->base_price ?? 0);
            $margins[$line['item']->id] = $costing->marginAt($price, $line['landed_unit']);
        }

        $this->set(compact('order', 'lines', 'totals', 'margins'));
    }

    /**
     * Record a restock.
     *
     * A group order can raise one of these directly (?group_order=<id>): the
     * club has just collected a list of what its members want, and re-typing it
     * into a supplier order is both tedious and how a size gets missed. The
     * lines arrive filled in from what members have *paid* for -- the club does
     * not order shirts nobody has paid for -- and every number stays editable,
     * because the same order is usually the moment to buy a few spares for the
     * shelf.
     */
    public function add()
    {
        $order = $this->StorePurchaseOrders->newEmptyEntity();
        $groupOrderId = (string)$this->request->getQuery('group_order');
        [$groupOrder, $prefill] = $this->_groupOrderPrefill($groupOrderId);

        if ($this->request->is('post')) {
            $data = $this->request->getData();
            // Blank rows are how a form with spare lines behaves; they are not
            // an error, they are simply nothing ordered.
            $data['store_purchase_order_items'] = array_values(array_filter(
                $data['store_purchase_order_items'] ?? [],
                fn($row) => !empty($row['store_product_variant_id']) && (int)($row['quantity'] ?? 0) > 0
            ));

            $order = $this->StorePurchaseOrders->patchEntity($order, $data, [
                'associated' => ['StorePurchaseOrderItems'],
            ]);
            $order->set('id', \Cake\Utility\Text::uuid());
            // Raised from a group order: remember which, so neither screen has
            // to guess whether the shirts have already been ordered.
            if ($groupOrder) {
                $order->set('store_group_order_id', $groupOrderId);
            }

            if ($blocked = $this->_blockedByClosedBooks($data['ordered_on'] ?? null)) {
                return $blocked;
            }

            if (empty($order->store_purchase_order_items)) {
                $this->Flash->error(__('Add at least one product to the order.'));
            } elseif ($this->StorePurchaseOrders->save($order, ['associated' => ['StorePurchaseOrderItems']])) {
                $this->Flash->success(__('The restock has been recorded. Mark it received when the stock arrives.'));

                return $this->redirect(['action' => 'view', $order->id]);
            } else {
                $this->Flash->error(__('The restock could not be saved because error(s) were found.'));
            }
        }

        $this->set('order', $order);
        $this->set('variants', $this->_variantOptions());
        $this->set('products', $this->_productOptions());
        $this->set(compact('groupOrder', 'prefill'));
    }

    /**
     * The group order a restock is being raised from, and the lines it suggests.
     *
     * Quantities follow the money: what members have paid for is what the club
     * commits to buying. What they have asked for but not paid is shown beside
     * it rather than added in, so whoever places the order can decide -- chase
     * the payment, order it anyway, or leave it.
     *
     * @return array{0: \Cake\Datasource\EntityInterface|null, 1: list<array<string, mixed>>}
     */
    private function _groupOrderPrefill(string $groupOrderId): array
    {
        if ($groupOrderId === '') {
            return [null, []];
        }

        $groupOrder = $this->fetchTable('StoreGroupOrders')->find()
            ->contain(['Meets', 'Seasons'])
            ->where(['StoreGroupOrders.id' => $groupOrderId])
            ->first();
        if (!$groupOrder) {
            return [null, []];
        }

        $items = $this->fetchTable('StoreGroupOrderUserItems')->find()
            ->contain(['StoreProductVariants' => ['StoreProducts' => fn($q) => $q->find('translations')]])
            ->where([
                'StoreGroupOrderUserItems.store_group_order_id' => $groupOrderId,
                'StoreGroupOrderUserItems.status'               => 'active',
            ])
            ->all();

        $byVariant = [];
        foreach ($items as $item) {
            $variantId = (int)$item->store_product_variant_id;
            $qty       = (int)$item->quantity;
            if ($variantId <= 0 || $qty <= 0) {
                continue;
            }
            if (!isset($byVariant[$variantId])) {
                $variant = $item->store_product_variant;
                $byVariant[$variantId] = [
                    'variant_id' => $variantId,
                    'label'      => trim(sprintf(
                        '%s%s',
                        $variant?->store_product?->name ?? __('Unknown product'),
                        ($variant->variant_name ?? '') !== '' ? ' — ' . $variant->variant_name : '',
                    )),
                    'paid'     => 0,
                    'unpaid'   => 0,
                    'quantity' => 0,
                ];
            }
            $byVariant[$variantId][$item->is_paid ? 'paid' : 'unpaid'] += $qty;
        }

        foreach ($byVariant as &$line) {
            $line['quantity'] = $line['paid'];
        }
        usort($byVariant, fn($a, $b) => $a['label'] <=> $b['label']);

        return [$groupOrder, array_values($byVariant)];
    }

    /**
     * Receiving is what makes a restock real: the stock count goes up and the
     * money is booked as an expense. Both happen once.
     */
    public function receive(string $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $order = $this->_orderWithItems($id);

        if ($blocked = $this->_blockedByClosedBooks(date('Y-m-d'))) {
            return $blocked;
        }

        // Per line, because a delivery does not always match the order.
        $counts = [];
        foreach ((array)$this->request->getData('received') as $itemId => $qty) {
            $counts[(int)$itemId] = (int)$qty;
        }

        $received = (new StoreCostingService())
            ->receive($order, $this->request->getAttribute('identity')?->id, $counts);

        if ($received) {
            $short = 0;
            foreach ($order->store_purchase_order_items ?? [] as $item) {
                if ((int)$item->quantity_received !== (int)$item->quantity) {
                    $short++;
                }
            }
            $this->Flash->success($short > 0
                ? __('Stock received and the cost recorded. {0} line(s) did not match what was ordered — worth raising with the supplier.', $short)
                : __('Stock received and the cost recorded against the store.'));
        } else {
            $this->Flash->error(__('This restock has already been received.'));
        }

        return $this->redirect(['action' => 'view', $id]);
    }

    public function delete(string $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $order = $this->StorePurchaseOrders->get($id);

        // Deleting a received order would leave stock on the shelf that the
        // books no longer explain.
        if ($order->received_on !== null) {
            $this->Flash->error(__('This restock has been received, so it can no longer be deleted.'));

            return $this->redirect(['action' => 'view', $id]);
        }

        if ($blocked = $this->_blockedByClosedBooks($order->ordered_on?->format('Y-m-d'))) {
            return $blocked;
        }

        if ($this->StorePurchaseOrders->delete($order)) {
            $this->Flash->success(__('The restock has been deleted.'));
        } else {
            $this->Flash->error(__('The restock could not be deleted. Please try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }

    private function _orderWithItems(string $id): \Cake\Datasource\EntityInterface
    {
        return $this->StorePurchaseOrders->find()
            ->where(['StorePurchaseOrders.id' => $id])
            ->contain([
                'StorePurchaseOrderItems' => [
                    'StoreProductVariants' => ['StoreProducts' => fn($q) => $q->find('translations')],
                ],
                'StoreGroupOrders' => ['Meets', 'Seasons'],
            ])
            ->firstOrFail();
    }

    /** Products a new size can be hung off, for the quick-add. */
    private function _productOptions(): array
    {
        return $this->fetchTable('StoreProducts')->find('translations')
            ->where(['StoreProducts.is_discontinued' => false])
            ->all()
            ->combine('id', fn($p) => $p->name ?? __('Product'))
            ->toArray();
    }

    /** Every variant a restock could be for, labelled the way the club names it. */
    private function _variantOptions(): array
    {
        $variants = $this->fetchTable('StoreProductVariants')->find()
            ->contain(['StoreProducts' => fn($q) => $q->find('translations')])
            ->orderBy(['StoreProductVariants.store_product_id' => 'ASC'])
            ->all();

        $out = [];
        foreach ($variants as $v) {
            $name = $v->store_product->name ?? __('Product');
            $variantName = (string)$v->get('variant_name');
            $out[$v->id] = $variantName !== '' ? $name . ' — ' . $variantName : (string)$name;
        }

        return $out;
    }

    /**
     * A restock lands in the season its date falls inside, so it is refused when
     * that season's accounts are closed. A restock in the gap between seasons
     * rolls up nowhere and is never blocked.
     */
    private function _blockedByClosedBooks(?string $date): ?\Cake\Http\Response
    {
        $state = (new \App\Service\FinancialLockService())->forDate($date);
        if (!$state['locked']) {
            return null;
        }

        $this->Flash->error(__('Those accounts are closed, so this restock can no longer be changed. {0}', $state['reason']));

        return $this->redirect(['action' => 'index']);
    }

    /**
     * Create a product and its first variant without leaving the restock form.
     *
     * Restocking is when a club discovers it is buying something it has never
     * sold before, and sending someone to the product screens to define it --
     * then back here to find their half-filled order gone -- is how a restock
     * ends up recorded on paper instead.
     *
     * Answers JSON because the form adds the new line in place.
     */
    public function quickAddProduct(): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $this->viewBuilder()->setClassName('Json');

        $data  = $this->request->getData();
        $name  = trim((string)($data['name'] ?? ''));
        $size  = trim((string)($data['size'] ?? ''));
        $price = (float)($data['base_price'] ?? 0);

        if ($name === '') {
            return $this->_json(['error' => __('Give the product a name.')], 422);
        }

        $products = $this->fetchTable('StoreProducts');
        $variants = $this->fetchTable('StoreProductVariants');
        $userId   = $this->request->getAttribute('identity')?->id;

        // Built through newEntity rather than set(): the Translate behaviour wants
        // _translations marshalled into entities, and handing it a bare array
        // fails deep inside the save with nothing useful to show the operator.
        // Named in the language being worked in; the other locale is filled in
        // later on the product screen rather than guessed at here.
        $product = $products->newEntity([
            'base_price'      => $price,
            'is_active'       => true,
            'is_discontinued' => false,
            '_translations'   => [(string)\Cake\I18n\I18n::getLocale() => ['name' => $name]],
        ], ['accessibleFields' => ['*' => true]]);
        $product->set('created_by', $userId, ['guard' => false]);
        $product->set('modified_by', $userId, ['guard' => false]);

        if (!$products->save($product)) {
            return $this->_json(['error' => __('The product could not be created.')], 422);
        }

        $variant = $this->_newVariant($variants, (int)$product->id, $size, $price, $userId);
        if ($variant === null) {
            return $this->_json(['error' => __('The product was created but its variant was not.')], 422);
        }

        return $this->_json([
            'id'    => (int)$variant->id,
            'label' => $this->_variantLabel($name, $size),
        ]);
    }

    /**
     * Add a size to a product already on the order. A restock is usually several
     * sizes of one garment, so this is the common case rather than the exception.
     */
    public function quickAddVariant(): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $this->viewBuilder()->setClassName('Json');

        $data      = $this->request->getData();
        $productId = (int)($data['store_product_id'] ?? 0);
        $size      = trim((string)($data['size'] ?? ''));

        $product = $this->fetchTable('StoreProducts')->find('translations')
            ->where(['StoreProducts.id' => $productId])->first();
        if ($product === null) {
            return $this->_json(['error' => __('That product no longer exists.')], 422);
        }
        if ($size === '') {
            return $this->_json(['error' => __('Give the size a name.')], 422);
        }

        $variants = $this->fetchTable('StoreProductVariants');
        if ($variants->exists(['store_product_id' => $productId, 'size' => $size])) {
            return $this->_json(['error' => __('That size already exists for this product.')], 422);
        }

        $price   = $data['price'] !== '' && $data['price'] !== null
            ? (float)$data['price']
            : (float)$product->base_price;
        $variant = $this->_newVariant($variants, $productId, $size, $price,
            $this->request->getAttribute('identity')?->id);

        if ($variant === null) {
            return $this->_json(['error' => __('The size could not be added.')], 422);
        }

        return $this->_json([
            'id'    => (int)$variant->id,
            'label' => $this->_variantLabel((string)($product->name ?? ''), $size),
        ]);
    }

    private function _newVariant(
        \Cake\ORM\Table $variants,
        int $productId,
        string $size,
        float $price,
        ?string $userId
    ): ?\Cake\Datasource\EntityInterface {
        $variant = $variants->newEmptyEntity();
        $variant->set('store_product_id', $productId);
        $variant->set('size', $size !== '' ? $size : null);
        $variant->set('price', $price);
        // None on the shelf until a delivery is received.
        $variant->set('quantity', 0);
        $variant->set('created_by', $userId, ['guard' => false]);
        $variant->set('modified_by', $userId, ['guard' => false]);

        return $variants->save($variant) ? $variant : null;
    }

    private function _variantLabel(string $name, string $size): string
    {
        return $size !== '' ? $name . ' — ' . $size : $name;
    }

    private function _json(array $body, int $status = 200): \Cake\Http\Response
    {
        return $this->response
            ->withStatus($status)
            ->withType('application/json')
            ->withStringBody((string)json_encode($body));
    }
}
