<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Plugin;
use Cake\Http\ServerRequest;
use Cake\I18n\Number;
use Feedback\Service\Classifier;
use Feedback\Service\SystemReport;
use Throwable;

/**
 * Payment trouble nobody would otherwise hear about, filed as a *Payment* report in triage.
 *
 * Every case here was already detected and written to a log; nobody reads the log. They all happen
 * inside Stripe's webhook, with nobody signed in and nobody watching, which is why they cannot go
 * through the crash capture: the webhook catches its own exceptions so Stripe will retry.
 *
 * Each report is about one thing, named in its subject -- a charge, a refund, a dispute, a place in
 * the code -- so Stripe's retries and redeliveries add occurrences to it instead of new reports.
 *
 * Deliberately not here: a declined card (the member's bank said no, which is not a fault in the
 * site) and a fee Stripe has not attached yet (`audit_refunds` and the fee reconciliation catch up
 * with those). Stripe object ids are written in full: they are references, not secrets, and the
 * one thing triage needs to find the charge in the Stripe dashboard. Never a card detail, a key, or
 * a word of what Stripe was sent.
 */
final class PaymentProblems
{
    /** `payment_intent.succeeded` for a charge no payment here records, after the retries. */
    public static function unmatchedCharge(
        string $intentId,
        ?string $chargeId,
        ?int $amountCents,
        ?string $currency,
        ?ServerRequest $request = null,
    ): ?int {
        return self::file(
            'unmatched_charge:' . $intentId,
            __('Stripe charge with no payment here: {0}', $chargeId ?? $intentId),
            __(
                'Stripe took {0} (payment {1}, charge {2}) and no payment in this application records it. '
                    . 'Usually the member paid and then closed the page before it came back to the site, '
                    . 'so whatever they paid for was never recorded. Find the charge in the Stripe dashboard, '
                    . 'work out who paid and for what, and record it by hand. '
                    . 'A charge somebody made in the dashboard itself also lands here; decline those.',
                self::money($amountCents, $currency),
                $intentId,
                $chargeId ?? '—',
            ),
            null,
            $request,
        );
    }

    /** `charge.refunded` for a charge no payment here records. */
    public static function unmatchedRefund(string $chargeId, ?ServerRequest $request = null): ?int
    {
        return self::file(
            'unmatched_refund:' . $chargeId,
            __('Stripe refund on a charge with no payment here: {0}', $chargeId),
            __(
                'Stripe refunded charge {0}, and no payment in this application holds that charge, '
                    . 'so the books could not be corrected. If the charge was a payment for the club, '
                    . 'it was never recorded here; see the Stripe dashboard.',
                $chargeId,
            ),
            null,
            $request,
        );
    }

    /** A chargeback opened on a charge no payment here records. */
    public static function unmatchedDispute(
        string $disputeId,
        string $reason,
        string $chargeId,
        ?int $amountCents,
        ?string $currency,
        ?ServerRequest $request = null,
    ): ?int {
        return self::file(
            'unmatched_dispute:' . $disputeId,
            __('Chargeback on a charge with no payment here: {0}', $disputeId),
            __(
                'A cardholder’s bank opened dispute {0} ({1}) for {2} on charge {3}, and no payment in '
                    . 'this application holds that charge. The money and Stripe’s dispute fee leave the '
                    . 'club’s account either way. Answer the dispute in the Stripe dashboard before its '
                    . 'deadline, and record the loss by hand.',
                $disputeId,
                $reason,
                self::money($amountCents, $currency),
                $chargeId,
            ),
            null,
            $request,
        );
    }

    /** A refund the books count as made has failed at the member's bank. */
    public static function refundFailed(
        string $refundId,
        ?string $failureReason,
        ?string $paymentId,
        ?string $chargeId,
        ?int $amountCents,
        ?string $currency,
        ?ServerRequest $request = null,
    ): ?int {
        return self::file(
            'refund_failed:' . $refundId,
            __('Refund failed at the bank: {0}', $refundId),
            __(
                'Refund {0} of {1} on charge {2} failed ({3}). The money is back in the club’s Stripe '
                    . 'balance and the member has not been repaid. {4} '
                    . 'Contact the member to arrange the refund another way.',
                $refundId,
                self::money($amountCents, $currency),
                $chargeId ?? '—',
                $failureReason ?? __('no reason given'),
                $paymentId !== null
                    ? __('The books here still show payment {0} as refunded.', $paymentId)
                    : __('No payment in this application holds the charge.'),
            ),
            null,
            $request,
        );
    }

    /** The webhook handler threw, so Stripe is retrying an event the site cannot process. */
    public static function handlerFailed(string $eventType, Throwable $e, ?ServerRequest $request = null): ?int
    {
        return self::file(
            // Where it broke, not what it said: a message often carries an id, and one fault
            // should be one report however many charges it meets.
            sprintf('handler_error:%s:%s:%s:%d', $eventType, $e::class, basename($e->getFile()), $e->getLine()),
            __('Stripe webhook failed on {0}', $eventType),
            __(
                'The site could not process a {0} event from Stripe and answered with an error, so Stripe '
                    . 'will keep sending it for up to three days. Until it is fixed, whatever that event '
                    . 'should have recorded is missing from the books.',
                $eventType,
            ),
            $e,
            $request,
        );
    }

    /** Stripe sent an event and its signature did not verify. */
    public static function signatureRejected(?ServerRequest $request = null): ?int
    {
        return self::file(
            'signature_rejected',
            __('Stripe webhook signature rejected'),
            __(
                'Stripe sent an event and the site refused it because its signature did not verify. '
                    . 'Almost always the webhook signing secret in Site Settings → Payments no longer matches '
                    . 'the endpoint in the Stripe dashboard. Until it does, every payment, refund and '
                    . 'chargeback event is refused and none of them reaches the books.',
            ),
            null,
            $request,
        );
    }

    /** The page a member returns to after paying could not confirm the payment with Stripe. */
    public static function returnUnverified(string $paymentId, Throwable $e, ?ServerRequest $request = null): ?int
    {
        return self::file(
            'return_unverified:' . $e::class,
            __('Payment could not be confirmed with Stripe'),
            __(
                'A member came back from paying, and the site could not ask Stripe whether payment {0} '
                    . 'went through. They may have seen their payment as unconfirmed. The webhook usually '
                    . 'settles it a moment later; if the payment is still pending, check it in Stripe.',
                $paymentId,
            ),
            $e,
            $request,
        );
    }

    /**
     * The test payment at container start (or from the settings page) failed.
     *
     * Subject is the step, so a probe failing the same way at every restart is one report with an
     * occurrence per restart, and a different failure is a different report.
     *
     * @param array $result What StripeProbe::run() returned.
     */
    public static function probeFailed(array $result): ?int
    {
        $error = $result['error'] ?? null;
        $said = $error === null
            ? __('The test key is not a test-mode secret key, so no request was made.')
            : trim(sprintf(
                '%s%s: %s%s',
                $error['class'],
                $error['httpStatus'] !== null ? ' (HTTP ' . $error['httpStatus'] . ')' : '',
                $error['message'],
                $error['requestId'] !== null ? ' [' . $error['requestId'] . ']' : '',
            ));

        return self::file(
            'stripe_probe:' . ($result['failedStep'] ?? 'unknown'),
            __('Stripe test payment failed at "{0}"', $result['failedStep'] ?? '?'),
            __(
                'The site made a test-mode payment the way a member\'s payment is made, and it failed at '
                    . 'step "{0}". Stripe said: {1}. A failure at "create" usually means Stripe no longer '
                    . 'accepts what the site sends (API version {2}, stripe-php {3}), and members\' card '
                    . 'payments are probably failing the same way. No money moved: this used the test key.',
                $result['failedStep'] ?? '?',
                $said,
                $result['apiVersion'] ?? '?',
                $result['sdkVersion'] ?? '?',
            ),
            $result['exception'] ?? null,
            null,
        );
    }

    /**
     * Stripe payments have been recorded and no webhook event has verified since before they were.
     *
     * Stripe confirms every payment with an event; payments recorded while none arrive means the
     * events are being refused or never sent. The usual cause is a signing secret that no longer
     * matches, which is the one thing nothing can ask Stripe about.
     */
    public static function webhookSilent(int $payments, ?int $lastVerifiedAt): ?int
    {
        $summary = $lastVerifiedAt === null
            ? __(
                '{0} Stripe payment(s) were recorded over the last day, and no webhook event has ever passed '
                    . 'verification. Refunds, chargebacks and fees all depend on those events. '
                    . 'Check the webhook in Site Settings → Payments, and the endpoint\'s recent deliveries '
                    . 'in the Stripe dashboard.',
                $payments,
            )
            : __(
                '{0} Stripe payment(s) were recorded over the last day, and no webhook event has passed '
                    . 'verification since {1}. Refunds, chargebacks and fees all depend on those events. '
                    . 'Check the webhook in Site Settings → Payments, and the endpoint\'s recent deliveries '
                    . 'in the Stripe dashboard.',
                $payments,
                date('Y-m-d H:i', $lastVerifiedAt),
            );

        return self::file('webhook_silent', __('Stripe webhook events have stopped arriving'), $summary, null, null);
    }

    private static function file(
        string $subject,
        string $title,
        string $summary,
        ?Throwable $e,
        ?ServerRequest $request,
    ): ?int {
        if (!Plugin::isLoaded('Feedback')) {
            return null;
        }

        return SystemReport::file(Classifier::PAYMENT, $subject, $title, $summary, $e, $request);
    }

    private static function money(?int $amountCents, ?string $currency): string
    {
        if ($amountCents === null) {
            return __('an unknown amount');
        }

        return Number::currency($amountCents / 100, strtoupper($currency ?: 'cad'));
    }
}
