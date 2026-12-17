<?php
declare(strict_types=1);

namespace App\Controller\Admin\Payment;

use App\Controller\AppController;
use App\Lib\HeldSession;
use App\Model\Table\PaymentsTable;
use App\Service\RefundService;
use App\Service\StripeFeeReconciliationService;
use Cake\Http\Response;
use Cake\I18n\Number;

/**
 * Admin Payments Controller
 *
 * A read-only ledger view: every payment the club has taken or handed back,
 * with what the processor kept.
 *
 * Refunds are deliberately not issued from here. This screen knows a payment but
 * not what it was for, and a refund needs that context -- how much of the season
 * is left, whether the governing-body fee is already spent, which items of an
 * order are being returned. So refunds are issued where that context lives: the
 * season manager (memberships), and the meet and store managers (orders).
 *
 * @property \App\Model\Table\PaymentsTable $Payments
 */
class PaymentsController extends AppController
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
    protected PaymentsTable $Payments;

    public function initialize(): void
    {
        parent::initialize();
        $this->Payments = $this->fetchTable('Payments');
    }

    public function index()
    {
        $payments = $this->paginate(
            $this->Payments->find('inbound')
                ->contain(['PaymentTypes', 'Users', 'PaymentItems'])
                // A test meet's payments are not the club's money (TestMeets).
                ->where(['Payments.is_test' => false])
                ->orderBy(['Payments.created' => 'DESC'])
        );
        $this->set(compact('payments'));
    }

    public function view($id = null)
    {
        $payment = $this->Payments->find()
            ->where(['Payments.id' => $id])
            ->contain(['PaymentTypes', 'Users', 'PaymentItems'])
            ->firstOrFail();

        /*
         * What has been sent back against this payment, and what is left.
         *
         * The page showed neither, so the only way to answer "has this been refunded?" was to read
         * the database by hand. That is the question the page is opened to answer, and not
         * answering it is how a charge can be refunded at the provider while the site goes on
         * showing the whole amount as still owed to nobody.
         *
         * Refunds are ordinary payment rows pointing back at the one they reverse, so this is the
         * same relationship the ledger uses, read from the other end.
         */
        $refunds = $this->Payments->find()
            ->where(['Payments.refunded_payment_id' => $payment->id])
            ->contain(['PaymentRefundReasons', 'Users'])
            ->orderBy(['Payments.created' => 'ASC'])
            ->all()
            ->toList();

        /*
         * A chargeback is not a refund and should not be called one.
         *
         * Both are outbound rows pointing at the payment they reverse, because from the books' side
         * money leaving is money leaving. But one is a decision the club made and the other is the
         * cardholder's bank taking it back, and a page that reports "CA$265.00 refunded" about the
         * second is telling the reader something that did not happen.
         */
        $chargebacks = array_values(array_filter(
            $refunds,
            fn($r): bool => ($r->payment_refund_reason->code ?? null) === 'charged_back',
        ));
        $refunds = array_values(array_filter(
            $refunds,
            fn($r): bool => ($r->payment_refund_reason->code ?? null) !== 'charged_back',
        ));

        $refundedTotal = round(array_sum(array_map(
            fn($r): float => (float)$r->amount,
            $refunds,
        )), 2);
        $chargedBackTotal = round(array_sum(array_map(
            fn($r): float => (float)$r->amount,
            $chargebacks,
        )), 2);

        // If this row is itself a refund, the payment it reverses is the more useful page.
        $reverses = $payment->refunded_payment_id
            ? $this->Payments->find()
                ->where(['Payments.id' => $payment->refunded_payment_id])
                ->contain(['Users'])
                ->first()
            : null;

        $this->set(compact('payment', 'refunds', 'refundedTotal', 'reverses', 'chargebacks', 'chargedBackTotal'));
    }

    /**
     * Ask the payment provider what each payment cost, and record it.
     *
     * The same sweep as `bin/cake backfill_stripe_fees`, which until now was the only way to run
     * it. A treasurer closing the books should not need a shell for something the books depend on.
     *
     * GET reports what would change and writes nothing. Writing needs a POST, because this makes
     * one call to the provider per payment and can clear a fee it cannot confirm -- not a thing to
     * do because somebody followed a link.
     */
    public function reconcileFees(): void
    {
        $apply = $this->request->is('post');
        $all   = (bool)$this->request->getQuery('all');

        $after = (string)$this->request->getQuery('after') ?: null;
        HeldSession::release($this->request); // One call to the provider for each payment.

        $result = (new StripeFeeReconciliationService())->run(
            !$apply,
            $all,
            StripeFeeReconciliationService::PAGE_LIMIT,
            $after,
            StripeFeeReconciliationService::PAGE_SECONDS,
        );

        if ($apply) {
            if ($result['error'] !== null) {
                $this->Flash->error($result['error']);
            } else {
                $this->Flash->success(__(
                    'Checked {0} payment(s): {1} costed, {2} the provider could not account for.',
                    $result['checked'],
                    $result['costed'],
                    $result['unknown'],
                ));
            }
        }

        $this->set(compact('result', 'all', 'apply', 'after'));
    }

    /**
     * Write down a refund the payment provider made without being asked from here.
     *
     * There was no way to do this, and it was the one case that needed doing by hand. The refund
     * button decides from the payment's own fields that the provider can be asked, so for a card
     * payment it always calls out, always hears "already refunded", and always records nothing --
     * leaving the season overstated and the member reading as paid, with no way through the screens
     * to correct either.
     *
     * The provider is asked what it actually holds and only the difference is written, so pressing
     * this twice does nothing the second time.
     */
    public function recordProviderRefund(string $id): Response
    {
        $this->request->allowMethod(['post']);

        $payment = $this->Payments->find()
            ->where(['Payments.id' => $id])
            ->firstOrFail();

        $result = (new RefundService())->reconcileFromProvider(
            $payment,
            $this->request->getAttribute('identity')?->id,
        );

        if ($result['error'] !== null) {
            $this->Flash->error($result['error']);
        } elseif ($result['recorded'] > 0) {
            $this->Flash->success(__(
                'Recorded {0} as refunded at the payment provider. The books now agree with it.',
                Number::currency($result['recorded']),
            ));
        } elseif ($result['atProvider'] > 0) {
            $this->Flash->info(__(
                'Nothing to record — the provider has returned {0} and all of it is already on the books.',
                Number::currency($result['atProvider']),
            ));
        } else {
            $this->Flash->info(__('The payment provider has not refunded any of this payment.'));
        }

        return $this->redirect('/admin/payment/payments/view/' . $payment->id);
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $payment = $this->Payments->get($id);
        if ($this->Payments->delete($payment)) {
            $this->Flash->success(__('The payment record has been deleted.'));
        } else {
            $this->Flash->error(__('The payment record could not be deleted. Please try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
