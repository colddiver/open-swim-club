<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\Email\EmailDispatcher;
use App\Service\Email\EmailTokenBuilder;
use App\Service\PaymentLedgerService;
use App\Service\StripeService;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Log\Log;
use Cake\Routing\Router;
use Stripe\PaymentIntent;

/**
 * Public storefront — authenticated users browse in-stock products they are
 * entitled to, add them to a session cart, and check out via Stripe. Active
 * group orders are surfaced here too (their wizard lives in StoreGroupOrders).
 *
 * Login is required (enforced in beforeFilter); revenue is attributed to the
 * "store season" (current ?? current-registration) — see project memory.
 */
class StoreController extends AppController
{
    private const CART_KEY = 'Store.cart';        // [variantId => qty]
    private const CHECKOUT_KEY = 'Store.checkout'; // snapshot at payment-intent time

    private ?\App\Service\StoreStockService $_stockService = null;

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

    // ── Catalog ────────────────────────────────────────────────────────────────

    public function index(): void
    {
        $identity  = $this->request->getAttribute('identity');
        $products  = $this->fetchTable('StoreProducts');
        $audiences = $products->audiencesFor($identity);

        $items = $products->find('purchasable', audiences: $audiences)
            ->find('translations')
            ->contain([
                'StoreProductVariants' => fn($q) => $q->where(['StoreProductVariants.quantity >' => 0]),
                'StoreProductPhotos',
            ])
            ->orderBy(['StoreProducts.id' => 'DESC'])
            ->all();

        // On-hand is not for sale on its own: some of it is owed to people who
        // have already ordered. Drop what has nothing left to give.
        $available = $this->_availableStock($items);
        $items = $items->map(function ($product) use ($available) {
            $product->store_product_variants = array_values(array_filter(
                $product->store_product_variants ?? [],
                fn($v) => ($available[(int)$v->id] ?? 0) > 0
            ));

            return $product;
        })->filter(fn($product) => !empty($product->store_product_variants));

        $groupOrders = $this->fetchTable('StoreGroupOrders')->find()
            ->where([
                'StoreGroupOrders.deadline >' => new \Cake\I18n\DateTime(),
                'StoreGroupOrders.store_order_status_id NOT IN' => $this->_closedOrderStatusIds(),
            ])
            ->orderBy(['StoreGroupOrders.deadline' => 'ASC'])
            ->all();

        $this->set([
            'products'    => $items,
            'groupOrders' => $groupOrders,
            'cartCount'   => array_sum($this->_cart()),
        ]);
    }

    // ── Cart mutations (POST) ────────────────────────────────────────────────────

    public function addToCart(): \Cake\Http\Response
    {
        $this->request->allowMethod('post');
        $variantId = (int)$this->request->getData('variant_id');
        $qty       = max(1, (int)$this->request->getData('quantity', 1));

        $variant = $this->fetchTable('StoreProductVariants')->find()
            ->where(['StoreProductVariants.id' => $variantId])
            ->contain(['StoreProducts' => ['StoreProductEntitlements']])
            ->first();

        if (!$variant || !$this->_variantOrderable($variant)) {
            $this->Flash->error(__('That item is not available.'));
            return $this->redirect('/store');
        }

        $cart = $this->_cart();
        $cart[$variantId] = min(($cart[$variantId] ?? 0) + $qty, $this->_stock()->availableFor($variantId, (int)$variant->quantity));
        $this->_saveCart($cart);
        $this->Flash->success(__('Added to your cart.'));

        return $this->redirect($this->referer('/store'));
    }

    public function updateCart(): \Cake\Http\Response
    {
        $this->request->allowMethod('post');
        $qtys = (array)$this->request->getData('qty'); // [variantId => qty]
        $cart = [];
        foreach ($qtys as $variantId => $qty) {
            $qty = (int)$qty;
            if ($qty > 0) {
                $cart[(int)$variantId] = $qty;
            }
        }
        $this->_saveCart($cart);
        $this->Flash->success(__('Cart updated.'));

        return $this->redirect('/store/cart');
    }

    public function removeFromCart(): \Cake\Http\Response
    {
        $this->request->allowMethod('post');
        $cart = $this->_cart();
        unset($cart[(int)$this->request->getData('variant_id')]);
        $this->_saveCart($cart);

        return $this->redirect('/store/cart');
    }

    public function cart(): void
    {
        [$lines, $subtotal] = $this->_cartLines();
        $this->set(['lines' => $lines, 'subtotal' => $subtotal]);
    }

    // ── Checkout ────────────────────────────────────────────────────────────────

    public function checkout(): ?\Cake\Http\Response
    {
        [$lines, $subtotal, $issues] = $this->_cartLines();
        if (empty($lines)) {
            $this->Flash->info(__('Your cart is empty.'));
            return $this->redirect('/store');
        }
        if (!empty($issues)) {
            $this->Flash->error(implode(' ', $issues));
            return $this->redirect('/store/cart');
        }
        if ($this->_storeSeason() === null) {
            $this->Flash->error(__('The store is currently closed.'));
            return $this->redirect('/store');
        }

        $this->set([
            'lines'            => $lines,
            'subtotal'         => $subtotal,
            'paymentIntentUrl' => Router::url('/store/payment-intent'),
            'returnUrl'        => Router::url('/store/payment-return', true),
        ]);
        return null;
    }

    /**
     * AJAX: validate cart + stock, create the Stripe PaymentIntent, snapshot the
     * lines (so the charged amount matches the order we create on return).
     */
    public function paymentIntent(): void
    {
        $this->request->allowMethod('post');
        $this->viewBuilder()->setClassName('Json');
        $this->viewBuilder()->setOption('serialize', ['client_secret', 'payment_intent_id', 'error']);
        $fail = fn($msg) => $this->set(['client_secret' => null, 'payment_intent_id' => null, 'error' => $msg]);

        $identity = $this->request->getAttribute('identity');
        $season   = $this->_storeSeason();
        if ($season === null) {
            $fail(__('The store is currently closed.'));
            return;
        }

        [$lines, $subtotal, $issues] = $this->_cartLines();
        if (empty($lines)) {
            $fail(__('Your cart is empty.'));
            return;
        }
        if (!empty($issues)) {
            $fail(implode(' ', $issues));
            return;
        }
        $cents = (int)round($subtotal * 100);
        if ($cents <= 0) {
            $fail(__('Nothing to pay.'));
            return;
        }

        try {
            $stripe = new StripeService();
            $intent = $stripe->createPaymentIntent($cents, 'cad', [
                'kind'    => 'store_order',
                'user_id' => $identity->get('id'),
            ]);
            // Snapshot priced lines so payment-return creates exactly what was charged.
            $this->request->getSession()->write(self::CHECKOUT_KEY, [
                'intent_id' => $intent->id,
                'season_id' => $season->id,
                'lines'     => array_map(fn($l) => [
                    'variant_id' => $l['variant_id'],
                    'qty'        => $l['qty'],
                    'unit_price' => $l['unit_price'],
                ], $lines),
            ]);
            $this->set(['client_secret' => $intent->client_secret, 'payment_intent_id' => $intent->id, 'error' => null]);
        } catch (\Throwable $e) {
            Log::error('[Store] paymentIntent error: ' . $e->getMessage());
            $fail(__('Payment processing error. Please try again.'));
        }
    }

    public function paymentReturn(): ?\Cake\Http\Response
    {
        $identity = $this->request->getAttribute('identity');
        $checkout = $this->request->getSession()->read(self::CHECKOUT_KEY) ?? [];
        $intentId = $this->request->getQuery('payment_intent') ?? ($checkout['intent_id'] ?? '');

        if (empty($checkout['lines']) || !$intentId) {
            $this->Flash->error(__('Could not confirm your payment. Please contact the club.'));
            return $this->redirect('/store/cart');
        }

        try {
            $stripe = new StripeService();
            $intent = $stripe->retrievePaymentIntent((string)$intentId);
            if (!in_array($intent->status, ['succeeded', 'processing'], true)) {
                $this->Flash->error(__('Payment was not completed. Please try again.'));
                return $this->redirect('/store/checkout');
            }

            $order = $this->_createPaidOrder($checkout, $identity->get('id'));
            $this->_recordPayment($order, $intent, $stripe, $identity->get('id'));

            $this->request->getSession()->delete(self::CHECKOUT_KEY);
            $this->_saveCart([]);
        } catch (\Throwable $e) {
            Log::error('[Store] paymentReturn error: ' . $e->getMessage(), ['exception' => $e]);
            $this->Flash->error(__('An error occurred confirming your payment. Please contact the club.'));
            return $this->redirect('/store/cart');
        }

        $this->Flash->success(__('Thank you! Your order is confirmed.'));

        // Away from the return URL, so a reload shows the order rather than confirming it again
        // with the checkout already gone from the session.
        return $this->redirect(['action' => 'confirmation', $order->get('id')]);
    }

    /**
     * The thank-you page for one paid order, shown only to the member who placed it.
     */
    public function confirmation(string $id): ?Response
    {
        $order = $this->fetchTable('StoreOrders')->find()
            ->where([
                'StoreOrders.id'      => $id,
                'StoreOrders.user_id' => $this->request->getAttribute('identity')->get('id'),
            ])
            ->first();
        if ($order === null) {
            throw new NotFoundException();
        }

        $this->set(['order' => $order]);

        return null;
    }

    // ── Helpers ──────────────────────────────────────────────────────────────────

    /**
     * Create the paid StoreOrder + items and email the buyer.
     *
     * Stock does not move here. The club still has the goods until it hands them
     * over, and the order reserves them in the meantime -- see StoreStockService.
     */
    private function _createPaidOrder(array $checkout, string $userId): \Cake\Datasource\EntityInterface
    {
        $ordersTable   = $this->fetchTable('StoreOrders');
        $itemsTable    = $this->fetchTable('StoreOrderItems');
        $variantsTable = $this->fetchTable('StoreProductVariants');

        $order = $ordersTable->newEntity([
            'season_id'             => $checkout['season_id'],
            'user_id'               => $userId,
            'store_order_status_id' => $this->fetchTable('StoreOrderStatuses')->idForCode('paid'),
            'total'                 => 0,
        ]);
        $order->set('created_by', $userId, ['guard' => false]);
        $order->set('modified_by', $userId, ['guard' => false]);
        $ordersTable->saveOrFail($order);

        $total     = 0.0;
        $itemLines = [];
        foreach ($checkout['lines'] as $l) {
            $qty   = (int)$l['qty'];
            $price = (float)$l['unit_price'];
            $itemsTable->saveOrFail($itemsTable->newEntity([
                'store_order_id'           => $order->id,
                'store_product_variant_id' => $l['variant_id'],
                'quantity'                 => $qty,
                'unit_price'               => $price,
            ]));
            $total += $price * $qty;

            $variant = $variantsTable->get($l['variant_id'], contain: ['StoreProducts' => fn($q) => $q->find('translations')]);
            $itemLines[] = [
                'product'    => $variant->store_product?->name ?? '—',
                'variant'    => $variant->variant_name,
                'qty'        => $qty,
                'variant_id' => (int)$l['variant_id'],
            ];
        }
        $order->total = $total;
        $ordersTable->save($order);

        $this->_dispatchPurchaseEmail($order, $itemLines, $total);

        return $order;
    }

    /**
     * Book the charge that paid for this order, so the books, the store's costs and a refund can see it.
     *
     * Nothing did until now: an order bought here was marked paid and the money never reached
     * the ledger, so store sales were missing from every report and the admin's refund button
     * found "nothing left to refund". Stripe's fee comes from the charge's balance transaction,
     * which can take a few seconds to appear; a null is left for the webhook to fill in.
     */
    private function _recordPayment(
        EntityInterface $order,
        PaymentIntent $intent,
        StripeService $stripe,
        string $userId,
    ): void {
        $chargeId = StripeService::chargeIdOf($intent);
        $settlement = $stripe->feeForCharge($chargeId, 3);
        $amount = round($intent->amount / 100, 2);

        (new PaymentLedgerService())->record([
            'userId'                => $userId,
            'amount'                => $amount,
            'method'                => 'stripe',
            'items'                 => [
                ['model' => 'StoreOrders', 'foreign_key' => (string)$order->get('id'), 'amount' => $amount],
            ],
            'providerTransactionId' => $chargeId,
            'fee'                   => $settlement['fee'] ?? null,
            'rawMetadata'           => $settlement['raw'] ?? null,
            'actorId'               => $userId,
        ]);
    }

    private function _dispatchPurchaseEmail(\Cake\Datasource\EntityInterface $order, array $itemLines, float $total): void
    {
        $identity = $this->request->getAttribute('identity');
        try {
            (new EmailDispatcher())->dispatch('store_order.purchased', $order, [
                'subject' => [
                    'email'  => $identity->get('email'),
                    'name'   => $identity->get('first_name') ?? '',
                    'locale' => $identity->get('preferred_language'),
                ],
                'tokens' => [
                    'user.first_name' => (string)($identity->get('first_name') ?? ''),
                    'order.items'     => EmailTokenBuilder::itemsHtml($itemLines),
                    'order.total'     => \Cake\I18n\Number::currency($total),
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('[Store] purchase email dispatch failed: ' . $e->getMessage());
        }
    }

    /** Build detailed, re-validated cart lines from the session cart. */
    private function _cartLines(): array
    {
        $cart = $this->_cart();
        if (empty($cart)) {
            return [[], 0.0, []];
        }
        $variants = $this->fetchTable('StoreProductVariants')->find()
            ->where(['StoreProductVariants.id IN' => array_keys($cart)])
            ->contain([
                'StoreProductPhotos',
                'StoreProducts' => fn($q) => $q->find('translations')->contain(['StoreProductEntitlements', 'StoreProductPhotos']),
            ])
            ->all()->indexBy('id')->toArray();

        $lines = [];
        $subtotal = 0.0;
        $issues = [];
        foreach ($cart as $variantId => $qty) {
            $variant = $variants[$variantId] ?? null;
            if (!$variant || !$this->_variantOrderable($variant)) {
                $issues[] = __('An item in your cart is no longer available and was removed.');
                continue;
            }
            $qty       = (int)$qty;
            $available = $this->_stock()->availableFor((int)$variantId, (int)$variant->quantity);
            if ($qty > $available) {
                $issues[] = __('Only {0} of "{1}" remain in stock.', $available, $variant->store_product?->name ?? '');
                $qty = $available;
            }
            if ($qty <= 0) {
                continue;
            }
            $price = (float)($variant->effective_price ?? 0);
            $photo = $variant->store_product_photos[0]->file_path
                ?? $variant->store_product?->store_product_photos[0]->file_path
                ?? null;
            $lines[] = [
                'variant_id' => $variantId,
                'qty'        => $qty,
                'unit_price' => $price,
                'line_total' => $price * $qty,
                'name'       => $variant->store_product?->name ?? '',
                'size'       => (string)$variant->get('variant_name'),
                'photo'      => $photo,
            ];
            $subtotal += $price * $qty;
        }

        return [$lines, $subtotal, $issues];
    }

    /** A variant is orderable if its product is active, not discontinued, the
     *  variant is in stock, and the current user passes the product's entitlements. */
    private function _variantOrderable(\Cake\Datasource\EntityInterface $variant): bool
    {
        $product = $variant->store_product ?? null;
        if (!$product || !$product->is_active || $product->is_discontinued) {
            return false;
        }
        // What is on the shelf minus what is owed to earlier buyers.
        if ($this->_stock()->availableFor((int)$variant->id, (int)$variant->quantity) <= 0) {
            return false;
        }
        $products  = $this->fetchTable('StoreProducts');
        $audiences = $products->audiencesFor($this->request->getAttribute('identity'));

        return $products->canOrder($product, $audiences);
    }

    /** Store season for revenue attribution: current ?? current-registration. */
    private function _storeSeason(): ?\Cake\Datasource\EntityInterface
    {
        $seasons = $this->fetchTable('Seasons');

        return $seasons->find('currentSeason')->first()
            ?? $seasons->find('currentRegistrationSeason')->first();
    }

    /** Stock arithmetic, read once per request. */
    private function _stock(): \App\Service\StoreStockService
    {
        return $this->_stockService ??= new \App\Service\StoreStockService();
    }

    /**
     * Available quantities for every variant of these products.
     *
     * @param iterable<\Cake\Datasource\EntityInterface> $products
     * @return array<int, int>
     */
    private function _availableStock(iterable $products): array
    {
        $variants = [];
        foreach ($products as $product) {
            foreach ($product->store_product_variants ?? [] as $variant) {
                $variants[] = $variant;
            }
        }

        return $this->_stock()->availableForVariants($variants);
    }

    /** Order statuses that mean nobody is waiting on the order any more. */
    private function _closedOrderStatusIds(): array
    {
        $statuses = $this->fetchTable('StoreOrderStatuses');

        return array_values(array_filter(array_map(
            fn(string $code) => $statuses->idForCode($code),
            \App\Service\StoreStockService::CLOSED_CODES
        )));
    }

    /** @return array<int,int> */
    private function _cart(): array
    {
        return (array)($this->request->getSession()->read(self::CART_KEY) ?? []);
    }

    private function _saveCart(array $cart): void
    {
        $this->request->getSession()->write(self::CART_KEY, $cart);
    }
}
