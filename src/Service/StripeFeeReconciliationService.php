<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Log\Log;
use Cake\ORM\TableRegistry;

/**
 * Ask the payment provider what each Stripe payment cost, and record it.
 *
 * The fee is not part of a charge: it lives on the balance transaction behind it, and Stripe takes
 * a couple of seconds to attach that. Anything asking sooner is told nothing, which for a long time
 * was every path this application had -- so payments were written with no fee and a command was the
 * only thing that ever filled one in. That is fixed at the source now; this remains the sweep for
 * whatever still slipped through: a webhook that never arrived, a provider that was unreachable at
 * the time, a payment imported from somewhere else.
 *
 * Extracted from the command so the same work can be started from the admin screens. A treasurer
 * closing the books should not need a shell.
 */
class StripeFeeReconciliationService
{
    /**
     * Payments looked at in one pass.
     *
     * Each one is a separate call to the provider, so an unbounded sweep is a slow request and a
     * lot of API traffic. The next pass goes on from where this one stopped (`next`): a payment the
     * provider cannot account for keeps its place in the list, so starting over would meet the same
     * ones for ever.
     */
    public const DEFAULT_LIMIT = 100;

    /** As many, and as long, as somebody waits for on a page. */
    public const PAGE_LIMIT = 25;
    public const PAGE_SECONDS = 20;

    /**
     * Look at every Stripe payment that has no fee (or, with $all, every one of them).
     *
     * @param bool $dryRun Report what would change and write nothing.
     * @param bool $all Re-check payments that already carry a fee, not just the ones missing one.
     * @param int $limit How many payments to look at in this pass.
     * @param string|null $after The payment the last pass ended on, to go on from it.
     * @param int|null $seconds Stop sooner once this long has gone by.
     * @return array{
     *     checked: int, costed: int, unknown: int, cleared: int, total: float,
     *     remaining: int, next: ?string, rows: list<array{id: string, reference: string, before: float|null,
     *     after: float|null, amount: float, outcome: string}>, error: ?string
     * }
     */
    public function run(
        bool $dryRun = true,
        bool $all = false,
        int $limit = self::DEFAULT_LIMIT,
        ?string $after = null,
        ?int $seconds = null,
    ): array {
        $started = microtime(true);
        $out = [
            'checked' => 0, 'costed' => 0, 'unknown' => 0, 'cleared' => 0,
            'total' => 0.0, 'remaining' => 0, 'next' => null, 'rows' => [], 'error' => null,
        ];

        $stripe = new StripeService();
        if (!$stripe->isConfigured()) {
            $out['error'] = (string)__('The payment provider is not configured, so there is nothing to ask.');

            return $out;
        }

        $payments = TableRegistry::getTableLocator()->get('Payments');
        $query    = $payments->find()
            ->where([
                'Payments.provider' => 'stripe',
                // A test meet's payments are the sandbox's: the live account knows nothing of them.
                'Payments.is_test' => false,
                'Payments.direction' => 'inbound',
                'Payments.status' => 'succeeded',
                'Payments.provider_transaction_id !=' => '',
            ])
            ->orderBy(['Payments.created' => 'ASC', 'Payments.id' => 'ASC']);

        if (!$all) {
            // A zero here is almost always "never asked" rather than a genuinely free payment,
            // which Stripe does not offer.
            $query->where(['OR' => ['Payments.fee IS' => null, 'Payments.fee' => 0]]);
        }

        $last = $after !== null ? $payments->find()->where(['Payments.id' => $after])->first() : null;
        if ($last !== null) {
            $query->where(['OR' => [
                'Payments.created >' => $last->get('created'),
                ['Payments.created' => $last->get('created'), 'Payments.id >' => $after],
            ]]);
        }

        $out['remaining'] = $query->count();
        $rows = $query->limit($limit)->all()->toList();

        foreach ($rows as $payment) {
            if ($seconds !== null && $out['checked'] > 0 && microtime(true) - $started > $seconds) {
                break;
            }
            $out['next'] = (string)$payment->get('id');
            $reference = (string)$payment->provider_transaction_id;
            $before    = $payment->fee === null ? null : (float)$payment->fee;
            $out['checked']++;

            // One attempt: these are charges from hours or days ago, so the balance transaction has
            // long existed and a null here is a real failure rather than impatience.
            $settlement = $stripe->feeForCharge($reference);

            if ($settlement === null) {
                $out['unknown']++;

                /*
                 * Demote a false zero to an honest unknown -- and nothing else.
                 *
                 * Clearing any fee it could not confirm is a way to lose real data. Point this at a
                 * provider account that does not hold these charges -- a sandbox key against live
                 * charges, which is exactly what a developer copy has -- and every charge answers
                 * "no such charge". One pass would then erase every fee there is.
                 */
                $clears = $before !== null && $before === 0.0;
                if ($clears) {
                    $out['cleared']++;
                    if (!$dryRun) {
                        $payment->fee = null;
                        $payments->save($payment);
                    }
                }

                $out['rows'][] = [
                    'id' => (string)$payment->id,
                    'reference' => $reference,
                    'before' => $before,
                    'after' => $clears ? null : $before,
                    'amount' => (float)$payment->amount,
                    'outcome' => $clears ? 'cleared' : 'unknown',
                ];

                continue;
            }

            $fee = round($settlement['fee'], 2);
            $out['costed']++;
            $out['total'] = round($out['total'] + $fee, 2);

            if (!$dryRun) {
                $payment->fee = $fee;
                // Keep the settlement itself, so a payment costed here is as well evidenced as one
                // costed at the till.
                $payment->raw_metadata = json_encode($settlement['raw'] ?? null);
                $payments->save($payment);
            }

            $out['rows'][] = [
                'id' => (string)$payment->id,
                'reference' => $reference,
                'before' => $before,
                'after' => $fee,
                'amount' => (float)$settlement['amount'],
                'outcome' => $before === $fee ? 'unchanged' : 'costed',
            ];
        }

        if ($out['checked'] >= $out['remaining']) {
            $out['next'] = null;
        }

        if (!$dryRun && $out['costed'] > 0) {
            Log::info(sprintf(
                '[Stripe] Fee reconciliation costed %d payment(s) totalling %.2f in fees; %d left unknown.',
                $out['costed'],
                $out['total'],
                $out['unknown'],
            ));
        }

        return $out;
    }
}
