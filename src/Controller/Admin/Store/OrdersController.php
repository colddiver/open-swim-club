<?php
declare(strict_types=1);

namespace App\Controller\Admin\Store;

use App\Controller\AppController;
use App\Model\Table\StoreOrdersTable;

/**
 * @property \App\Model\Table\StoreOrdersTable $StoreOrders
 */
class OrdersController extends AppController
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
    protected StoreOrdersTable $StoreOrders;

    public function initialize(): void
    {
        parent::initialize();
        $this->StoreOrders = $this->fetchTable('StoreOrders');
    }

    public function index()
    {
        $orders = $this->paginate(
            $this->StoreOrders->find()
                ->contain(['Seasons', 'Users', 'StoreOrderStatuses', 'StoreOrderItems'])
        );
        $this->set(compact('orders'));
    }

    public function view($id = null)
    {
        $order = $this->StoreOrders->get($id, contain: [
                'Seasons',
                'Users',
                'StoreOrderStatuses',
                // An order bought with a meet entry has no account behind it;
                // the entry is who it belongs to.
                'MeetSwimmerRegistrations' => ['MeetSwimmers'],
                'StoreOrderItems' => [
                    'StoreProductVariants' => ['StoreProducts'],
                ],
            ]);
        // What the order actually netted, after the card processor's cut, and
        // what of it could still be handed back.
        $items        = $this->fetchTable('PaymentItems');
        $paymentItems = $items->forRecord('StoreOrders', (string)$order->id);
        $refundable   = $items->refundableFor('StoreOrders', (string)$order->id);

        $refundReasons = $this->fetchTable('PaymentRefundReasons')->listForPicker();
        $lockState     = (new \App\Service\FinancialLockService())->forSeasonId($order->season_id);
        $refundService = new \App\Service\RefundService();

        $this->set(compact('order', 'paymentItems', 'refundable', 'refundReasons', 'lockState', 'refundService'));
    }

    public function add()
    {
        $order = $this->StoreOrders->newEmptyEntity();
        if ($this->request->is('post')) {
            $order = $this->StoreOrders->patchEntity($order, $this->request->getData());
            $userId = $this->request->getAttribute('identity')?->id ?? null;
            $order->created_by  = $userId;
            $order->modified_by = $userId;

            if ($this->StoreOrders->save($order)) {
                $this->Flash->success(__('The order has been saved.'));
                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The order could not be saved because error(s) were found.'));
        }

        $seasons  = $this->StoreOrders->Seasons->find('list')->orderBy(['Seasons.start_date' => 'DESC'])->toArray();
        $users    = $this->StoreOrders->Users->find('list', keyField: 'id', valueField: 'full_name')->orderBy(['Users.last_name' => 'ASC'])->toArray();
        $statuses = $this->StoreOrders->StoreOrderStatuses->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->toArray();
        $this->set(compact('order', 'seasons', 'users', 'statuses'));
    }

    public function edit($id = null)
    {
        $order = $this->StoreOrders->get($id, contain: ['StoreOrderItems' => ['StoreProductVariants' => ['StoreProducts']]]);
        if ($this->request->is(['patch', 'post', 'put'])) {
            $order = $this->StoreOrders->patchEntity($order, $this->request->getData());
            $order->modified_by = $this->request->getAttribute('identity')?->id ?? null;

            if ($this->StoreOrders->save($order)) {
                $this->Flash->success(__('The order has been saved.'));
                return $this->redirect(['action' => 'view', $order->id]);
            }
            $this->Flash->error(__('The order could not be saved because error(s) were found.'));
        }

        $seasons  = $this->StoreOrders->Seasons->find('list')->orderBy(['Seasons.start_date' => 'DESC'])->toArray();
        $users    = $this->StoreOrders->Users->find('list', keyField: 'id', valueField: 'full_name')->orderBy(['Users.last_name' => 'ASC'])->toArray();
        $statuses = $this->StoreOrders->StoreOrderStatuses->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->toArray();
        $this->set(compact('order', 'seasons', 'users', 'statuses'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $order = $this->StoreOrders->get($id);
        if ($this->StoreOrders->delete($order)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }

    /**
     * Hand a buyer's money back, in full or in part.
     *
     * The store could cancel an order and email the buyer to say so, and that
     * was the whole of it -- no money moved, nothing reached the ledger, and the
     * stock stayed off the shelf. A member who returned a jacket got a courteous
     * note and kept none of their money.
     *
     * How much goes back is the operator's call: a returned item is a full
     * refund, a damaged one might be partial, and the club decides which.
     */
    public function refund(string $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $order = $this->StoreOrders->get($id, contain: ['StoreOrderItems']);
        $back  = ['action' => 'view', $id];

        $lock = (new \App\Service\FinancialLockService())->forSeasonId($order->season_id);
        if ($lock['locked']) {
            $this->Flash->error(__('Those accounts are closed, so this order can no longer be refunded. {0}', $lock['reason']));

            return $this->redirect($back);
        }

        $items      = $this->fetchTable('PaymentItems');
        $refundable = round((float)array_sum(array_column(
            $items->refundableFor('StoreOrders', (string)$order->id),
            'refundable'
        )), 2);

        if ($refundable <= 0) {
            $this->Flash->error(__('There is nothing left to refund on this order.'));

            return $this->redirect($back);
        }

        $amount = $this->request->getData('refund_type') === 'partial'
            ? round((float)$this->request->getData('amount'), 2)
            : $refundable;

        if ($amount <= 0) {
            $this->Flash->error(__('Enter a refund amount greater than zero.'));

            return $this->redirect($back);
        }
        if ($amount > $refundable) {
            $this->Flash->error(__('That is more than this order has left to refund — at most {0} can be returned.',
                \Cake\I18n\Number::currency($refundable)));

            return $this->redirect($back);
        }

        $actorId = $this->request->getAttribute('identity')?->id;
        $result  = (new \App\Service\RefundService())->issue([
            'model'        => 'StoreOrders',
            'foreignKey'   => (string)$order->id,
            'userId'       => $order->user_id,
            'amount'       => $amount,
            'reasonId'     => $this->_refundReasonId($this->request->getData('payment_refund_reason_id')),
            'actorId'      => $actorId,
            'subjectLabel' => (string)__('your store order'),
            'formToken'    => (string)$this->request->getData('refund_form_token')
                ?: ($this->request->getAttribute('csrfToken') ?: null),
            'method'       => (string)$this->request->getData('refund_method') ?: null,
        ]);

        // Returning the goods to the shelf is a separate decision from returning
        // the money: a damaged item comes back refunded but unsellable. An order
        // that never left the club has nothing to put back -- it was only ever
        // reserved, and the refunded status releases that by itself.
        $stock = new \App\Service\StoreStockService();
        if ($this->request->getData('restock') && $this->_wasFulfilled($order)) {
            $received = [];
            foreach ($order->store_order_items ?? [] as $item) {
                $qty = (int)$item->quantity_received;
                if ($qty > 0) {
                    $received[(int)$item->store_product_variant_id] =
                        ($received[(int)$item->store_product_variant_id] ?? 0) + $qty;
                }
            }
            $stock->returnToStock($received, $actorId);
        }

        // A fully refunded order is finished; a partial one is still live.
        if ($result['refunded'] > 0 && round($refundable - $result['refunded'], 2) <= 0) {
            $statusId = $this->fetchTable('StoreOrderStatuses')->idForCode('refunded');
            if ($statusId !== null) {
                $order->set('store_order_status_id', $statusId);
                $order->set('modified_by', $actorId, ['guard' => false]);
                $this->StoreOrders->save($order);
            }
            // Nothing is owed on a fully refunded order.
            $stock->releaseOutstanding($order);
        }

        $this->_flashRefund($result);
        $this->_notifyRefunded($order, $result['refunded']);

        return $this->redirect($back);
    }

    /** Whether the buyer ever actually received the goods. */
    private function _wasFulfilled(\Cake\Datasource\EntityInterface $order): bool
    {
        $statuses = $this->fetchTable('StoreOrderStatuses');

        return (int)$order->store_order_status_id === (int)$statuses->idForCode('fulfilled');
    }

    /** A submitted refund reason id, or null when none/unknown was chosen. */
    private function _refundReasonId(mixed $submitted): ?int
    {
        $id = (int)$submitted;

        return $id > 0 && $this->fetchTable('PaymentRefundReasons')->exists(['PaymentRefundReasons.id' => $id])
            ? $id
            : null;
    }

    /**
     * @param array{refunded: float, stripe: float, manual: float, error: ?string} $result
     */
    private function _flashRefund(array $result): void
    {
        if ($result['stripe'] > 0) {
            $this->Flash->success(__('A refund of {0} has been sent back to the buyer’s card.',
                \Cake\I18n\Number::currency($result['stripe'])));
        }
        if ($result['manual'] > 0) {
            $byWhat = [
                'etransfer' => __('by e-Transfer'),
                'cheque'    => __('by cheque'),
                'cash'      => __('in cash'),
            ][$result['manualMethod'] ?? ''] ?? '';
            $this->Flash->success(__('A refund of {0} {1} has been recorded — pay it to the buyer yourself.',
                \Cake\I18n\Number::currency($result['manual']),
                $byWhat));
        }
        if ($result['error'] !== null) {
            $this->Flash->error($result['error']);
        } elseif ($result['refunded'] <= 0) {
            $this->Flash->error(__('No refund could be issued.'));
        }
    }

    /**
     * Tell the buyer. The trigger has existed since the store was built and
     * nothing ever dispatched it, so a refunded buyer heard nothing.
     */
    private function _notifyRefunded(\Cake\Datasource\EntityInterface $order, float $amount): void
    {
        if ($amount <= 0) {
            return;
        }

        try {
            (new \App\Service\Email\EmailDispatcher())->dispatch('store_order.refunded', $order, [
                'tokens' => [
                    'context.name' => '',
                    'order.items'  => '',
                    'order.notes'  => (string)__('A refund of {0} has been issued.',
                        \Cake\I18n\Number::currency($amount)),
                ],
            ]);
        } catch (\Throwable $e) {
            \Cake\Log\Log::error('[Store] refund notice failed for order ' . $order->id . ': ' . $e->getMessage());
        }
    }
}
