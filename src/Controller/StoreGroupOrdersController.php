<?php
declare(strict_types=1);

namespace App\Controller;

use App\Lib\PaymentRefusedException;
use App\Service\Checkout\CardCheckouts;
use App\Service\Checkout\GroupOrderPurchase;
use App\Service\Checkout\StoreLines;
use App\Service\PendingCheckouts;
use App\Service\StripeService;
use Cake\Event\EventInterface;
use Cake\Log\Log;
use Cake\Routing\Router;

/**
 * Public group-order wizard. An authenticated user picks quantities of the
 * variants a group order offers (entitlement-filtered) and pays via Stripe;
 * a store_group_order_user_item is created per line (is_paid, pre-order — no
 * stock decrement). Reached from the storefront / a homepage jumbotron.
 */
class StoreGroupOrdersController extends AppController
{
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->Authorization->skipAuthorization();
        if (!$this->request->getAttribute('identity')) {
            $event->setResult(
                $this->redirect('/login?redirect=' . urlencode($this->request->getRequestTarget()))
            );
        }
    }

    public function order(string $id, int $step = 1): ?\Cake\Http\Response
    {
        $groupOrder = $this->_openGroupOrder($id);
        if ($groupOrder === null) {
            $this->Flash->error(__('This group order is closed or no longer available.'));
            return $this->redirect('/store');
        }

        $sKey = "StoreGroupOrder_{$id}";
        ['products' => $products, 'byVariant' => $byVariant] = $this->_loadOffered($groupOrder);
        if (empty($byVariant)) {
            $this->Flash->info(__('There is nothing available for you to order here.'));
            return $this->redirect('/store');
        }

        // Paid for without this browser coming back to say so: not to be paid for again.
        if ($this->_checkouts($id)->paid() !== []) {
            $this->request->getSession()->delete("{$sKey}.items");
        }

        // Step 1 — selection (reuses the registration product card → store_group[pid][vid]=qty)
        if ($step === 1) {
            if ($this->request->is('post')) {
                $selection = $this->_parseSelection((array)$this->request->getData('store_group'), $byVariant);
                if (empty($selection)) {
                    $this->Flash->error(__('Please choose a quantity for at least one item.'));
                } else {
                    $this->request->getSession()->write("{$sKey}.items", $selection);
                    return $this->redirect("/store/group-order/{$id}/2");
                }
            }
            $selection = $this->request->getSession()->read("{$sKey}.items") ?? [];
            $this->set(compact('groupOrder', 'products', 'selection', 'id'));
            $this->viewBuilder()->setTemplate('order');
            return null;
        }

        // Step 2 — payment
        $selection = $this->request->getSession()->read("{$sKey}.items") ?? [];
        [$lines, $subtotal] = $this->_lines($byVariant, $selection);
        if (empty($lines)) {
            return $this->redirect("/store/group-order/{$id}");
        }
        $this->set([
            'groupOrder'       => $groupOrder,
            'lines'            => $lines,
            'subtotal'         => $subtotal,
            'id'               => $id,
            'paymentIntentUrl' => Router::url("/store/group-order/{$id}/payment-intent"),
            'returnUrl'        => Router::url("/store/group-order/{$id}/payment-return", true),
        ]);
        $this->viewBuilder()->setTemplate('pay');
        return null;
    }

    public function paymentIntent(string $id): void
    {
        $this->request->allowMethod('post');
        $this->viewBuilder()->setClassName('Json');
        $this->viewBuilder()->setOption('serialize', ['client_secret', 'payment_intent_id', 'error']);
        $fail = fn($msg) => $this->set(['client_secret' => null, 'payment_intent_id' => null, 'error' => $msg]);

        $identity   = $this->request->getAttribute('identity');
        $groupOrder = $this->_openGroupOrder($id);
        if ($groupOrder === null) {
            $fail(__('This group order is closed.'));
            return;
        }
        $sKey      = "StoreGroupOrder_{$id}";
        $selection = $this->request->getSession()->read("{$sKey}.items") ?? [];
        ['byVariant' => $byVariant] = $this->_loadOffered($groupOrder);
        [$lines, $subtotal] = $this->_lines($byVariant, $selection);
        $cents = (int)round($subtotal * 100);
        if ($cents <= 0) {
            $fail(__('Nothing to pay.'));
            return;
        }

        try {
            $intent = (new CardCheckouts())->start(GroupOrderPurchase::KIND, $cents, [
                'user_id' => (string)$identity->get('id'),
                'foreign_key' => $id,
                'payload' => ['group' => $lines],
            ]);
            $this->_checkouts($id)->add($intent->id);
            $this->set(['client_secret' => $intent->client_secret, 'payment_intent_id' => $intent->id, 'error' => null]);
        } catch (\Throwable $e) {
            Log::error('[GroupOrder] paymentIntent error: ' . $e->getMessage(), ['exception' => $e]);
            $fail(__('Payment processing error. Please try again.'));
        }
    }

    public function paymentReturn(string $id): ?\Cake\Http\Response
    {
        $identity = $this->request->getAttribute('identity');
        $sKey     = "StoreGroupOrder_{$id}";
        $intentId = (string)$this->request->getQuery('payment_intent');
        $checkouts = new CardCheckouts();
        $checkout = $checkouts->find($intentId, GroupOrderPurchase::KIND, (string)$identity->get('id'));
        if ($checkout === null || $checkout->foreign_key !== $id) {
            $this->Flash->error(__('Could not confirm your payment. Please contact the club.'));
            return $this->redirect("/store/group-order/{$id}");
        }

        try {
            $checkouts->settle((new StripeService())->retrievePaymentIntent($intentId));
            if ($this->_checkouts($id)->paid() !== []) {
                $this->request->getSession()->delete("{$sKey}.items");
            }
        } catch (PaymentRefusedException $e) {
            $this->Flash->error($e->forTheMember());

            return $this->redirect(
                "/store/group-order/{$id}" . ($e->reason === PaymentRefusedException::UNFINISHED ? '/2' : ''),
            );
        } catch (\Throwable $e) {
            Log::error('[GroupOrder] paymentReturn error: ' . $e->getMessage(), ['exception' => $e]);
            // phpcs:ignore Generic.Files.LineLength.TooLong
            $this->Flash->error(__('Your payment could not be confirmed yet. If your card was charged, your order will be completed shortly. Please do not pay again.'));

            return $this->redirect('/store');
        }

        $this->Flash->success(__('Thank you! Your group order is confirmed.'));
        $this->set(['total' => StoreLines::total($checkout->payload['group'])]);
        $this->viewBuilder()->setTemplate('confirmation');
        return null;
    }

    // ── Helpers ──────────────────────────────────────────────────────────────────

    private function _checkouts(string $groupOrderId): PendingCheckouts
    {
        return new PendingCheckouts(
            $this->request->getSession(),
            "StoreGroupOrder_{$groupOrderId}.checkouts",
            GroupOrderPurchase::KIND,
        );
    }

    /**
     * Statuses that mean the collection is over, one way or another.
     *
     * These orders used to be created as id 1 -- the only status the database
     * had -- which the status codes since named `fulfilled`. An open collection
     * is `pending`; asking which ones are closed rather than which one is open
     * keeps this working whichever the club's workflow has moved it to.
     */
    private function _closedGroupOrderStatusIds(): array
    {
        $statuses = $this->fetchTable('StoreOrderStatuses');

        return array_values(array_filter(array_map(
            fn(string $code) => $statuses->idForCode($code),
            \App\Service\StoreStockService::CLOSED_CODES
        )));
    }

    /** Load an open group order (future deadline, open status) or null. */
    private function _openGroupOrder(string $id): ?\Cake\Datasource\EntityInterface
    {
        return $this->fetchTable('StoreGroupOrders')->find()
            ->where([
                'StoreGroupOrders.id' => $id,
                'StoreGroupOrders.deadline >' => new \Cake\I18n\DateTime(),
                'StoreGroupOrders.store_order_status_id NOT IN' => $this->_closedGroupOrderStatusIds(),
            ])
            ->first();
    }

    /**
     * Load the group order's offered items the current user is entitled to, in two
     * shapes: `products` (grouped StoreProduct + its offered variant entities, for
     * the shared product card) and `byVariant` (variant_id => price/min/name/size,
     * for validation + pricing).
     *
     * @return array{products: array<int, array{product:object, variants:array}>, byVariant: array<int, array>}
     */
    private function _loadOffered(\Cake\Datasource\EntityInterface $groupOrder): array
    {
        $productsTable = $this->fetchTable('StoreProducts');
        $audiences     = $productsTable->audiencesFor($this->request->getAttribute('identity'));

        $items = $this->fetchTable('StoreGroupOrderItems')->find()
            ->where(['StoreGroupOrderItems.store_group_order_id' => $groupOrder->id])
            ->contain(['StoreProductVariants' => fn($q) => $q->contain([
                'StoreProductPhotos',
                'StoreProducts' => fn($q2) => $q2->find('translations')->contain(['StoreProductEntitlements', 'StoreProductPhotos']),
            ])])
            ->all();

        $byProduct = [];
        $byVariant = [];
        foreach ($items as $item) {
            $variant = $item->store_product_variant ?? null;
            $product = $variant->store_product ?? null;
            if (!$variant || !$product || !$productsTable->canOrder($product, $audiences)) {
                continue;
            }
            $vid = (int)$variant->id;
            $byVariant[$vid] = [
                'min_quantity' => max(1, (int)($item->min_quantity ?? 1)),
                'price'        => (float)($variant->effective_price ?? 0),
                'name'         => (string)($product->name ?? ''),
                'size'         => $variant->variant_name,
            ];
            $pid = (int)$product->id;
            $byProduct[$pid] ??= ['product' => $product, 'variants' => []];
            $byProduct[$pid]['variants'][$vid] = $variant;
        }

        $products = [];
        foreach ($byProduct as $p) {
            $products[] = ['product' => $p['product'], 'variants' => array_values($p['variants'])];
        }

        return ['products' => $products, 'byVariant' => $byVariant];
    }

    /**
     * Parse the product card's store_group[productId][variantId] = qty into a
     * validated [variantId => qty] selection (zeros dropped, qty bumped to min).
     *
     * @param array<int, mixed> $grouped
     * @param array<int, array> $byVariant
     * @return array<int, int>
     */
    private function _parseSelection(array $grouped, array $byVariant): array
    {
        $selection = [];
        foreach ($grouped as $variants) {
            if (!is_array($variants)) {
                continue;
            }
            foreach ($variants as $vid => $qty) {
                $vid = (int)$vid;
                $qty = (int)$qty;
                if ($qty > 0 && isset($byVariant[$vid])) {
                    $selection[$vid] = max($qty, $byVariant[$vid]['min_quantity']);
                }
            }
        }

        return $selection;
    }

    /** Build priced lines from a [variantId => qty] selection over the byVariant map. */
    private function _lines(array $byVariant, array $selection): array
    {
        $lines = [];
        $subtotal = 0.0;
        foreach ($selection as $variantId => $qty) {
            $o = $byVariant[(int)$variantId] ?? null;
            $qty = (int)$qty;
            if (!$o || $qty <= 0) {
                continue;
            }
            $qty = max($qty, $o['min_quantity']);
            $lineTotal = $o['price'] * $qty;
            $lines[] = [
                'variant_id' => (int)$variantId,
                'qty'        => $qty,
                'unit_price' => $o['price'],
                'line_total' => $lineTotal,
                'name'       => $o['name'],
                'size'       => $o['size'],
            ];
            $subtotal += $lineTotal;
        }

        return [$lines, $subtotal];
    }
}
