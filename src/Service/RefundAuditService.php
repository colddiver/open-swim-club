<?php
declare(strict_types=1);

namespace App\Service;

use Cake\ORM\TableRegistry;

/**
 * Compare what the payment provider has sent back against what the books say.
 *
 * The two can disagree in both directions, and each direction means something different.
 *
 * A refund at the provider that is not recorded here is the serious one: the money has left the
 * club's account, the season still counts it as revenue, and the member still reads as paid. That
 * is how a $730 membership came to be refunded without the site ever knowing, and the only sign was
 * the refund button telling the next person who tried that it was already done.
 *
 * A refund recorded here that the provider has never heard of is rarer and usually innocent -- a
 * cheque written by hand and noted against a card payment -- but it is worth seeing, because the
 * alternative explanation is a refund that was recorded and never actually issued.
 *
 * Read-only on purpose. It reports; correcting is a decision, and there is a control for it on the
 * payment. `charge.refunded` should keep this empty now, so anything it finds is either older than
 * that webhook or a sign the webhook is not arriving.
 */
class RefundAuditService
{
    /** Cents of slack, so a rounding difference is not reported as a discrepancy. */
    private const TOLERANCE = 0.01;

    /**
     * @param int $limit How many payments to examine, newest first.
     * @return array{
     *     checked: int, unreachable: int, agreed: int,
     *     findings: list<array{payment: string, user: string, amount: float, atProvider: float,
     *     onBooks: float, difference: float, kind: string, reference: string}>,
     *     error: ?string
     * }
     */
    public function run(int $limit = 500): array
    {
        $out = ['checked' => 0, 'unreachable' => 0, 'agreed' => 0, 'findings' => [], 'error' => null];

        $stripe = new StripeService();
        if (!$stripe->isConfigured()) {
            $out['error'] = (string)__('The payment provider is not configured, so there is nothing to ask.');

            return $out;
        }

        $ledger = new RefundService();
        $payments = TableRegistry::getTableLocator()->get('Payments');
        $query    = $payments->find()
            ->contain(['Users'])
            ->where([
                'Payments.provider' => 'stripe',
                // A test meet's payments are the sandbox's: the live account knows nothing of them.
                'Payments.is_test' => false,
                'Payments.direction' => 'inbound',
                'Payments.status' => 'succeeded',
                'Payments.provider_transaction_id !=' => '',
            ])
            ->orderBy(['Payments.created' => 'DESC'])
            ->limit($limit);

        /** @var \App\Model\Entity\Payment $payment */
        foreach ($query->all() as $payment) {
            $charge = $stripe->chargeFor((string)$payment->provider_transaction_id);
            $refunds = $charge === null ? null : $stripe->refundsForCharge($charge);
            if ($refunds === null) {
                // Could not ask. Counted separately rather than reported as agreement, because
                // "we did not check" and "we checked and it was fine" are not the same answer.
                $out['unreachable']++;

                continue;
            }

            $out['checked']++;

            // The same two figures RefundService compares when it records what is missing.
            $atProvider = round(array_sum(array_column(RefundService::movedMoney($refunds), 'amount')), 2);
            $onBooks = round((float)$ledger->refundsOnBooks($payment)->all()->sumOf('amount'), 2);

            $difference = round($atProvider - $onBooks, 2);
            if (abs($difference) <= self::TOLERANCE) {
                $out['agreed']++;

                continue;
            }

            $out['findings'][] = [
                'payment' => (string)$payment->id,
                'user' => (string)($payment->user->full_name ?? __('unknown')),
                'amount' => (float)$payment->amount,
                'atProvider' => $atProvider,
                'onBooks' => $onBooks,
                'difference' => $difference,
                'kind' => $difference > 0 ? 'missing_here' : 'missing_at_provider',
                'reference' => $charge,
            ];
        }

        return $out;
    }
}
