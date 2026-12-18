<?php
declare(strict_types=1);

namespace App\Controller;

use App\Lib\PaymentRefusedException;
use App\Lib\PaymentRowNotReadyException;
use App\Model\Entity\Payment;
use App\Service\Checkout\CardCheckouts;
use App\Service\MeetEntries\ClubEntryPayments;
use App\Service\MeetEntries\TestMeets;
use App\Service\PaymentProblems;
use App\Service\PaymentReturn;
use App\Service\RefundService;
use App\Service\SandboxStripe;
use App\Service\StripeHealth;
use App\Service\StripeService;
use App\Service\StripeWebhookSources;
use Cake\Log\Log;
use RuntimeException;

/**
 * Public PaymentsController — Stripe payment flow.
 *
 * webhook()        POST /payments/webhook          Receive Stripe events (no CSRF, no auth).
 * webhookSandbox() POST /payments/webhook/sandbox  The sandbox's, for test meets on a live site.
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
        $this->Authentication->allowUnauthenticated(['webhook', 'webhookSandbox']);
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
        $this->_receive(new StripeService(), false);
    }

    // ── POST /payments/webhook/sandbox ────────────────────────────────────────

    /**
     * Receive the sandbox's events: the test meets' payments, on a site whose own keys are live.
     *
     * Its own address, with its own signing secret, because the provider keeps the two modes apart:
     * an endpoint registered with test keys hears only test events, and signs them with a secret of
     * its own. The handling is the ordinary webhook's, on SandboxStripe, so a rehearsal is settled,
     * refunded and charged back the way a member's payment is.
     *
     * Only for what is a rehearsal here. The provider sends every test event of the account to every
     * test endpoint, so this also hears the probe, a developer's copy of the site and anything else
     * made in test mode: those are acknowledged and left alone, never reported or asked for again.
     * And a test event never touches a real checkout or payment, whatever it names.
     */
    public function webhookSandbox(): void
    {
        $this->_receive(SandboxStripe::own(), true);
    }

    /** Verify an event at either address, and act on it. */
    private function _receive(StripeService $stripe, bool $sandbox): void
    {
        $this->request->allowMethod(['post']);
        $this->disableAutoRender();
        $this->Authorization->skipAuthorization();

        $payload   = (string)$this->request->getBody();
        $sigHeader = $this->request->getHeaderLine('Stripe-Signature');

        try {
            $event = $stripe->constructWebhookEvent($payload, $sigHeader);
            StripeHealth::recordDelivery(true, $sandbox);
        } catch (\Stripe\Exception\SignatureVerificationException $e) {
            $this->response = $this->response->withStatus(400)->withStringBody('Invalid signature.');
            if ($sandbox) {
                // A rehearsal's events, refused: the settings page says when, and nobody else needs to.
                if (StripeWebhookSources::sent($this->request)) {
                    StripeHealth::recordDelivery(false, true);
                    Log::warning('[Stripe] Sandbox webhook signature failure: ' . $e->getMessage());
                }

                return;
            }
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

        // The sandbox address is test mode whatever keys it has, and acts only on rehearsals.
        $ignored = StripeService::ignoredEventReason($event, $sandbox ? 'test' : $stripe->secretKeyMode())
            ?? ($sandbox ? $this->_notARehearsal($event) : null);
        if ($ignored !== null) {
            // Acknowledged, so the provider stops sending it, and otherwise left alone.
            Log::info(sprintf('[Stripe] Webhook %s %s ignored: %s.', $event->type, $event->id, $ignored));
            $this->response = $this->_json(['received' => true, 'ignored' => $ignored]);

            return;
        }

        try {
            match ($event->type) {
                'payment_intent.succeeded'
                    => $this->_handlePaymentIntentSucceeded($event->data->object, $stripe, $sandbox),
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
             * automatically: the event found nothing, said "received", and never came again. A payment
             * is now delivered from here when it can be, so what is left is a refund that beats its
             * payment, and a payment for something that has changed since.
             *
             * A 5xx puts it on Stripe's retry schedule, which is measured in minutes -- long past
             * the moment the row appears and the balance transaction with it.
             */
            Log::warning('[Stripe] ' . $e->getMessage() . ' — asking Stripe to retry.');
            $this->response = $this->_json(['error' => 'not_ready', 'retry' => true], 503);

            return;
        } catch (\Throwable $e) {
            // Processing failed — return 5xx so Stripe retries (handlers are
            // idempotent, so a retry is safe). Never leak an HTML error page.
            Log::error('[Stripe] Webhook handler error for ' . $event->type . ': ' . $e->getMessage());
            // Caught here, so the crash capture never sees it; this is how triage does.
            PaymentProblems::handlerFailed((string)$event->type, $e, $this->request);
            $this->response = $this->_jsonError('processing_failed', 500);
            return;
        }

        $this->response = $this->_json(['received' => true]);
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    /**
     * A card payment has been made.
     *
     * What it paid for may be delivered and in the books already, by the browser that came back; then
     * all that is left is the processor's fee, when it was not known yet. Or that browser never came
     * back, and this is the only word of it there will be: then it is delivered from here.
     */
    private function _handlePaymentIntentSucceeded(object $intent, StripeService $stripe, bool $sandbox = false): void
    {
        $chargeId = StripeService::chargeIdOf($intent);
        $payment = $this->_paymentHolding((string)$intent->id, $chargeId);
        if ($payment !== null) {
            // A rehearsal's fee is the sandbox's, and is not asked for (SandboxStripe::feeForCharge()).
            if ($payment->fee === null && !$payment->is_test) {
                $this->_fillInFee($payment, (string)$intent->id, $chargeId, $stripe);
            }

            return;
        }
        if ($this->_settle($intent)) {
            return;
        }
        if ($sandbox) {
            // A rehearsal that no longer pays for what it was for: its test meet changed, or ended.
            // Nobody is owed anything, so it is not asked for again, nor reported.
            Log::info(sprintf('[Stripe] Sandbox payment %s settled nothing.', $intent->id));

            return;
        }

        /*
         * Money for something that is not there to be paid for: an entry changed after its price was
         * agreed, one paid another way meanwhile, or a charge made in the processor's dashboard.
         *
         * Bounded by the event's own age. A young one deserves another go, since what it is for may be
         * put back as it was; retrying an old one for three days would be noise, and somebody has to
         * be told.
         */
        $ageSeconds = time() - (int)($intent->created ?? time());
        if ($ageSeconds < self::WEBHOOK_RETRY_WINDOW) {
            throw new PaymentRowNotReadyException(sprintf(
                'payment_intent.succeeded matched no payment row (intent %s, charge %s, %ds old)',
                $intent->id,
                $chargeId,
                $ageSeconds,
            ));
        }

        Log::warning(sprintf(
            '[Stripe] payment_intent.succeeded matched no payment row (intent %s, charge %s) and '
                . 'is %ds old — giving up; this charge has no payment in this application.',
            $intent->id,
            $chargeId,
            $ageSeconds,
        ));
        PaymentProblems::unmatchedCharge(
            (string)$intent->id,
            $chargeId,
            isset($intent->amount) ? (int)$intent->amount : null,
            isset($intent->currency) ? (string)$intent->currency : null,
            $this->request,
        );
    }

    /** Deliver what a payment is for. False when it is not for anything here, or not for what it costs. */
    private function _settle(object $intent): bool
    {
        try {
            if ((new CardCheckouts())->settle($intent) !== null) {
                return true;
            }
        } catch (PaymentRefusedException) {
            // Logged where it was refused. Recorded in the meantime is as good as delivered.
            return PaymentReturn::isRecorded((string)$intent->id, StripeService::chargeIdOf($intent));
        }

        // A club entry, paid through its link.
        return (new ClubEntryPayments())->settleFromWebhook($intent);
    }

    /**
     * Why a verified sandbox event is none of this site's business, or null when it is a rehearsal's.
     *
     * A rehearsal is a checkout started for a test meet, a club entry of one paid through its link,
     * or a payment marked as a test. A real checkout or payment named by a test event is refused and
     * logged: the ids are the provider's and never cross modes, so somebody made that happen.
     */
    private function _notARehearsal(object $event): ?string
    {
        $object = $event->data->object;
        // A charge or an intent names itself; a refund or a dispute names the charge and its intent.
        $own = (string)($object->id ?? '');
        $ids = array_values(array_filter(
            [
                preg_match('/^(?:pi|ch)_/', $own) ? $own : null,
                self::_idOf($object->charge ?? null),
                self::_idOf($object->payment_intent ?? null),
                $event->type === 'payment_intent.succeeded' ? StripeService::chargeOf($object) : null,
            ],
            fn(?string $id): bool => $id !== null && $id !== '',
        ));
        $real = 'a real payment here';

        if ($event->type === 'payment_intent.succeeded') {
            $checkout = (new CardCheckouts())->startedBy((string)$object->id);
            if ($checkout !== null) {
                if (!$checkout->is_test) {
                    Log::error(sprintf(
                        '[Stripe] Sandbox event %s names checkout %d, which is real.',
                        $event->id,
                        $checkout->id,
                    ));
                }

                return $checkout->is_test ? null : $real;
            }
        }
        $payment = $ids === [] ? null : $this->_paymentHolding(...$ids);
        if ($payment !== null) {
            if (!$payment->is_test) {
                Log::error(sprintf(
                    '[Stripe] Sandbox event %s names payment %s, which is real.',
                    $event->id,
                    $payment->id,
                ));
            }

            return $payment->is_test ? null : $real;
        }
        $registrationId = (string)PaymentReturn::metadata($object, ClubEntryPayments::METADATA_KEY);
        if (
            $event->type === 'payment_intent.succeeded'
            && $registrationId !== ''
            && TestMeets::registrationIsTest($registrationId)
        ) {
            return null;
        }

        return 'not a rehearsal on this site';
    }

    /** An id the provider sent alone or inside the object it names. */
    private static function _idOf(mixed $reference): ?string
    {
        return is_string($reference) ? $reference : (is_object($reference) ? ($reference->id ?? null) : null);
    }

    /** The payment received that a processor's intent or charge is in the books as. */
    private function _paymentHolding(?string ...$ids): ?Payment
    {
        $payment = $this->fetchTable('Payments')->find('byProcessorId', ...$ids)->first();

        return $payment instanceof Payment ? $payment : null;
    }

    /**
     * Record what the processor kept of a payment, which it did not know yet when the payment was
     * recorded. Never the amount: the row says what was paid for what, and this only what it cost.
     */
    private function _fillInFee(Payment $payment, string $intentId, string $chargeId, StripeService $stripe): void
    {
        // Three attempts, as the flows make: this arrives about a second after the card clears, and the
        // fee is known after about 2.7. Nobody is waiting on a webhook.
        $settlement = $stripe->feeForCharge($chargeId, 3);
        if ($settlement === null) {
            // Left null, not zero: a fee of zero is a claim that the payment cost the club nothing.
            Log::warning(sprintf(
                '[Stripe] No fee available for charge %s (payment %s); fee left unknown.',
                $chargeId,
                $payment->id,
            ));

            return;
        }
        $payment->patch([
            'fee' => $settlement['fee'],
            // The settlement, not the intent: it is what makes the recorded figures checkable later.
            'raw_metadata' => json_encode($settlement['raw']),
            'provider_transaction_id' => $chargeId,
            // The other id stays known, for whatever kept that one.
            'provider_payment_intent_id' => $payment->provider_payment_intent_id ?? $intentId,
        ], ['guard' => false]);
        $this->fetchTable('Payments')->saveOrFail($payment);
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
        $intentId = is_string($charge->payment_intent ?? null)
            ? $charge->payment_intent
            : ($charge->payment_intent->id ?? null);

        $payment = $this->_paymentHolding($charge->id ?? null, $intentId);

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

        if (!$chargeId && !$intentId) {
            return;
        }

        $payment = $this->_paymentHolding($chargeId, $intentId);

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
        $intentId = is_string($dispute->payment_intent ?? null)
            ? $dispute->payment_intent
            : ($dispute->payment_intent->id ?? null);

        if (!$chargeId) {
            return;
        }

        $payment = $this->_paymentHolding($chargeId, $intentId);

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
}
