<?php
declare(strict_types=1);

namespace App\Controller\Admin\Store;

use App\Controller\AppController;
use App\Service\StoreStockService;
use Cake\Log\Log;
use Cake\Mailer\MailerAwareTrait;

/**
 * Store Manager — central dashboard for all store operations.
 *
 * Four tabs:
 *   active-orders      – regular + group orders not yet fulfilled/cancelled
 *   fulfilled-orders   – completed regular + group orders
 *   active-products    – on-sale products with inventory + sales metrics
 *   discontinued-products – discontinued products with sales metrics
 */
class ManagerController extends AppController
{
    use MailerAwareTrait;
    // Status IDs (from store_order_statuses): 1=Pending 2=Paid 3=Delivered 4=Fulfilled 5=Cancelled
    /**
     * These used to be hard-coded ids pointing at statuses this database never
     * had, so "active" matched every order ever placed and "fulfilled" matched
     * none. They are looked up by code now; see StoreOrderStatusesTable.
     */
    private function statusId(string $code): ?int
    {
        return $this->fetchTable('StoreOrderStatuses')->idForCode($code);
    }

    /** Statuses that mean the order is done with, one way or another. */
    private function closedStatusIds(): array
    {
        return array_values(array_filter([
            $this->statusId('fulfilled'),
            $this->statusId('cancelled'),
            $this->statusId('refunded'),
        ]));
    }

    public function index(): void
    {
        $storeOrders      = $this->fetchTable('StoreOrders');
        $groupOrders      = $this->fetchTable('StoreGroupOrders');
        $productsTable    = $this->fetchTable('StoreProducts');
        $variantsTable    = $this->fetchTable('StoreProductVariants');
        $orderItemsTable  = $this->fetchTable('StoreOrderItems');
        $groupItemsTable  = $this->fetchTable('StoreGroupOrderUserItems');

        // ── Active regular orders (not fulfilled / not cancelled) ──────────────
        $activeOrders = $storeOrders->find()
            ->contain([
                'Users',
                'Seasons',
                'StoreOrderStatuses',
                'MeetSwimmerRegistrations' => ['MeetSwimmers'],
                'StoreOrderItems' => ['StoreProductVariants' => ['StoreProducts' => fn($q) => $q->find('translations')]],
            ])
            ->where(['StoreOrders.store_order_status_id NOT IN' => $this->closedStatusIds()])
            ->orderBy(['StoreOrders.created' => 'DESC'])
            ->all()
            ->toList();

        // ── Active group orders (has at least one pending user item) ───────────
        $activeGroupOrders = $groupOrders->find()
            ->contain([
                'Meets',
                'Seasons' => fn($q) => $q->find('translations'),
                'StoreOrderStatuses',
                'StoreGroupOrderUserItems' => [
                    'StoreProductVariants' => ['StoreProducts' => fn($q) => $q->find('translations')],
                    'MeetSwimmerRegistrations' => ['MeetSwimmers'],
                    'Users',
                ],
            ])
            ->where(['StoreGroupOrders.store_order_status_id NOT IN' => $this->closedStatusIds()])
            ->orderBy(['StoreGroupOrders.created' => 'DESC'])
            ->all()
            ->toList();

        // Filter to only include active user items in each group order
        foreach ($activeGroupOrders as $go) {
            $go->store_group_order_user_items = array_filter(
                $go->store_group_order_user_items ?? [],
                fn($ui) => $ui->status === 'active' && !$ui->is_received
            );
        }
        // Drop group orders where all user items are already received/cancelled
        $activeGroupOrders = array_values(array_filter(
            $activeGroupOrders,
            fn($go) => !empty($go->store_group_order_user_items)
        ));

        // ── Fulfilled regular orders ───────────────────────────────────────────
        $fulfilledOrders = $storeOrders->find()
            ->contain([
                'Users',
                'Seasons',
                'StoreOrderStatuses',
                'MeetSwimmerRegistrations' => ['MeetSwimmers'],
                'StoreOrderItems' => ['StoreProductVariants' => ['StoreProducts' => fn($q) => $q->find('translations')]],
            ])
            ->where(['StoreOrders.store_order_status_id' => $this->statusId('fulfilled')])
            ->orderBy(['StoreOrders.modified' => 'DESC'])
            ->limit(200)
            ->all()
            ->toList();

        // ── Fulfilled group orders ─────────────────────────────────────────────
        $fulfilledGroupOrders = $groupOrders->find()
            ->contain([
                'Meets',
                'Seasons' => fn($q) => $q->find('translations'),
                'StoreOrderStatuses',
                'StoreGroupOrderUserItems' => [
                    'StoreProductVariants' => ['StoreProducts' => fn($q) => $q->find('translations')],
                    'MeetSwimmerRegistrations' => ['MeetSwimmers'],
                    'Users',
                ],
            ])
            ->where(['StoreGroupOrders.store_order_status_id' => $this->statusId('fulfilled')])
            ->orderBy(['StoreGroupOrders.modified' => 'DESC'])
            ->limit(200)
            ->all()
            ->toList();

        // ── Sales metrics: regular order items per variant ─────────────────────
        $regularSalesByVariant = $orderItemsTable->find()
            ->select(fn($q) => [
                'store_product_variant_id',
                'total_qty' => $q->func()->sum('StoreOrderItems.quantity', ['integer']),
            ])
            ->groupBy(['StoreOrderItems.store_product_variant_id'])
            ->all()
            ->indexBy('store_product_variant_id')
            ->toArray();

        // ── Sales metrics: group order user items per variant ──────────────────
        $groupSalesByVariant = $groupItemsTable->find()
            ->select(fn($q) => [
                'store_product_variant_id',
                'total_qty' => $q->func()->sum('StoreGroupOrderUserItems.quantity', ['integer']),
            ])
            ->where(['StoreGroupOrderUserItems.status !=' => 'cancelled'])
            ->groupBy(['StoreGroupOrderUserItems.store_product_variant_id'])
            ->all()
            ->indexBy('store_product_variant_id')
            ->toArray();

        // ── What is spoken for, and who is waiting for it ──────────────────────
        // Stock leaves on fulfilment, so between the sale and the hand-over the
        // goods are still on the shelf but owed to somebody. The club needs to
        // see whose they are -- and whether they have been paid for, since that
        // is what decides if they can be handed over.
        $stock        = new StoreStockService();
        $claims       = $stock->claimsByVariant();
        $reservedRows = $this->reservedStockRows($claims);

        // ── Product variant IDs → product ID map for aggregating per-product ──
        $allVariants = $variantsTable->find()
            ->select(['id', 'store_product_id', 'quantity'])
            ->all()
            ->toList();

        // Build per-product totals: [productId => ['sold','inventory','reserved','available']]
        $productMetrics = [];
        foreach ($allVariants as $v) {
            $pid = $v->store_product_id;
            if (!isset($productMetrics[$pid])) {
                $productMetrics[$pid] = ['sold' => 0, 'inventory' => 0, 'reserved' => 0, 'available' => 0];
            }
            $onHand   = (int)($v->quantity ?? 0);
            $reserved = (int)array_sum(array_column($claims[(int)$v->id] ?? [], 'quantity'));
            $productMetrics[$pid]['inventory'] += $onHand;
            $productMetrics[$pid]['reserved']  += $reserved;
            $productMetrics[$pid]['available'] += max(0, $onHand - $reserved);
            $productMetrics[$pid]['sold'] +=
                (int)($regularSalesByVariant[$v->id]->total_qty ?? 0)
                + (int)($groupSalesByVariant[$v->id]->total_qty ?? 0);
        }

        // ── Active products ────────────────────────────────────────────────────
        $activeProducts = $productsTable->find('translations')
            ->contain(['StoreProductVariants', 'StoreProductPhotos'])
            ->where([
                'StoreProducts.is_active'        => true,
                'StoreProducts.is_discontinued'  => false,
            ])
            ->orderBy(['StoreProducts.id' => 'ASC'])
            ->all()
            ->toList();

        // ── Discontinued products ──────────────────────────────────────────────
        $discontinuedProducts = $productsTable->find('translations')
            ->contain(['StoreProductVariants', 'StoreProductPhotos'])
            ->where(['StoreProducts.is_discontinued' => true])
            ->orderBy(['StoreProducts.id' => 'ASC'])
            ->all()
            ->toList();
        // The screens paint a row by what its status means, not by its id.
        $statusCodes = $this->fetchTable('StoreOrderStatuses')->codesById();
        $this->set(compact('statusCodes'));

        // Payment is the trigger for handing goods over, so the active list says
        // where each order's money stands -- including the orders whose money
        // rides on a registration rather than on the order itself.
        $activeById = [];
        foreach ($activeOrders as $order) {
            $activeById[(string)$order->id] = $order;
        }
        $paymentByOrder = $stock->paymentStateForOrders($activeById);

        $this->set(compact('reservedRows', 'paymentByOrder'));
        $this->set(compact(
            'activeOrders',
            'activeGroupOrders',
            'fulfilledOrders',
            'fulfilledGroupOrders',
            'activeProducts',
            'discontinuedProducts',
            'productMetrics'
        ));
    }

    /**
     * One row per variant that somebody is waiting on.
     *
     * @param array<int, list<array<string, mixed>>> $claims variant id => claims
     * @return list<array<string, mixed>>
     */
    private function reservedStockRows(array $claims): array
    {
        if (!$claims) {
            return [];
        }

        $variants = $this->fetchTable('StoreProductVariants')->find()
            ->contain(['StoreProducts' => fn($q) => $q->find('translations')])
            ->where(['StoreProductVariants.id IN' => array_keys($claims)])
            ->all()
            ->indexBy('id')
            ->toArray();

        $rows = [];
        foreach ($claims as $variantId => $variantClaims) {
            $variant  = $variants[$variantId] ?? null;
            $onHand   = (int)($variant->quantity ?? 0);
            $reserved = (int)array_sum(array_column($variantClaims, 'quantity'));
            $rows[] = [
                'variant_id' => (int)$variantId,
                'product'    => (string)($variant->store_product?->name ?? __('Unknown product')),
                'product_id' => (int)($variant->store_product_id ?? 0),
                'size'       => (string)$variant->get('variant_name'),
                'on_hand'    => $onHand,
                'reserved'   => $reserved,
                'available'  => max(0, $onHand - $reserved),
                'short'      => max(0, $reserved - $onHand),
                'claims'     => $variantClaims,
            ];
        }

        usort($rows, fn($a, $b) => [$b['short'], $a['product'], $a['size']] <=> [$a['short'], $b['product'], $b['size']]);

        return $rows;
    }

    /**
     * Toggle is_discontinued on a product (AJAX POST).
     * Also flips is_active: discontinuing forces is_active=false; restoring sets is_active=true.
     * Returns JSON {ok: true, is_discontinued: bool}
     */
    /**
     * How the store is doing.
     *
     * The store is not owned by a season -- it sells all year and restocks when
     * it runs out -- so this reports over a period the reader chooses, defaulting
     * to the season in progress because that is the question usually being asked.
     *
     * Sales come from the payment ledger; restocking comes from the expenses the
     * store owns. The per-product view is the one that changes decisions: it puts
     * each product's shelf price beside what its stock actually cost, so a price
     * that cannot cover the goods and the card fee is visible before someone
     * notices the bank balance.
     */
    public function finances(): void
    {
        $seasons = $this->fetchTable('Seasons');
        $chosen  = $this->request->getQuery('season');

        $season = null;
        if ($chosen === null) {
            $season = $seasons->find('currentSeason')->first();
        } elseif ($chosen !== 'all') {
            $season = $seasons->find()->where(['Seasons.id' => (int)$chosen])->first();
        }

        $from = $season?->start_date?->format('Y-m-d');
        $to   = $season?->end_date?->format('Y-m-d');

        $costing = new \App\Service\StoreCostingService();
        $totals  = $costing->periodTotals($from, $to);
        $landed  = $costing->latestLandedCostByVariant();

        // Every sellable variant against what its stock last cost. A variant the
        // club has never restocked here has no cost on record, and is listed as
        // unknown rather than assumed to be free.
        $variants = $this->fetchTable('StoreProductVariants')->find()
            ->contain(['StoreProducts' => fn($q) => $q->find('translations')])
            ->orderBy(['StoreProductVariants.store_product_id' => 'ASC'])
            ->all();

        $products = [];
        foreach ($variants as $variant) {
            $product = $variant->store_product ?? null;
            if ($product === null || !empty($product->is_discontinued)) {
                continue;
            }
            $price = (float)($variant->price ?? $product->base_price ?? 0);
            $cost  = $landed[$variant->id]['landed_unit'] ?? null;

            $products[] = [
                'variant' => $variant,
                'name'    => $product->name ?? __('Product'),
                'price'   => $price,
                'landed'  => $cost,
                'margin'  => $cost === null ? null : $costing->marginAt($price, $cost),
                'fee'     => $costing->estimatedProcessingFee($price),
            ];
        }

        // The lines behind the totals, so the report can list them the way the
        // season and meet screens list theirs.
        $expenseRows = $this->_storeLedgerRows('ClubExpenses', $from, $to);
        $revenueRows = $this->_storeLedgerRows('ClubRevenues', $from, $to);

        $restocks = $this->fetchTable('StorePurchaseOrders')->find()
            ->orderBy(['StorePurchaseOrders.ordered_on' => 'DESC'])
            ->limit(5)
            ->all();

        $seasonList = $seasons->find('list')->orderBy(['Seasons.start_date' => 'DESC'])->toArray();

        $this->set(compact('totals', 'products', 'restocks', 'season', 'seasonList', 'chosen'));
        $this->set(compact('expenseRows', 'revenueRows'));
        $this->set('title', __('Store Finances'));
    }

    /**
     * The store's own recorded expenses or revenues, over the chosen period.
     *
     * The store is not owned by a season -- it sells all year -- so its rows
     * name `Store` as their owner and are filtered by date, not by season.
     *
     * @return \Cake\Datasource\ResultSetInterface
     */
    private function _storeLedgerRows(string $table, ?string $from, ?string $to): iterable
    {
        $rows = $this->fetchTable($table);
        $type = $table === 'ClubExpenses' ? 'ClubExpenseTypes' : 'ClubRevenueTypes';

        $query = $rows->find('forOwner', model: 'Store')
            ->contain([$type])
            ->orderBy([$table . '.date' => 'DESC']);

        if ($from !== null && $to !== null) {
            $query->where([$table . '.date >=' => $from, $table . '.date <=' => $to]);
        }

        return $query->all();
    }

    public function toggleDiscontinued(int $id): \Cake\Http\Response
    {
        $this->request->allowMethod('post');
        $this->disableAutoRender();

        $productsTable = $this->fetchTable('StoreProducts');
        try {
            $product = $productsTable->get($id);
            $product->is_discontinued = !$product->is_discontinued;
            // Keep is_active consistent: discontinued products must be inactive;
            // restoring from discontinued makes the product active again.
            $product->is_active = !$product->is_discontinued;
            $productsTable->saveOrFail($product, ['validate' => false]);
            return $this->response
                ->withType('application/json')
                ->withStringBody(json_encode(['ok' => true, 'is_discontinued' => $product->is_discontinued]));
        } catch (\Throwable $e) {
            // Always log: the response body is a bare {ok:false}, so without this
            // a failure here leaves no trace anywhere to diagnose from.
            Log::error(sprintf(
                '[Store] toggleDiscontinued failed for product %d: %s (%s:%d)',
                $id,
                $e->getMessage(),
                $e->getFile(),
                $e->getLine()
            ));

            return $this->_jsonError(__('Could not update the product.'), 500);
        }
    }

    /**
     * Cancel (and refund if paid) a single group order user item (AJAX POST).
     * Returns JSON {ok: bool}.
     */
    public function cancelGroupItem(string $orderId, int $itemId): \Cake\Http\Response
    {
        $this->request->allowMethod('post');
        $this->disableAutoRender();

        $itemsTable = $this->fetchTable('StoreGroupOrderUserItems');
        $item = $itemsTable->find()
            ->contain([
                'StoreGroupOrders',
                'StoreProductVariants' => ['StoreProducts' => fn($q) => $q->find('translations')],
                'MeetSwimmerRegistrations' => ['MeetSwimmers'],
                'Users',
            ])
            ->where(['StoreGroupOrderUserItems.id' => $itemId, 'StoreGroupOrderUserItems.store_group_order_id' => $orderId])
            ->first();

        if (!$item) {
            return $this->_jsonError('Item not found');
        }
        if ($item->status !== 'active') {
            return $this->_jsonError('Item is already ' . $item->status);
        }
        if ($item->is_received) {
            return $this->_jsonError('Item has already been fulfilled and cannot be cancelled');
        }

        $notes  = trim($this->request->getData('notes') ?? '');
        $status = $item->is_paid ? 'refunded' : 'cancelled';

        // Issue Stripe refund before persisting anything
        if ($item->is_paid && $item->meet_swimmer_registration_id) {
            $amount = $this->_variantRefundAmount($item->store_product_variant, (int)$item->quantity);
            if ($amount > 0) {
                // Booked against the group order, which is what the original
                // charge's payment_item named.
                $refundId = $this->_issueStripeRefundForRegistration(
                    $item->meet_swimmer_registration_id,
                    $amount,
                    [[
                        'model'       => 'StoreGroupOrders',
                        'foreign_key' => (string)$item->store_group_order_id,
                        'amount'      => $amount,
                    ]],
                    __('your group order'),
                    $this->_refundMethodChoice(),
                );
                if ($refundId === null) {
                    return $this->_jsonError('Stripe refund could not be issued. Check logs. Item not cancelled.');
                }
            }
        }

        $item->status            = $status;
        $item->status_changed_at = new \DateTime();
        $item->status_notes      = $notes ?: null;
        if (!$itemsTable->save($item)) {
            // A Stripe refund may already have been issued above, so a silent
            // failure here would leave the buyer refunded with the item still
            // active. Log loudly and tell the operator rather than reporting ok.
            Log::error(sprintf(
                '[Store] cancelGroupItem could not save item %d (order %s) after a %s: %s',
                $itemId,
                $orderId,
                $status,
                json_encode($item->getErrors())
            ));

            return $this->_jsonError(
                __('The item could not be updated. If a refund was issued it may need reconciling — check the logs.'),
                500
            );
        }

        $this->_sendGroupItemNotification($status, $item, $notes);

        return $this->response->withType('application/json')
            ->withStringBody(json_encode(['ok' => true, 'status' => $status]));
    }

    /**
     * Mark a single group order user item as received/fulfilled (AJAX POST).
     * Returns JSON {ok: bool}.
     */
    public function fulfillGroupItem(string $orderId, int $itemId): \Cake\Http\Response
    {
        $this->request->allowMethod('post');
        $this->disableAutoRender();

        $itemsTable = $this->fetchTable('StoreGroupOrderUserItems');
        $item = $itemsTable->find()
            ->contain([
                'StoreGroupOrders' => ['Meets' => fn($q) => $q->find('translations')],
                'StoreProductVariants' => ['StoreProducts' => fn($q) => $q->find('translations')],
                'MeetSwimmerRegistrations' => ['MeetSwimmers'],
                'Users',
            ])
            ->where(['StoreGroupOrderUserItems.id' => $itemId, 'StoreGroupOrderUserItems.store_group_order_id' => $orderId])
            ->first();

        if (!$item) {
            return $this->_jsonError('Item not found');
        }
        if ($item->status !== 'active') {
            return $this->_jsonError('Item is not active');
        }
        if ($item->is_received) {
            return $this->_jsonError('Item has already been handed over');
        }

        $item->is_received = true;
        $item->received_at = new \DateTime();
        if (!$itemsTable->save($item)) {
            Log::error(sprintf(
                '[Store] fulfillGroupItem could not save item %d (order %s): %s',
                $itemId,
                $orderId,
                json_encode($item->getErrors())
            ));

            return $this->_jsonError(__('The item could not be marked as fulfilled.'), 500);
        }

        // The member has their item now, so it comes off the shelf rather than
        // staying reserved for them.
        (new \App\Service\StoreStockService())->recordSale(
            [(int)$item->store_product_variant_id => (int)$item->quantity],
            $this->request->getAttribute('identity')?->id
        );

        $this->_sendGroupItemNotification('fulfilled', $item);

        return $this->response->withType('application/json')
            ->withStringBody(json_encode(['ok' => true]));
    }

    /**
     * Cancel a regular store order — sets status to Cancelled and emails the buyer (POST, redirects).
     */
    public function cancelOrder(string $orderId): \Cake\Http\Response
    {
        $this->request->allowMethod('post');

        $ordersTable = $this->fetchTable('StoreOrders');
        $order = $ordersTable->find()
            ->contain(['Users', 'StoreOrderItems' => ['StoreProductVariants' => ['StoreProducts' => fn($q) => $q->find('translations')]]])
            ->where(['StoreOrders.id' => $orderId])
            ->firstOrFail();

        if ($order->store_order_status_id === $this->statusId('cancelled')) {
            $this->Flash->warning(__('This order is already cancelled.'));
            return $this->redirect(['action' => 'index']);
        }

        $notes = trim($this->request->getData('notes') ?? '');
        // A cancelled order releases its reservation by itself. Only one that had
        // already been handed over has anything to put back on the shelf.
        $wasFulfilled = $order->store_order_status_id === $this->statusId('fulfilled');
        $order->store_order_status_id = $this->statusId('cancelled');
        if (!$ordersTable->save($order)) {
            Log::error(sprintf(
                '[Store] cancelOrder could not save order %s: %s',
                $orderId,
                json_encode($order->getErrors())
            ));
            $this->Flash->error(__('The order could not be cancelled. Nothing was changed and no notification was sent.'));

            return $this->redirect(['action' => 'index']);
        }

        $stock = new \App\Service\StoreStockService();
        if ($wasFulfilled) {
            // Already handed over, so the goods come back to the shelf.
            $stock->returnToStock(
                $this->_receivedLines($order),
                $this->request->getAttribute('identity')?->id
            );
        }
        // Whatever was still owed is written off either way.
        $stock->releaseOutstanding($order);

        // Email the buyer
        $user = $order->user;
        if ($user && !empty($user->email)) {
            $itemLines = array_map(fn($oi) => [
                'product'    => $oi->store_product_variant?->store_product?->name ?? '—',
                'variant'    => $oi->store_product_variant->variant_name ?? '',
                'qty'        => (int)$oi->quantity,
                'variant_id' => (int)$oi->store_product_variant_id,
            ], $order->store_order_items ?? []);
            $this->_dispatchStoreTrigger('store_order.cancelled', $order, $user->email,
                $user->first_name ?? '', $user->preferred_language ?? null, '', $itemLines, $notes);
        }

        $this->Flash->success(__('Order cancelled. A notification has been sent to the buyer.'));
        return $this->redirect(['action' => 'index']);
    }

    /**
     * Mark a regular store order as Fulfilled and email the buyer (POST, redirects).
     */
    public function fulfillOrder(string $orderId): \Cake\Http\Response
    {
        $this->request->allowMethod('post');

        $ordersTable = $this->fetchTable('StoreOrders');
        $order = $ordersTable->find()
            ->contain(['Users', 'StoreOrderItems' => ['StoreProductVariants' => ['StoreProducts' => fn($q) => $q->find('translations')]]])
            ->where(['StoreOrders.id' => $orderId])
            ->firstOrFail();

        if ($order->store_order_status_id === $this->statusId('fulfilled')) {
            $this->Flash->warning(__('This order is already fulfilled.'));
            return $this->redirect(['action' => 'index']);
        }

        $wasFulfilled = $order->store_order_status_id === $this->statusId('fulfilled');
        $order->store_order_status_id = $this->statusId('fulfilled');
        if (!$ordersTable->save($order)) {
            Log::error(sprintf(
                '[Store] fulfillOrder could not save order %s: %s',
                $orderId,
                json_encode($order->getErrors())
            ));
            $this->Flash->error(__('The order could not be marked as fulfilled. Nothing was changed and no notification was sent.'));

            return $this->redirect(['action' => 'index']);
        }

        // Handing the goods over is what takes them off the shelf; until now the
        // order only reserved them.
        if (!$wasFulfilled) {
            (new \App\Service\StoreStockService())
                ->handOver($order, $this->request->getAttribute('identity')?->id);
        }

        // Email the buyer
        $user = $order->user;
        if ($user && !empty($user->email)) {
            $itemLines = array_map(fn($oi) => [
                'product'    => $oi->store_product_variant?->store_product?->name ?? '—',
                'variant'    => $oi->store_product_variant->variant_name ?? '',
                'qty'        => (int)$oi->quantity,
                'variant_id' => (int)$oi->store_product_variant_id,
            ], $order->store_order_items ?? []);
            $this->_dispatchStoreTrigger('store_order.fulfilled', $order, $user->email,
                $user->first_name ?? '', $user->preferred_language ?? null, '', $itemLines);
        }

        $this->Flash->success(__('Order marked as fulfilled. A notification has been sent to the buyer.'));
        return $this->redirect(['action' => 'index']);
    }

    // ── Private helpers ────────────────────────────────────────────────────────

    /**
     * What a buyer actually received, by variant -- what a cancellation has to
     * put back on the shelf.
     *
     * @return array<int, int>
     */
    private function _receivedLines(\Cake\Datasource\EntityInterface $order): array
    {
        $lines = [];
        foreach ($order->get('store_order_items') ?? [] as $item) {
            $qty = (int)$item->quantity_received;
            if ($qty > 0) {
                $lines[(int)$item->store_product_variant_id] =
                    ($lines[(int)$item->store_product_variant_id] ?? 0) + $qty;
            }
        }

        return $lines;
    }

    /**
     * Send a store notification email for a group order user item.
     *
     * Purchaser resolution priority:
     *   1. meet_swimmer (via meet_swimmer_registration) — for meet-based orders
     *   2. user (via user_id) — for site-user group orders
     * Silently skips if no email address is available.
     *
     * @param string $type   'cancelled' | 'refunded' | 'fulfilled'
     * @param object $item   StoreGroupOrderUserItem with variant/product, registration/swimmer, and user loaded
     * @param string $notes  Admin notes (optional)
     */
    private function _sendGroupItemNotification(string $type, object $item, string $notes = ''): void
    {
        // Resolve purchaser — prefer meet_swimmer, fall back to site user
        $swimmer   = $item->meet_swimmer_registration?->meet_swimmer ?? null;
        $user      = $item->user ?? null;
        $toEmail   = $swimmer?->email ?? $user?->email ?? null;
        $firstName = $swimmer?->first_name ?? $user?->first_name ?? '';

        if (empty($toEmail)) {
            return;
        }

        $meet    = $item->store_group_order?->meet ?? null;
        $context = $meet?->name ?? '';

        $variant   = $item->store_product_variant ?? null;
        $product   = $variant?->store_product ?? null;
        $itemLines = [[
            'product'    => $product?->name ?? '—',
            'variant'    => $variant->variant_name ?? '',
            'qty'        => (int)($item->quantity ?? 1),
            'variant_id' => (int)$item->store_product_variant_id,
        ]];

        $this->_dispatchStoreTrigger('store_order.' . $type, $item, $toEmail, $firstName,
            $user?->preferred_language ?? null, $context, $itemLines, $notes);
    }

    /**
     * Fire a configurable store/group email trigger. The buyer + their specific
     * items are passed via context since they aren't derivable from a generic
     * entity (the store_order.* token builder is context-driven).
     */
    private function _dispatchStoreTrigger(
        string $event, \Cake\Datasource\EntityInterface $entity,
        ?string $email, string $firstName, ?string $locale,
        string $contextName, array $itemLines, string $notes = ''
    ): void {
        if (empty($email)) {
            return;
        }
        try {
            (new \App\Service\Email\EmailDispatcher())->dispatch($event, $entity, [
                'subject' => ['email' => $email, 'name' => $firstName ?: $email, 'locale' => $locale],
                'tokens'  => [
                    'user.first_name' => $firstName,
                    'context.name'    => $contextName !== '' ? ' for ' . $contextName : '',
                    'order.items'     => \App\Service\Email\EmailTokenBuilder::itemsHtml($itemLines),
                    'order.notes'     => $notes !== '' ? '<p style="color:#6c757d"><em>' . h($notes) . '</em></p>' : '',
                ],
            ]);
        } catch (\Throwable $e) {
            Log::warning('[Store] trigger dispatch failed for ' . $event . ': ' . $e->getMessage());
        }
    }

    /** Helper: return a JSON error response. */
    private function _jsonError(string $message, int $status = 400): \Cake\Http\Response
    {
        return $this->response
            ->withStatus($status)
            ->withType('application/json')
            ->withStringBody(json_encode(['ok' => false, 'error' => $message]));
    }
}
