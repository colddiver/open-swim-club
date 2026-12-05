<?php
declare(strict_types=1);

namespace App\Controller\Admin\Payment;

use App\Controller\AppController;
use App\Model\Table\PaymentRefundReasonsTable;

/**
 * RefundReasons Controller
 *
 * The club's own list of why a refund was issued, editable so a new reason
 * ("volunteered all season") does not need a developer. See the
 * AddPaymentRefundReasons migration for why this exists alongside Stripe's three.
 *
 * @property \App\Model\Table\PaymentRefundReasonsTable $PaymentRefundReasons
 */
class RefundReasonsController extends AppController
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
    protected PaymentRefundReasonsTable $PaymentRefundReasons;

    public function initialize(): void
    {
        parent::initialize();
        $this->PaymentRefundReasons = $this->fetchTable('PaymentRefundReasons');
    }

    public function index()
    {
        $refundReasons = $this->paginate(
            $this->PaymentRefundReasons->find('translations')
                ->orderBy(['PaymentRefundReasons.sort_order' => 'ASC', 'PaymentRefundReasons.id' => 'ASC'])
        );
        // How often each has been used, so a reason nobody picks is visible as
        // such and one in heavy use is obviously not safe to rename away.
        $usage = $this->fetchTable('Payments')->unhydratedFind()
            ->select(fn($q) => ['payment_refund_reason_id', 'cnt' => $q->func()->count('*')])
            ->where(['payment_refund_reason_id IS NOT' => null])
            ->groupBy('payment_refund_reason_id')
            ->all()
            ->combine('payment_refund_reason_id', 'cnt')->toArray();

        $this->set(compact('refundReasons', 'usage'));
    }

    public function add()
    {
        $refundReason = $this->PaymentRefundReasons->newEmptyEntity();
        if ($this->request->is('post')) {
            $refundReason = $this->PaymentRefundReasons->patchEntity($refundReason, $this->request->getData());
            if ($this->PaymentRefundReasons->save($refundReason)) {
                $this->Flash->success(__('The refund reason has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The refund reason could not be saved because error(s) were found.'));
        }
        $this->set(compact('refundReason'));
    }

    public function edit($id = null)
    {
        $refundReason = $this->PaymentRefundReasons->find('translations')
            ->where(['PaymentRefundReasons.id' => $id])->firstOrFail();

        if ($this->request->is(['patch', 'post', 'put'])) {
            $data = $this->request->getData();
            // The code is what other code looks a built-in reason up by; letting
            // it be edited would break the lookup silently.
            if ($refundReason->is_system_type) {
                unset($data['code']);
            }
            $refundReason = $this->PaymentRefundReasons->patchEntity($refundReason, $data);
            if ($this->PaymentRefundReasons->save($refundReason)) {
                $this->Flash->success(__('The refund reason has been saved.'));

                return $this->redirect(['action' => 'index']);
            }
            $this->Flash->error(__('The refund reason could not be saved because error(s) were found.'));
        }
        $this->set(compact('refundReason'));
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $refundReason = $this->PaymentRefundReasons->get($id);

        if ($this->PaymentRefundReasons->delete($refundReason)) {
            $this->Flash->success(__('The refund reason has been deleted.'));
        } else {
            // buildRules explains why: built-in, or already used on a refund.
            $errors = $refundReason->getErrors();
            $first  = $errors ? (string)reset($errors)[array_key_first(reset($errors))] : '';
            $this->Flash->error($first !== ''
                ? $first
                : __('The refund reason could not be deleted. Please try again.'));
        }

        return $this->redirect(['action' => 'index']);
    }
}
