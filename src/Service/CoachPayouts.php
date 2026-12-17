<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\AlreadyPaidException;
use App\Model\Entity\ClubCoach;
use App\Model\Entity\Payment;
use Cake\I18n\Date;
use Cake\Log\Log;
use Cake\ORM\Locator\LocatorAwareTrait;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\IdempotencyException;
use Stripe\Transfer;
use Throwable;

/**
 * Paying a coach for practices they have coached.
 *
 * What is being paid is written down before any money leaves: the payment, what it covers, the
 * practices marked paid and the season's expense, all of it or nothing. Sent the other way round, a
 * failure after the transfer left the club paying for practices that still read as owed, and the next
 * press paid them again.
 *
 * A transfer then ends one of three ways. Done: the payment is `succeeded`. Refused: nothing left, and
 * what was written is taken back. No answer: nobody knows, so the payment stays `pending` and its
 * practices stay paid, until finish() asks. The transfer carries the payment's id as its idempotency
 * key, so asking again, however often, sends the money once.
 */
class CoachPayouts
{
    use LocatorAwareTrait;

    private StripeService $stripe;

    public function __construct(?StripeService $stripe = null)
    {
        $this->stripe = $stripe ?? new StripeService();
    }

    /**
     * @param \App\Model\Entity\ClubCoach $coach With their user.
     * @param array<string, int> $cents What each practice pays, by the coach's assignment to it.
     * @param string $method 'stripe_connect' sends the money; any other says the club pays it itself.
     * @param array{expenseTypeId: int, notes?: ?string, actorId?: ?string} $details
     * @return \App\Model\Entity\Payment `succeeded`, or `pending` when the processor gave no answer.
     * @throws \App\Lib\AlreadyPaidException When somebody else has paid for one of them.
     * @throws \Stripe\Exception\ApiErrorException When the processor refused. Nothing is recorded.
     */
    public function pay(ClubCoach $coach, array $cents, string $method, array $details): Payment
    {
        $payment = $this->record($coach, $cents, $method, $details);

        return $method === 'stripe_connect' ? $this->send($payment) : $payment;
    }

    /**
     * Settle a payout whose answer never came: it was sent, or it is sent now.
     *
     * @throws \Stripe\Exception\ApiErrorException When the processor refused. The payout is taken back.
     */
    public function finish(Payment $payment): Payment
    {
        if ($payment->status !== 'pending') {
            return $payment;
        }
        // The key is only remembered for a day or so; the processor's own list of transfers is not.
        try {
            $sent = $this->stripe->transferInGroup($this->name($payment));
        } catch (Throwable $e) {
            Log::warning('[CoachPayouts] Could not ask about payment ' . $payment->id, ['exception' => $e]);

            return $payment;
        }

        return $sent !== null ? $this->settle($payment, $sent) : $this->send($payment);
    }

    /**
     * @param array<string, int> $cents
     * @param array{expenseTypeId: int, notes?: ?string, actorId?: ?string} $details
     */
    private function record(ClubCoach $coach, array $cents, string $method, array $details): Payment
    {
        $payments = $this->fetchTable('Payments');
        $practices = $this->fetchTable('ClubCoachesSeasonPractices');
        $isTransfer = $method === 'stripe_connect';

        return $payments->getConnection()->transactional(function () use (
            $coach,
            $cents,
            $method,
            $details,
            $payments,
            $practices,
            $isTransfer,
        ): Payment {
            // Held until the end: whoever pays for one of these at the same moment waits here, and
            // then finds it paid.
            $owed = $practices->find()
                ->where([
                    'ClubCoachesSeasonPractices.id IN' => array_keys($cents),
                    'ClubCoachesSeasonPractices.is_paid' => false,
                ])
                ->orderBy(['ClubCoachesSeasonPractices.id' => 'ASC'])
                ->epilog('FOR UPDATE')
                ->all()
                ->toList();
            if (count($owed) !== count($cents)) {
                throw new AlreadyPaidException();
            }

            $actorId = $details['actorId'] ?? null;
            $total = array_sum($cents);
            $payee = $coach->user;
            /** @var \App\Model\Entity\Payment $payment */
            $payment = $payments->newEntity([
                // The type mirrors how the money moved, as PaymentLedgerService's does.
                'payment_type_id' => $this->fetchTable('PaymentTypes')->idForCode($isTransfer ? 'stripe' : $method),
                'user_id' => $payee->id,
                'direction' => 'outbound',
                'amount' => $total / 100,
                'fee' => 0,
                'provider' => $method,
                // 'manual' is what this application writes wherever the club moved the money itself.
                'provider_transaction_id' => $isTransfer ? '' : 'manual',
                'provider_payout_account_id' => $isTransfer ? $payee->provider_payout_account_id : null,
                'status' => $isTransfer ? 'pending' : 'succeeded',
                'notes' => $details['notes'] ?? null,
                // What finish() needs to ask for exactly the same transfer, and takeBack() to undo.
                'raw_metadata' => $isTransfer ? json_encode([
                    'currency' => StripeService::currency(),
                    'coach_id' => (string)$coach->id,
                    'season_id' => (string)$coach->season_id,
                    'fees_before' => array_column(
                        array_map(fn($a): array => [(string)$a->get('id'), $a->get('coach_fee')], $owed),
                        1,
                        0,
                    ),
                ]) : null,
            ]);
            $payments->saveOrFail($payment->patch(
                ['created_by' => $actorId, 'modified_by' => $actorId],
                ['guard' => false],
            ));

            $items = $this->fetchTable('PaymentItems');
            foreach ($owed as $assignment) {
                $amount = $cents[(string)$assignment->get('id')] / 100;
                $items->saveOrFail($items->newEntity([
                    'payment_id' => $payment->id,
                    'model' => 'ClubCoachesSeasonPractices',
                    'foreign_key' => (string)$assignment->get('id'),
                    'amount' => $amount,
                ]));
                $practices->saveOrFail($assignment->patch(
                    ['is_paid' => true, 'coach_fee' => $amount],
                    ['guard' => false],
                ));
            }
            $this->bookExpense($coach, $payment, $total / 100, count($owed), $details['expenseTypeId'], $actorId);

            return $payment;
        });
    }

    private function bookExpense(
        ClubCoach $coach,
        Payment $payment,
        float $amount,
        int $practices,
        int $typeId,
        ?string $actorId,
    ): void {
        $expenses = $this->fetchTable('ClubExpenses');
        $type = $this->fetchTable('ClubExpenseTypes')->find('translations')
            ->where(['ClubExpenseTypes.id' => $typeId])
            ->firstOrFail();
        /** @var \App\Model\Entity\ClubExpense $expense */
        $expense = $expenses->newEntity([
            'model' => 'Seasons',
            'foreign_key' => (string)$coach->season_id,
            'club_expense_type_id' => $typeId,
            'payment_id' => $payment->id,
            'amount' => $amount,
            'date' => Date::now()->format('Y-m-d'),
        ]);
        // Through translation() rather than set('_translations', [...]): the behaviour expects
        // translation entities, and raw arrays only survive the marshaller.
        foreach (['en' => 'practices', 'fr' => 'pratiques'] as $locale => $word) {
            $label = $type->get('_translations')[$locale]->name ?? $type->get('name') ?: 'Staff Payment';
            $expense->translation($locale)->set(
                'description',
                $label . ' — ' . $coach->user->get('full_name') . ' (' . $practices . ' ' . $word . ')',
            );
        }
        $expense->setDirty('_translations', true);
        $expenses->saveOrFail($expense->patch(
            ['created_by' => $actorId, 'modified_by' => $actorId],
            ['guard' => false],
        ));
    }

    private function send(Payment $payment): Payment
    {
        $about = (array)json_decode((string)$payment->raw_metadata, true);
        try {
            $transfer = $this->stripe->createTransfer(
                (int)round((float)$payment->amount * 100),
                (string)($about['currency'] ?? StripeService::currency()),
                (string)$payment->provider_payout_account_id,
                [
                    'coach_id' => (string)($about['coach_id'] ?? ''),
                    'season_id' => (string)($about['season_id'] ?? ''),
                    'user_id' => (string)$payment->user_id,
                    'payment_id' => $payment->id,
                ],
                $this->name($payment),
            );
        } catch (Throwable $e) {
            if ($e instanceof ApiErrorException && self::wasRefused($e)) {
                $this->takeBack($payment);

                throw $e;
            }
            Log::error('[CoachPayouts] No answer about the transfer for payment ' . $payment->id, ['exception' => $e]);

            return $payment;
        }

        return $this->settle($payment, $transfer);
    }

    /**
     * Whether the processor said no, as against not saying. A timeout, a fault of its own, or the same
     * transfer still being worked on (409) may all have sent the money.
     */
    private static function wasRefused(ApiErrorException $e): bool
    {
        $status = (int)$e->getHttpStatus();

        return $status >= 400 && $status < 500 && $status !== 409 && !$e instanceof IdempotencyException;
    }

    private function settle(Payment $payment, Transfer $transfer): Payment
    {
        $payments = $this->fetchTable('Payments');
        $payment->patch([
            'status' => 'succeeded',
            'provider_transaction_id' => (string)$transfer->id,
            'provider_transfer_id' => (string)$transfer->id,
            'provider_transfer_status' => 'transfer',
            'raw_metadata' => json_encode($transfer->toArray()),
        ]);
        if (!$payments->save($payment)) {
            // Still pending in the books, and finish() finds the transfer.
            Log::error(sprintf('[CoachPayouts] Transfer %s is not on payment %s', $transfer->id, $payment->id));
            $payment->set('status', 'pending');
        }

        return $payment;
    }

    /** Nothing left the club: the practices are owed again, and there was no payment and no expense. */
    private function takeBack(Payment $payment): void
    {
        $payments = $this->fetchTable('Payments');
        $payments->getConnection()->transactional(function () use ($payments, $payment): void {
            $locked = $payments->find()->where(['Payments.id' => $payment->id])->epilog('FOR UPDATE')->first();
            if ($locked === null || $locked->get('status') !== 'pending') {
                return;
            }
            $feesBefore = (array)(json_decode((string)$locked->get('raw_metadata'), true)['fees_before'] ?? []);
            $practices = $this->fetchTable('ClubCoachesSeasonPractices');
            $items = $this->fetchTable('PaymentItems');
            foreach ($items->find()->where(['payment_id' => $payment->id])->all() as $item) {
                $assignment = $practices->find()->where(['id' => $item->get('foreign_key')])->first();
                if ($assignment !== null) {
                    $practices->saveOrFail($assignment->patch(
                        ['is_paid' => false, 'coach_fee' => $feesBefore[$item->get('foreign_key')] ?? null],
                        ['guard' => false],
                    ));
                }
                $items->deleteOrFail($item);
            }
            $expenses = $this->fetchTable('ClubExpenses');
            foreach ($expenses->find()->where(['ClubExpenses.payment_id' => $payment->id])->all() as $expense) {
                $expenses->deleteOrFail($expense);
            }
            $payments->deleteOrFail($locked);
        });
    }

    /** What the processor knows this payout as: its idempotency key, and the group it is found by. */
    private function name(Payment $payment): string
    {
        return 'payout_' . $payment->id;
    }
}
