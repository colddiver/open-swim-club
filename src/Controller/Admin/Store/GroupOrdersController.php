<?php
declare(strict_types=1);

namespace App\Controller\Admin\Store;

use App\Controller\AppController;
use App\Model\Table\StoreGroupOrdersTable;
use App\Service\Cms\VisualBlocks;
use Cake\Core\Configure;
use Cake\Routing\Router;
use IntlDateFormatter;

class GroupOrdersController extends AppController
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
    protected StoreGroupOrdersTable $StoreGroupOrders;

    public function initialize(): void
    {
        parent::initialize();
        $this->StoreGroupOrders = $this->fetchTable('StoreGroupOrders');
    }

    public function index(): void
    {
        $query = $this->StoreGroupOrders->find()
            ->contain(['Meets', 'StoreOrderStatuses'])
            ->orderBy(['StoreGroupOrders.created' => 'DESC']);

        $storeGroupOrders = $this->paginate($query);
        $this->set(compact('storeGroupOrders'));
    }

    public function view($id = null): void
    {
        $storeGroupOrder = $this->StoreGroupOrders->get($id, contain: [
            'Seasons',
            'Meets',
            'StoreOrderStatuses',
            'StoreGroupOrderItems' => [
                'StoreProductVariants' => ['StoreProducts'],
            ],
            'StoreGroupOrderUserItems' => [
                'StoreProductVariants' => ['StoreProducts'],
                'MeetSwimmerRegistrations' => ['MeetSwimmers'],
                'Users',
            ],
            // Restocks raised from this group order, so nobody orders twice.
            'StorePurchaseOrders' => ['StorePurchaseOrderItems'],
        ]);

        // Aggregate totals per variant for the "items to order" card, plus the
        // overall order value and paid count for the summary.
        $variantTotals = [];
        $orderTotal    = 0.0;
        $paidCount     = 0;
        foreach ($storeGroupOrder->store_group_order_user_items as $ui) {
            $price     = (float)($ui->store_product_variant?->effective_price ?? 0);
            $lineTotal = $price * (int)$ui->quantity;
            $orderTotal += $lineTotal;
            if ($ui->is_paid) {
                $paidCount++;
            }
            $vid = $ui->store_product_variant_id;
            if (!isset($variantTotals[$vid])) {
                $variantTotals[$vid] = [
                    'variant'    => $ui->store_product_variant,
                    'product'    => $ui->store_product_variant?->store_product,
                    'quantity'   => 0,
                    // Split out, because what the club orders from its supplier
                    // follows the money rather than the wish list.
                    'paid'       => 0,
                    'unpaid'     => 0,
                    'unit_price' => $price,
                    'subtotal'   => 0.0,
                ];
            }
            $variantTotals[$vid]['quantity'] += $ui->quantity;
            $variantTotals[$vid][$ui->is_paid ? 'paid' : 'unpaid'] += $ui->quantity;
            $variantTotals[$vid]['subtotal'] += $lineTotal;
        }
        usort($variantTotals, fn($a, $b) => ($a['product']?->name ?? '') <=> ($b['product']?->name ?? ''));

        // Only statuses that apply to group orders — "Delivered" is for
        // individual orders and must not appear in the group-order dropdown.
        $storeOrderStatuses = $this->StoreGroupOrders->StoreOrderStatuses
            ->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->where(['StoreOrderStatuses.applies_to_group_orders' => true])
            ->orderBy(['StoreOrderStatuses.display_order' => 'ASC'])
            ->toArray();

        // Distribution progress: how many members have collected their item.
        $userItems      = $storeGroupOrder->store_group_order_user_items;
        $totalUserItems = count($userItems);
        $receivedCount  = count(array_filter($userItems, fn($ui) => $ui->is_received));

        $this->set(compact(
            'storeGroupOrder',
            'variantTotals',
            'storeOrderStatuses',
            'totalUserItems',
            'receivedCount',
            'paidCount',
            'orderTotal'
        ));
    }

    public function add(): ?\Cake\Http\Response
    {
        $storeGroupOrder = $this->StoreGroupOrders->newEmptyEntity();
        if ($this->request->is('post')) {
            $storeGroupOrder = $this->StoreGroupOrders->patchEntity(
                $storeGroupOrder,
                $this->request->getData()
            );
            // A standalone group order (no meet/season chosen) still attributes its
            // revenue to a season — default to the current/registration season.
            if (empty($storeGroupOrder->season_id) && empty($storeGroupOrder->meet_id)) {
                $storeGroupOrder->season_id = $this->_storeSeasonId();
            }
            if ($this->StoreGroupOrders->save($storeGroupOrder)) {
                $this->_syncOfferedProducts((string)$storeGroupOrder->id, (array)$this->request->getData('group_product_ids'));
                $this->Flash->success(__('Group order created.'));
                return $this->redirect(['action' => 'view', $storeGroupOrder->id]);
            }
            $this->Flash->error(__('Could not save. Please check the form.'));
        }
        [$seasons, $meets, $storeOrderStatuses] = $this->_formLists();
        [$products, $selectedProductIds] = $this->_productOptions($storeGroupOrder);
        $this->set(compact('storeGroupOrder', 'seasons', 'meets', 'storeOrderStatuses', 'products', 'selectedProductIds'));
        return null;
    }

    public function edit($id = null): ?\Cake\Http\Response
    {
        $storeGroupOrder = $this->StoreGroupOrders->get($id);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $storeGroupOrder = $this->StoreGroupOrders->patchEntity(
                $storeGroupOrder,
                $this->request->getData()
            );
            if ($this->StoreGroupOrders->save($storeGroupOrder)) {
                $this->_syncOfferedProducts((string)$id, (array)$this->request->getData('group_product_ids'));
                $this->Flash->success(__('Group order saved.'));
                return $this->redirect(['action' => 'view', $id]);
            }
            $this->Flash->error(__('Could not save. Please check the form.'));
        }
        [$seasons, $meets, $storeOrderStatuses] = $this->_formLists();
        [$products, $selectedProductIds] = $this->_productOptions($storeGroupOrder);
        $this->set(compact('storeGroupOrder', 'seasons', 'meets', 'storeOrderStatuses', 'products', 'selectedProductIds'));
        return null;
    }

    /** Current/registration season id, for revenue attribution of standalone group orders. */
    private function _storeSeasonId(): ?int
    {
        $seasons = $this->fetchTable('Seasons');
        $season  = $seasons->find('currentSeason')->first() ?? $seasons->find('currentRegistrationSeason')->first();

        return $season?->id;
    }

    /**
     * @return array{0: array<int,string>, 1: array<int,int>} [products id=>name, selected product ids]
     */
    private function _productOptions(\Cake\Datasource\EntityInterface $groupOrder): array
    {
        $products = $this->fetchTable('StoreProducts')->find('translations')
            ->where(['StoreProducts.is_active' => true, 'StoreProducts.is_discontinued' => false])
            ->orderBy(['StoreProducts.id' => 'DESC'])
            ->all()
            ->combine('id', 'name')->toArray();

        $selected = [];
        if (!$groupOrder->isNew()) {
            $items = $this->fetchTable('StoreGroupOrderItems')->find()
                ->where(['store_group_order_id' => $groupOrder->id])
                ->contain(['StoreProductVariants'])
                ->all();
            $selected = array_values(array_unique(array_filter(
                array_map(fn($it) => $it->store_product_variant?->store_product_id, $items->toList())
            )));
        }

        return [$products, $selected];
    }

    /**
     * Offer all variants of the chosen products (store_group_order_items), adding
     * newly-selected variants and removing de-selected ones that nobody ordered.
     *
     * @param array<int, mixed> $productIds
     */
    private function _syncOfferedProducts(string $groupOrderId, array $productIds): void
    {
        $variantsTable  = $this->fetchTable('StoreProductVariants');
        $itemsTable     = $this->fetchTable('StoreGroupOrderItems');
        $userItemsTable = $this->fetchTable('StoreGroupOrderUserItems');

        $productIds = array_filter(array_map('intval', $productIds));
        $desired = [];
        foreach ($productIds as $pid) {
            foreach ($variantsTable->find()->where(['store_product_id' => $pid])->all() as $v) {
                $desired[(int)$v->id] = true;
            }
        }

        $current = [];
        foreach ($itemsTable->find()->where(['store_group_order_id' => $groupOrderId])->all() as $it) {
            $current[(int)$it->store_product_variant_id] = $it;
        }

        foreach (array_keys($desired) as $vid) {
            if (!isset($current[$vid])) {
                $itemsTable->save($itemsTable->newEntity([
                    'store_group_order_id'     => $groupOrderId,
                    'store_product_variant_id' => $vid,
                ]));
            }
        }

        foreach ($current as $vid => $itemEntity) {
            if (isset($desired[$vid])) {
                continue;
            }
            $ordered = $userItemsTable->find()->where([
                'store_group_order_id'     => $groupOrderId,
                'store_product_variant_id' => $vid,
            ])->count() > 0;
            if (!$ordered) {
                $itemsTable->delete($itemEntity);
            }
        }
    }

    public function delete($id = null): \Cake\Http\Response
    {
        $this->request->allowMethod(['post', 'delete']);
        $storeGroupOrder = $this->StoreGroupOrders->get($id);
        if ($this->StoreGroupOrders->delete($storeGroupOrder)) {
            $this->Flash->success(__('Group order deleted.'));
        } else {
            $this->Flash->error(__('Could not delete. Please try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }

    /**
     * POST /admin/store/group-orders/update-status/{id}
     * Quick-update the order status from the view page.
     */
    public function updateStatus($id = null): \Cake\Http\Response
    {
        $this->request->allowMethod('post');
        $storeGroupOrder = $this->StoreGroupOrders->get($id);
        $statusId = (int)$this->request->getData('store_order_status_id');
        if ($statusId) {
            $storeGroupOrder->store_order_status_id = $statusId;
            if ($this->StoreGroupOrders->save($storeGroupOrder)) {
                $this->Flash->success(__('Status updated.'));
            } else {
                $this->Flash->error(__('Could not update status.'));
            }
        }
        return $this->redirect(['action' => 'view', $id]);
    }

    /**
     * POST /admin/store/group-orders/toggle-received/{groupOrderId}/{userItemId}
     * Toggle the is_received flag for one swimmer's item.
     */
    public function toggleReceived($groupOrderId = null, $userItemId = null): \Cake\Http\Response
    {
        $this->request->allowMethod('post');
        $userItemsTable = $this->fetchTable('StoreGroupOrderUserItems');
        $item = $userItemsTable->get($userItemId);

        $item->is_received = !$item->is_received;
        $item->received_at = $item->is_received ? new \DateTime() : null;
        $userItemsTable->save($item);

        return $this->redirect(['action' => 'view', $groupOrderId]);
    }

    /**
     * POST /admin/store/group-orders/mark-all-received/{id}
     * Mark every not-yet-collected item in the order as picked up.
     */
    public function markAllReceived($id = null): \Cake\Http\Response
    {
        $this->request->allowMethod('post');
        $userItemsTable = $this->fetchTable('StoreGroupOrderUserItems');
        $items = $userItemsTable->find()
            ->where(['store_group_order_id' => $id, 'is_received' => false])
            ->all();

        $now = new \DateTime();
        $n = 0;
        foreach ($items as $item) {
            $item->is_received = true;
            $item->received_at = $now;
            if ($userItemsTable->save($item)) {
                $n++;
            }
        }

        if ($n > 0) {
            $this->Flash->success(__n('Marked {0} item as picked up.', 'Marked {0} items as picked up.', $n, $n));
        } else {
            $this->Flash->info(__('Nothing to update — all items are already picked up.'));
        }

        return $this->redirect(['action' => 'view', $id]);
    }

    /**
     * POST /admin/store/group-orders/notify-pickup/{id}
     * Email every member with an outstanding (not-yet-collected) item that
     * their order has arrived and is ready to pick up.
     */
    public function notifyPickup($id = null): \Cake\Http\Response
    {
        $this->request->allowMethod('post');
        $order   = $this->_loadOrderWithMembers($id);
        $context = (string)($order->season?->name ?? $order->meet?->name ?? '');
        $members = $this->_membersWithItems($order, onlyOutstanding: true);

        $sent = 0;
        foreach ($members as $m) {
            if (empty($m['email'])) {
                continue;
            }
            // Send the pickup-ready notice via the configurable email trigger.
            try {
                (new \App\Service\Email\EmailDispatcher())->dispatch('group_order.pickup_ready', $order, [
                    'subject' => ['email' => $m['email'], 'name' => $m['firstName'] ?: $m['name'], 'locale' => null],
                    'tokens'  => [
                        'user.first_name' => (string)($m['firstName'] ?? ''),
                        'context.name'    => $context !== '' ? ' for ' . $context : '',
                        'order.items'     => \App\Service\Email\EmailTokenBuilder::itemsHtml($m['items']),
                    ],
                ]);
                $sent++;
            } catch (\Throwable $e) {
                \Cake\Log\Log::error('[GroupOrder] pickup trigger dispatch failed: ' . $e->getMessage());
            }
        }

        if ($sent > 0) {
            $this->Flash->success(__n('Notified {0} member that their order is ready.', 'Notified {0} members that their order is ready.', $sent, $sent));
        } else {
            $this->Flash->info(__('No members to notify — everyone has picked up, or no email is on file.'));
        }

        return $this->redirect(['action' => 'view', $id]);
    }

    /**
     * GET /admin/store/group-orders/pickup-checklist/{id}
     * Printable PDF checklist of who ordered what, for handing out gear.
     */
    public function pickupChecklist($id = null): void
    {
        $order   = $this->_loadOrderWithMembers($id);
        $context = (string)($order->season?->name ?? $order->meet?->name ?? '');
        $members = $this->_membersWithItems($order, onlyOutstanding: false);

        $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $context !== '' ? $context : 'group-order');
        $filename = 'pickup-checklist-' . $safeName . '-' . date('Ymd') . '.pdf';

        $this->viewBuilder()
            ->setClassName('CakePdf.Pdf')
            ->setLayout('default')
            ->setOption('pdfConfig', [
                'download' => true,
                'filename' => $filename,
                'engine'   => [
                    'className' => 'CakePdf.DomPdf',
                    'options'   => [
                        'isPhpEnabled'            => false,
                        'isRemoteEnabled'         => false,
                        'defaultPaperSize'        => 'letter',
                        'defaultPaperOrientation' => 'portrait',
                        'dpi'                     => 150,
                    ],
                ],
            ]);

        $this->set(compact('order', 'context', 'members'));
        $this->set('title', __('Pickup Checklist'));
    }

    /**
     * Load a group order with everything needed to group items by member.
     */
    private function _loadOrderWithMembers($id): \Cake\Datasource\EntityInterface
    {
        return $this->StoreGroupOrders->get($id, contain: [
            'Seasons',
            'Meets',
            'StoreGroupOrderUserItems' => [
                'StoreProductVariants' => ['StoreProducts'],
                'MeetSwimmerRegistrations' => ['MeetSwimmers'],
                'Users',
            ],
            // Restocks raised from this group order, so nobody orders twice.
            'StorePurchaseOrders' => ['StorePurchaseOrderItems'],
        ]);
    }

    /**
     * Group a group order's user items by member (keyed by email, falling back
     * to the user/registration id). Each entry has name, firstName, email and a
     * list of items.
     *
     * @param bool $onlyOutstanding When true, only include items not yet picked up.
     * @return array<int|string, array{name:string, firstName:string, email:?string, items:array}>
     */
    private function _membersWithItems(\Cake\Datasource\EntityInterface $order, bool $onlyOutstanding): array
    {
        $members = [];
        foreach ($order->store_group_order_user_items as $ui) {
            if ($onlyOutstanding && $ui->is_received) {
                continue;
            }
            $swimmer = $ui->meet_swimmer_registration?->meet_swimmer;
            $name      = $swimmer?->full_name ?? $ui->user?->full_name ?? __('Unknown');
            $firstName = $swimmer?->first_name ?? $ui->user?->first_name ?? '';
            $email     = $swimmer?->email ?? $ui->user?->email ?? null;
            $key       = $email ?: ('id:' . ($ui->user_id ?? $ui->meet_swimmer_registration_id ?? $ui->id));

            if (!isset($members[$key])) {
                $members[$key] = [
                    'name'      => (string)$name,
                    'firstName' => (string)$firstName,
                    'email'     => $email,
                    'items'     => [],
                ];
            }
            $members[$key]['items'][] = [
                'product'    => $ui->store_product_variant?->store_product?->name ?? '—',
                'variant'    => $ui->store_product_variant?->label ?? '—',
                'qty'        => (int)$ui->quantity,
                'variant_id' => (int)$ui->store_product_variant_id,
                'received'   => (bool)$ui->is_received,
                'paid'       => (bool)$ui->is_paid,
            ];
        }
        ksort($members);

        return $members;
    }

    private function _formLists(): array
    {
        $seasons = $this->StoreGroupOrders->Seasons
            ->find('list', keyField: 'id', valueField: 'name')
            ->toArray();

        $meets = $this->fetchTable('Meets')
            ->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->orderBy(['Meets.start_datetime' => 'DESC'])
            ->toArray();

        $storeOrderStatuses = $this->StoreGroupOrders->StoreOrderStatuses
            ->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->toArray();

        return [$seasons, $meets, $storeOrderStatuses];
    }

    /**
     * Create a homepage jumbotron for a group order (image + deadline + a button
     * into the public group-order wizard). Mirrors the meet jumbotron, but bakes
     * the values into the HTML and links the widget via store_group_order_id so it
     * auto-hides once the deadline passes.
     */
    public function jumbotron($id = null): ?\Cake\Http\Response
    {
        $groupOrder = $this->StoreGroupOrders->get($id, contain: [
            'StoreGroupOrderItems' => [
                'StoreProductVariants' => ['StoreProducts' => ['StoreProductPhotos']],
            ],
        ]);

        // Candidate images from the group order's products (file_path => label).
        $imageOptions = [];
        foreach ($groupOrder->store_group_order_items as $it) {
            $product = $it->store_product_variant?->store_product;
            foreach ($product->store_product_photos ?? [] as $ph) {
                $imageOptions[$ph->file_path] = ($product->name ?? '') . ' — ' . basename((string)$ph->file_path);
            }
        }

        if ($this->request->is('post')) {
            if ($this->_createGroupOrderJumbotron($groupOrder, $this->request->getData())) {
                $this->Flash->success(__('Jumbotron created — it is now live on the home page.'));
                return $this->redirect(['action' => 'view', $id]);
            }
            $this->Flash->error(__('Could not create the jumbotron (is the “jumbotron” widget type seeded?).'));
        }

        $this->set(compact('groupOrder', 'imageOptions'));
        return null;
    }

    private function _createGroupOrderJumbotron(\Cake\Datasource\EntityInterface $groupOrder, array $data): ?int
    {
        $widgets  = $this->fetchTable('CmsWidgets');
        $title    = trim((string)($data['title'] ?? '')) ?: __('Group Order');
        $subtitle = trim((string)($data['subtitle'] ?? ''));
        $btnText  = trim((string)($data['button_text'] ?? '')) ?: __('Order now');
        $image    = trim((string)($data['image'] ?? ''));
        $deadline = (string)($groupOrder->deadline?->i18nFormat(IntlDateFormatter::LONG) ?? '');
        $orderUrl = Router::url('/store/group-order/' . $groupOrder->id);

        $maxOrder = (int)($widgets->find()
            ->where(['is_active' => true])
            ->select(['sort_order'])
            ->orderBy(['sort_order' => 'DESC'])
            ->first()?->sort_order ?? 0);

        // The wording typed here becomes the hero's English; the French can be added in the visual
        // editor, where the banner opens like any other.
        $widget = (new VisualBlocks())->createWidget('jumbotron', [
            'name'                 => trim((string)($data['title'] ?? '')) ?: 'Group Order',
            'store_group_order_id' => $groupOrder->id,
            'is_active'            => true,
            'sort_order'           => $maxOrder + 1,
        ], [
            'settings' => [
                'heading'   => ['values' => ['en' => h($title)]],
                'lead'      => ['values' => ['en' => h($subtitle)]],
                'note'      => ['values' => ['en' => h(__('Order by') . ' ' . $deadline)]],
                'note_icon' => 'bi-clock',
                'image'     => str_starts_with($image, '/') ? $image : '',
                'align'     => 'center',
            ],
            'items' => [
                ['type' => 'button', 'fields' => [
                    'label' => ['values' => ['en' => h($btnText)]],
                    'url'   => ['values' => ['en' => $orderUrl]],
                    'style' => 'warning',
                    'icon'  => 'bi-cart-plus',
                ]],
            ],
        ], array_values((array)Configure::read('App.configuredLocales', ['en'])));

        return $widget?->id;
    }
}
