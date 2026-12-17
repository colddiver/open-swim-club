<?php
declare(strict_types=1);

namespace App\Controller;

use App\Lib\PaymentRefusedException;
use App\Lib\SoldOutException;
use App\Service\Checkout\CardCheckouts;
use App\Service\Checkout\StorePurchase;
use App\Service\PendingCheckouts;
use App\Service\StoreStockService;
use App\Service\StripeService;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Log\Log;
use Cake\Routing\Router;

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
    private const CHECKOUTS_KEY = 'Store.checkouts'; // payments started, not heard of yet

    private ?StoreStockService $_stockService = null;

    /**
     * Which of the club's groups the visitor is in, for what they may order.
     *
     * @var array<string>|null
     */
    private ?array $_audiences = null;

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

        $available = $variant ? $this->_stock()->availableFor($variantId, (int)$variant->quantity) : 0;
        if (!$variant || !$this->_variantOrderable($variant, $available)) {
            $this->Flash->error(__('That item is not available.'));
            return $this->redirect('/store');
        }

        $cart = $this->_cart();
        $cart[$variantId] = min(($cart[$variantId] ?? 0) + $qty, $available);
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
            $intent = (new CardCheckouts())->start(StorePurchase::KIND, $cents, [
                'user_id' => (string)$identity->get('id'),
                'payload' => [
                    'season_id' => $season->id,
                    'regular' => array_map(fn($l) => array_diff_key($l, ['photo' => 0, 'line_total' => 0]), $lines),
                ],
            ]);
            $this->_checkouts()->add($intent->id);
            $this->set(['client_secret' => $intent->client_secret, 'payment_intent_id' => $intent->id, 'error' => null]);
        } catch (SoldOutException $e) {
            $fail($e->getMessage());
        } catch (\Throwable $e) {
            Log::error('[Store] paymentIntent error: ' . $e->getMessage(), ['exception' => $e]);
            $fail(__('Payment processing error. Please try again.'));
        }
    }

    public function paymentReturn(): ?\Cake\Http\Response
    {
        $identity = $this->request->getAttribute('identity');
        $intentId = (string)$this->request->getQuery('payment_intent');
        $checkouts = new CardCheckouts();
        if ($checkouts->find($intentId, StorePurchase::KIND, (string)$identity->get('id')) === null) {
            $this->Flash->error(__('Could not confirm your payment. Please contact the club.'));
            return $this->redirect('/store/cart');
        }

        try {
            $checkout = $checkouts->settle((new StripeService())->retrievePaymentIntent($intentId));
            $this->_cart(); // takes out what has just been paid for
        } catch (PaymentRefusedException $e) {
            $this->Flash->error($e->forTheMember());

            return $this->redirect(
                $e->reason === PaymentRefusedException::UNFINISHED ? '/store/checkout' : '/store/cart',
            );
        } catch (\Throwable $e) {
            Log::error('[Store] paymentReturn error: ' . $e->getMessage(), ['exception' => $e]);
            // The processor's own message delivers it when it comes, so nobody is told to pay again.
            // phpcs:ignore Generic.Files.LineLength.TooLong
            $this->Flash->error(__('Your payment could not be confirmed yet. If your card was charged, your order will be completed shortly. Please do not pay again.'));

            return $this->redirect('/store');
        }

        $this->Flash->success(__('Thank you! Your order is confirmed.'));

        // Away from the return URL, so a reload shows the order rather than confirming it again.
        return $this->redirect(['action' => 'confirmation', $checkout?->result_key]);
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

    private function _checkouts(): PendingCheckouts
    {
        return new PendingCheckouts($this->request->getSession(), self::CHECKOUTS_KEY, StorePurchase::KIND);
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

        $stock = $this->_stock()->availableForVariants($variants);
        $lines = [];
        $subtotal = 0.0;
        $issues = [];
        foreach ($cart as $variantId => $qty) {
            $variant = $variants[$variantId] ?? null;
            $available = $stock[(int)$variantId] ?? 0;
            if (!$variant || !$this->_variantOrderable($variant, $available)) {
                $issues[] = __('An item in your cart is no longer available and was removed.');
                continue;
            }
            $qty       = (int)$qty;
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
    private function _variantOrderable(EntityInterface $variant, int $available): bool
    {
        $product = $variant->store_product ?? null;
        if (!$product || !$product->is_active || $product->is_discontinued) {
            return false;
        }
        // What is on the shelf minus what is owed to earlier buyers.
        if ($available <= 0) {
            return false;
        }
        $products  = $this->fetchTable('StoreProducts');
        $audiences = $this->_audiences ??= $products->audiencesFor($this->request->getAttribute('identity'));

        return $products->canOrder($product, $audiences);
    }

    /** Store season for revenue attribution: current ?? current-registration. */
    private function _storeSeason(): ?\Cake\Datasource\EntityInterface
    {
        $seasons = $this->fetchTable('Seasons');

        return $seasons->find('currentSeason')->first()
            ?? $seasons->find('currentRegistrationSeason')->first();
    }

    /** Stock arithmetic. Each call reads the orders again, so ask it about all the variants at once. */
    private function _stock(): StoreStockService
    {
        return $this->_stockService ??= new StoreStockService(
            (string)$this->request->getAttribute('identity')?->get('id'),
        );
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

        return array_values(array_filter(array_map($statuses->idForCode(...), StoreStockService::CLOSED_CODES)));
    }

    /**
     * The cart, less what has been paid for since it was last looked at.
     *
     * @return array<int,int>
     */
    private function _cart(): array
    {
        $cart = (array)($this->request->getSession()->read(self::CART_KEY) ?? []);
        foreach ($this->_checkouts()->paid() as $checkout) {
            foreach ($checkout->payload['regular'] as $line) {
                $cart[$line['variant_id']] = ($cart[$line['variant_id']] ?? 0) - $line['qty'];
            }
            $cart = array_filter($cart, fn(int $quantity): bool => $quantity > 0);
            $this->_saveCart($cart);
        }

        return $cart;
    }

    private function _saveCart(array $cart): void
    {
        $this->request->getSession()->write(self::CART_KEY, $cart);
    }
}
