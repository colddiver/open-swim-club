<?php
declare(strict_types=1);

namespace App\Controller;

use App\Lib\PaymentRowNotReadyException;
use App\Service\MeetEntries\ClubEntryPayments;
use App\Service\PaymentProblems;
use App\Service\RefundService;
use App\Service\StripeHealth;
use App\Service\StripeService;
use App\Service\StripeWebhookSources;
use Cake\Http\Response;
use Cake\Log\Log;
use RuntimeException;

/**
 * Public PaymentsController — Stripe payment flow.
 *
 * webhook() POST /payments/webhook  Receive Stripe events (no CSRF, no auth).
 * return()  GET  /payments/return   Post-payment redirect landing page.
 *
 * @property \Authentication\Controller\Component\AuthenticationComponent $Authentication
 */
class PaymentsController extends AppController
{
    /**
     * AppController does not load the Authentication component app-wide, so
     * controllers that use $this->Authentication must load it themselves
     * (mirrors SetupController / DatabaseController).
     */
    public function initialize(): void
    {
        parent::initialize();
        $this->loadComponent('Authentication.Authentication');
    }

    /**
     * Actions that do not require an authenticated user.
     */
    public function beforeFilter(\Cake\Event\EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->Authentication->allowUnauthenticated(['webhook', 'return']);
    }

    /**
     * How long after a charge it is still worth asking Stripe to re-deliver an event whose payment
     * row has not appeared. Generous next to the seconds the race actually takes, and short enough
     * that a charge with no row here stops being retried the same day.
     */
    private const WEBHOOK_RETRY_WINDOW = 900;

    // ── POST /payments/webhook ────────────────────────────────────────────────

    /**
     * Receive Stripe webhook events.
     * CSRF is disabled for this path in Application.php.
     * Authentication is skipped; Stripe signature verifies authenticity.
     */
    public function webhook(): void
    {
        $this->request->allowMethod(['post']);
        $this->disableAutoRender();
        $this->Authorization->skipAuthorization();

        $stripe    = new StripeService();
        $payload   = (string)$this->request->getBody();
        $sigHeader = $this->request->getHeaderLine('Stripe-Signature');

        try {
            $event = $stripe->constructWebhookEvent($payload, $sigHeader);
            StripeHealth::recordDelivery(true);
        } catch (\Stripe\Exception\SignatureVerificationException $e) {
            $this->response = $this->response->withStatus(400)->withStringBody('Invalid signature.');
            if (!StripeWebhookSources::sent($this->request)) {
                // Not Stripe: somebody posting at a public URL. Refused, and nothing more -- a mark
                // against the secret on the settings page, or a report, would be a stranger's
                // words for it.
                return;
            }
            // Stripe sent a real event and we refused it: the signing secret is wrong, and the
            // provider will otherwise retry this quietly for days. The settings page says so, and
            // so does triage.
            StripeHealth::recordDelivery(false);
            Log::warning('[Stripe] Webhook signature failure: ' . $e->getMessage());
            PaymentProblems::signatureRejected($this->request);

            return;
        } catch (\UnexpectedValueException $e) {
            // Malformed payload / signature header — 4xx so Stripe does not retry.
            Log::warning('[Stripe] Webhook invalid payload: ' . $e->getMessage());
            $this->response = $this->response->withStatus(400)->withStringBody('Invalid payload.');
            return;
        }

        $ignored = StripeService::ignoredEventReason($event, $stripe->secretKeyMode());
        if ($ignored !== null) {
            // Acknowledged, so the provider stops sending it, and otherwise left alone.
            Log::info(sprintf('[Stripe] Webhook %s %s ignored: %s.', $event->type, $event->id, $ignored));
            $this->response = $this->response
                ->withType('application/json')
                ->withStringBody(json_encode(['received' => true, 'ignored' => $ignored]));

            return;
        }

        try {
            match ($event->type) {
                'payment_intent.succeeded' => $this->_handlePaymentIntentSucceeded($event->data->object, $stripe),
                'payment_intent.payment_failed' => $this->_handlePaymentIntentFailed($event->data->object),
                'charge.refunded' => $this->_handleChargeRefunded($event->data->object),
                // A refund's own state changing, under whichever name this API version sends it.
                'charge.refund.updated', 'refund.updated', 'refund.failed'
                    => $this->_handleRefundUpdated($event->data->object),
                // A chargeback, and whatever becomes of it.
                'charge.dispute.created', 'charge.dispute.updated', 'charge.dispute.closed'
                    => $this->_handleDispute($event->data->object, $event->type),
                default => null,
            };
        } catch (PaymentRowNotReadyException $e) {
            /*
             * The event arrived before the row it is about. Ask Stripe to come back rather than
             * saying "received" to something we could not act on.
             *
             * This is the whole reason no Stripe payment has ever had its fee recorded
             * automatically. Stripe confirms the card, delivers this within a second or two, and
             * the member is still being redirected back -- the membership and meet flows do not
             * write their payment row until they return. The event found nothing, said "received",
             * and never came again. Meanwhile the flow's own attempt to read the fee runs about
             * 2.7 seconds too early, because that is how long Stripe takes to attach the balance
             * transaction a fee can be read from. Both halves miss, and the fee stays unknown
             * until somebody runs a command.
             *
             * A 5xx puts it on Stripe's retry schedule, which is measured in minutes -- long past
             * the moment the row appears and the balance transaction with it.
             */
            Log::warning('[Stripe] ' . $e->getMessage() . ' — asking Stripe to retry.');
            $this->response = $this->response->withStatus(503)
                ->withType('application/json')
                ->withStringBody(json_encode(['error' => 'not_ready', 'retry' => true]));

            return;
        } catch (\Throwable $e) {
            // Processing failed — return 5xx so Stripe retries (handlers are
            // idempotent, so a retry is safe). Never leak an HTML error page.
            Log::error('[Stripe] Webhook handler error for ' . $event->type . ': ' . $e->getMessage());
            // Caught here, so the crash capture never sees it; this is how triage does.
            PaymentProblems::handlerFailed((string)$event->type, $e, $this->request);
            $this->response = $this->response->withStatus(500)
                ->withType('application/json')
                ->withStringBody(json_encode(['error' => 'processing_failed']));
            return;
        }

        $this->response = $this->response
            ->withType('application/json')
            ->withStringBody(json_encode(['received' => true]));
    }

    // ── GET /payments/return ─────────────────────────────────────────────────

    /**
     * Post-payment redirect landing page.
     * Stripe appends ?payment_intent=pi_xxx&redirect_status=succeeded to the return_url.
     */
    public function return(): ?Response
    {
        $this->Authorization->skipAuthorization();

        $intentId      = $this->request->getQuery('payment_intent');
        $redirectStatus = $this->request->getQuery('redirect_status');

        if (!$intentId) {
            $this->Flash->error(__('Invalid payment link.'));

            return $this->redirect('/');
        }

        $paymentsTable = $this->fetchTable('Payments');
        $payment = $paymentsTable->find()
            ->where(['provider_transaction_id' => $intentId, 'provider' => 'stripe'])
            ->contain(['PaymentItems'])
            ->first();

        // If webhook already processed this, just show the result.
        if ($payment && $payment->status === 'succeeded') {
            $this->set(compact('payment'));

            return null;
        }

        // Fallback: verify with Stripe directly (in case webhook hasn't fired yet).
        if ($redirectStatus === 'succeeded') {
            try {
                $stripe = new StripeService();
                $intent = $stripe->retrievePaymentIntent($intentId);

                if ($intent->status === 'succeeded' && $payment) {
                    $this->_applySucceededIntent($payment, $intent, $stripe, $paymentsTable);
                }
            } catch (\Exception $e) {
                Log::error('[Stripe] return() verify error: ' . $e->getMessage());
                // Only for a payment of ours. The query string is anybody's to write, and an
                // intent id nobody here holds is somebody trying the URL, not a member stranded.
                if ($payment) {
                    PaymentProblems::returnUnverified((string)$payment->get('id'), $e, $this->request);
                }
            }
        }

        $this->set(compact('payment', 'redirectStatus'));

        return null;
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    /**
     * Handle payment_intent.succeeded webhook event.
     */
    private function _handlePaymentIntentSucceeded(object $intent, StripeService $stripe): void
    {
        $paymentsTable = $this->fetchTable('Payments');

        // Two shapes of row can be waiting here. The generic checkout writes a
        // pending row keyed by the intent id. The membership and meet flows write
        // their own already-succeeded row the moment the member returns, keyed by
        // the charge id -- so matching on the intent alone missed them, and the
        // early return on 'succeeded' missed them again. Both cost the club the
        // fee, which is only ever knowable from here.
        $chargeId = is_string($intent->latest_charge ?? null)
            ? $intent->latest_charge
            : ($intent->latest_charge->id ?? null);

        $ids = array_values(array_filter([$intent->id, $chargeId]));
        $payment = $paymentsTable->find()
            ->where(['provider_transaction_id IN' => $ids, 'provider' => 'stripe'])
            ->orderBy(['Payments.created' => 'DESC'])
            ->first();

        // A club entry paid through its link, whose payer never came back: record it from here.
        if (!$payment && (new ClubEntryPayments())->settleFromWebhook($intent)) {
            return;
        }

        if (!$payment) {
            /*
             * The webhook beat the browser here.
             *
             * Stripe delivers this within a second or two of the card being confirmed, while the
             * member is still being redirected back; the membership and meet flows do not write
             * their payment row until they return. So the row this event is about often does not
             * exist yet, and this used to return in silence -- no log, no retry, and the fee that
             * only this event can supply was lost for good.
             *
             * Saying so is not the fix, but it is what makes the fix provable: until now there was
             * no way to tell this apart from a webhook that never arrived.
             */
            /*
             * Bounded by the event's own age. A young event is almost certainly the race above and
             * deserves another go; an old one is a charge this application will never hold a row
             * for -- somebody paying through the Stripe dashboard, or a test -- and retrying that
             * for three days would be noise forever.
             */
            $ageSeconds = time() - (int)($intent->created ?? time());
            if ($ageSeconds < self::WEBHOOK_RETRY_WINDOW) {
                throw new PaymentRowNotReadyException(sprintf(
                    'payment_intent.succeeded matched no payment row (intent %s, charge %s, %ds old)',
                    $intent->id,
                    $chargeId ?? 'none',
                    $ageSeconds,
                ));
            }

            Log::warning(sprintf(
                '[Stripe] payment_intent.succeeded matched no payment row (intent %s, charge %s) and '
                    . 'is %ds old — giving up; this charge has no payment in this application.',
                $intent->id,
                $chargeId ?? 'none',
                $ageSeconds,
            ));
            PaymentProblems::unmatchedCharge(
                (string)$intent->id,
                $chargeId,
                isset($intent->amount) ? (int)$intent->amount : null,
                isset($intent->currency) ? (string)$intent->currency : null,
                $this->request,
            );

            return;
        }

        // Already settled and already costed: nothing left to learn.
        if ($payment->status === 'succeeded' && $payment->fee !== null) {
            return;
        }

        $this->_applySucceededIntent($payment, $intent, $stripe, $paymentsTable);
    }

    /**
     * Update a payment record after a succeeded PaymentIntent.
     * Fetches the balance transaction to get the gross amount and Stripe fee.
     */
    private function _applySucceededIntent(
        \App\Model\Entity\Payment $payment,
        object $intent,
        StripeService $stripe,
        \App\Model\Table\PaymentsTable $paymentsTable
    ): void {
        $chargeId = null;

        // latest_charge may be an expanded Charge object or just an ID string.
        if (!empty($intent->latest_charge)) {
            $chargeId = is_string($intent->latest_charge)
                ? $intent->latest_charge
                : ($intent->latest_charge->id ?? null);
        }

        // Null, not zero, when Stripe cannot tell us: a fee of zero is a claim
        // that the payment cost the club nothing, and that is rarely true.
        $fee    = $payment->fee;
        $amount = $payment->amount; // fall back to what we stored

        $settlement = null;
        if ($chargeId) {
            // Three attempts for the same reason the flows use three: this event is delivered
            // about a second after the card clears, and Stripe does not attach the balance
            // transaction for about 2.7. Arriving before the thing you came to read is the whole
            // failure. Nobody is waiting on a webhook, so the couple of seconds costs nothing.
            $settlement = $stripe->feeForCharge($chargeId, 3);
            if ($settlement === null) {
                // Measured against the sandbox: Stripe attaches the balance transaction about
                // 2.7 seconds after the charge is confirmed, so anything that asks sooner gets
                // nothing. Worth a line either way -- a fee left unknown is money the club spent
                // and cannot see.
                Log::warning(sprintf(
                    '[Stripe] No fee available for charge %s (payment %s); fee left unknown.',
                    $chargeId,
                    $payment->id,
                ));
            }
            if ($settlement !== null) {
                $fee = $settlement['fee'];
                // Only the generic checkout's pending row has an amount worth
                // correcting. A row written by the membership or meet flow holds
                // that flow's share of a charge that may also cover a store
                // order, and the gross would overwrite it with the whole charge.
                if ($payment->status !== 'succeeded') {
                    $amount = $settlement['amount'];
                }
            }
        }

        $payment->status                  = 'succeeded';
        $payment->amount                  = $amount;
        $payment->fee                     = $fee;
        $payment->provider_transaction_id = $chargeId ?? $payment->provider_transaction_id;
        // The settlement, not the intent: it is where the fee comes from, so it is
        // what makes the recorded figures checkable later. Falls back to the
        // intent when Stripe could not give us a balance transaction.
        $payment->raw_metadata = json_encode(
            $settlement['raw']
            ?? (is_object($intent) && method_exists($intent, 'toArray') ? $intent->toArray() : (array)$intent)
        );

        $paymentsTable->save($payment);
    }

    /**
     * A charge was refunded — including when nobody here asked for it.
     *
     * This is the event the application never listened for, and the gap it left is how a $730
     * membership came to be refunded at the provider while the site went on reporting the money as
     * received. A refund can be raised in the provider's dashboard, by a support agent, or
     * automatically, and none of that passes through these screens; without this the books only
     * find out when somebody tries to refund the charge again and is told it is already done.
     *
     * The work is the same reconciliation the "record a refund made elsewhere" button performs, and
     * for the same reason it writes only the difference between what the provider holds and what is
     * already recorded. A refund this club issued is therefore a no-op here, which matters because
     * a 5xx anywhere in this handler puts the event back on the retry schedule.
     */
    private function _handleChargeRefunded(object $charge): void
    {
        $paymentsTable = $this->fetchTable('Payments');

        $intentId = is_string($charge->payment_intent ?? null)
            ? $charge->payment_intent
            : ($charge->payment_intent->id ?? null);

        $ids = array_values(array_filter([$charge->id ?? null, $intentId]));
        $payment = $ids ? $paymentsTable->find()
            ->where(['provider_transaction_id IN' => $ids, 'provider' => 'stripe', 'direction' => 'inbound'])
            ->orderBy(['Payments.created' => 'DESC'])
            ->first() : null;

        if (!$payment) {
            // Same race as a succeeded intent, and the same bound on retrying it.
            $ageSeconds = time() - (int)($charge->created ?? time());
            if ($ageSeconds < self::WEBHOOK_RETRY_WINDOW) {
                throw new PaymentRowNotReadyException(sprintf(
                    'charge.refunded matched no payment row (charge %s, %ds old)',
                    $charge->id ?? 'none',
                    $ageSeconds,
                ));
            }

            Log::warning(sprintf(
                '[Stripe] charge.refunded matched no payment row (charge %s) — no payment here to correct.',
                $charge->id ?? 'none',
            ));
            if (isset($charge->id)) {
                PaymentProblems::unmatchedRefund((string)$charge->id, $this->request);
            }

            return;
        }

        $result = (new RefundService())->reconcileFromProvider($payment);

        if ($result['error'] !== null) {
            // Thrown, not swallowed: the webhook's own catch turns this into a retry, and a refund
            // the books have not caught up with is worth coming back for.
            throw new RuntimeException($result['error']);
        }

        if ($result['recorded'] > 0) {
            Log::info(sprintf(
                '[Stripe] charge.refunded: recorded %.2f against payment %s that was refunded outside the site.',
                $result['recorded'],
                $payment->id,
            ));
        }
    }

    /**
     * A refund changed state after it was created.
     *
     * Refunds are not always final when they are made. One can sit `pending` for days and then
     * `fail` when the receiving bank rejects it, at which point the money is back with the club and
     * a refund the books already believe in never happened.
     *
     * Reconciling again is the whole response. It counts only refunds that moved money, so a
     * failure simply stops counting and the disagreement surfaces rather than being invented: the
     * ledger is not rewritten from a webhook, because reversing a refund is a decision and a
     * compensating entry nobody asked for would be worse than a warning somebody reads.
     */
    private function _handleRefundUpdated(object $refund): void
    {
        $chargeId = is_string($refund->charge ?? null)
            ? $refund->charge
            : ($refund->charge->id ?? null);
        $intentId = is_string($refund->payment_intent ?? null)
            ? $refund->payment_intent
            : ($refund->payment_intent->id ?? null);

        $ids = array_values(array_filter([$chargeId, $intentId]));
        if (!$ids) {
            return;
        }

        $payment = $this->fetchTable('Payments')->find()
            ->where(['provider_transaction_id IN' => $ids, 'provider' => 'stripe', 'direction' => 'inbound'])
            ->orderBy(['Payments.created' => 'DESC'])
            ->first();

        // A refund that bounced has left a member unpaid and the books saying otherwise. Every
        // name this event goes by is the same refund, so they fold into one report.
        if (($refund->status ?? null) === 'failed' && isset($refund->id)) {
            PaymentProblems::refundFailed(
                (string)$refund->id,
                isset($refund->failure_reason) ? (string)$refund->failure_reason : null,
                $payment ? (string)$payment->get('id') : null,
                $chargeId,
                isset($refund->amount) ? (int)$refund->amount : null,
                isset($refund->currency) ? (string)$refund->currency : null,
                $this->request,
            );
        }

        if (!$payment) {
            Log::info(sprintf(
                '[Stripe] Refund %s changed to %s, but no payment here holds charge %s.',
                $refund->id ?? 'unknown',
                $refund->status ?? 'unknown',
                $chargeId ?? 'none',
            ));

            return;
        }

        Log::info(sprintf(
            '[Stripe] Refund %s on payment %s is now %s; re-checking the books against the provider.',
            $refund->id ?? 'unknown',
            $payment->id,
            $refund->status ?? 'unknown',
        ));

        $result = (new RefundService())->reconcileFromProvider($payment);
        if ($result['error'] !== null) {
            throw new RuntimeException($result['error']);
        }
    }

    /**
     * A cardholder's bank has taken a payment back.
     *
     * The only way money leaves the club that nobody at the club set in motion, and until this
     * existed it reached the books not at all: the season kept counting the payment as revenue, the
     * member kept reading as paid, and the only trace was an email from the provider. A $250
     * payment disputed costs $265 once the provider's fee is added, and both go at once.
     *
     * The same reconciliation every time, whether the dispute has just been raised, has changed, or
     * has closed — it records only the difference between what the club is out and what is already
     * written down, so the three events cannot double-count each other and a redelivery is free.
     */
    private function _handleDispute(object $dispute, string $eventType): void
    {
        $chargeId = is_string($dispute->charge ?? null)
            ? $dispute->charge
            : ($dispute->charge->id ?? null);

        if (!$chargeId) {
            return;
        }

        $payment = $this->fetchTable('Payments')->find()
            ->where([
                'provider_transaction_id' => $chargeId,
                'provider' => 'stripe',
                'direction' => 'inbound',
            ])
            ->orderBy(['Payments.created' => 'DESC'])
            ->first();

        if (!$payment) {
            // Worth a line at warning rather than info: somebody has taken money back from this
            // club and the application cannot say what for.
            Log::warning(sprintf(
                '[Chargeback] Dispute %s (%s) on charge %s, which no payment here holds.',
                $dispute->id ?? 'unknown',
                $dispute->reason ?? 'unknown',
                $chargeId,
            ));
            // Reported once, when it opens. Its updates and its close are the same dispute, and a
            // close arriving after triage resolved the report would reopen it as a regression.
            if ($eventType === 'charge.dispute.created' && isset($dispute->id)) {
                PaymentProblems::unmatchedDispute(
                    (string)$dispute->id,
                    (string)($dispute->reason ?? 'unknown'),
                    $chargeId,
                    isset($dispute->amount) ? (int)$dispute->amount : null,
                    isset($dispute->currency) ? (string)$dispute->currency : null,
                    $this->request,
                );
            }

            return;
        }

        $result = (new RefundService())->recordChargebacks($payment);
        if ($result['error'] !== null) {
            throw new RuntimeException($result['error']);
        }
    }

    /**
     * Handle payment_intent.payment_failed webhook event.
     */
    private function _handlePaymentIntentFailed(object $intent): void
    {
        $paymentsTable = $this->fetchTable('Payments');
        $payment = $paymentsTable->find()
            ->where(['provider_transaction_id' => $intent->id, 'provider' => 'stripe'])
            ->first();

        if ($payment && $payment->status === 'pending') {
            $payment->status       = 'failed';
            $payment->raw_metadata = json_encode(
                is_object($intent) && method_exists($intent, 'toArray') ? $intent->toArray() : (array)$intent
            );
            $paymentsTable->save($payment);
        }
    }
}
