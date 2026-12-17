<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\LocalDate;
use App\Model\Entity\Payment;
use App\Service\MeetEntries\TestMeets;
use Cake\I18n\DateTime;
use Cake\I18n\Number;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use Cake\Utility\Text;

/**
 * The one place a payment or a refund becomes a row.
 *
 * Money used to be written in four different places, each with its own idea of
 * what to record, and the differences were not cosmetic: one captured the
 * processor's fee and three recorded a fee of zero, and the store-refund path
 * wrote no row at all -- it called Stripe, moved real money, and left the ledger
 * saying the member had never been refunded.
 *
 * Anything that takes money in or hands money back goes through here, so the
 * shape of a payment is decided once: the payment row, its polymorphic
 * payment_items, the audit columns, and -- for a refund -- the notice to the
 * person whose money it is.
 */
class PaymentLedgerService
{
    /**
     * Record money received.
     *
     * @param array{
     *   userId: ?string,
     *   amount: float,
     *   method: string,                  // payment type code: 'stripe'|'cash'|…
     *   items: array<int, array{model: string, foreign_key: string, amount: float}>,
     *   status?: string,
     *   providerTransactionId?: ?string,
     *   providerIntentId?: ?string,      // the card payment this records; one row each, by unique index
     *   fee?: ?float,                    // null = the processor could not tell us
     *   rawMetadata?: ?array,            // the processor's own settlement record
     *   notes?: ?string,
     *   actorId?: ?string,
     *   subjectLabel?: ?string,          // what the money was for, for the refund email
     *   refundedPaymentId?: ?string,
     *   refundReasonId?: ?int,
     *   isTest?: bool,                   // a test meet's; worked out from the items when not said
     * } $opts
     */
    public function record(array $opts): Payment
    {
        return $this->write('inbound', $opts);
    }

    /**
     * Record money handed back. Same shape as record(); the caller has already
     * moved the money (through Stripe or at the bank) by the time this is called.
     */
    public function refund(array $opts): Payment
    {
        return $this->write('outbound', $opts);
    }

    private function write(string $direction, array $opts): Payment
    {
        $payments     = TableRegistry::getTableLocator()->get('Payments');
        $itemsTable   = TableRegistry::getTableLocator()->get('PaymentItems');
        $paymentTypes = TableRegistry::getTableLocator()->get('PaymentTypes');

        $amount  = round((float)($opts['amount'] ?? 0), 2);
        $method  = (string)($opts['method'] ?? 'stripe');
        $userId  = $opts['userId'] ?? null;
        $actorId = $opts['actorId'] ?? $userId;

        // A fee that was never mentioned is a fee of zero -- cash and cheques cost
        // the club nothing to receive. An explicit null is different: it means the
        // processor was asked and could not say, and recording that as zero would
        // quietly understate what the club actually paid to be paid.
        $fee = array_key_exists('fee', $opts)
            ? ($opts['fee'] === null ? null : round((float)$opts['fee'], 2))
            : 0.0;

        $payment = $payments->newEntity([
            'payment_type_id'          => $paymentTypes->idForCode($method),
            'user_id'                  => $userId,
            'direction'                => $direction,
            'amount'                   => $amount,
            'fee'                      => $fee,
            'provider'                 => $method,
            'provider_transaction_id'  => (string)($opts['providerTransactionId'] ?? ''),
            'provider_payment_intent_id' => $opts['providerIntentId'] ?? null,
            'status'                   => (string)($opts['status'] ?? 'succeeded'),
            'notes'                    => $opts['notes'] ?? null,
            // Kept verbatim so the figures above can be re-derived, or argued
            // with, without another round trip to the processor.
            'raw_metadata'             => isset($opts['rawMetadata'])
                ? json_encode($opts['rawMetadata'])
                : null,
            'refunded_payment_id'      => $opts['refundedPaymentId'] ?? null,
            'payment_refund_reason_id' => $opts['refundReasonId'] ?? null,
        ]);
        // A form that names the payment it makes can be sent twice and still make one.
        $payment->set('id', $opts['id'] ?? Text::uuid(), ['guard' => false]);
        // Money for a test meet is recorded like any other, so the test is real, and marked so that
        // every figure leaves it out. A refund is marked as the payment it gives back.
        $payment->set('is_test', $opts['isTest'] ?? TestMeets::paymentIsTest(
            (array)($opts['items'] ?? []),
            isset($opts['refundedPaymentId']) ? (string)$opts['refundedPaymentId'] : null,
        ), ['guard' => false]);
        // WhoDidIt cannot resolve an identity outside a request, so set audit
        // columns explicitly.
        $payment->set('created_by', $actorId, ['guard' => false]);
        $payment->set('modified_by', $actorId, ['guard' => false]);

        // Together, or not at all: a payment that does not say what it was for is in no figure.
        $payments->getConnection()->transactional(function () use ($payments, $payment, $itemsTable, $opts): void {
            $payments->saveOrFail($payment);
            foreach ($opts['items'] ?? [] as $item) {
                $itemsTable->saveOrFail($itemsTable->newEntity([
                    'payment_id'  => $payment->id,
                    'model'       => (string)$item['model'],
                    'foreign_key' => (string)$item['foreign_key'],
                    'amount'      => round((float)$item['amount'], 2),
                ]));
            }
        });

        if ($direction === 'outbound') {
            $this->announceRefund($payment, $opts['subjectLabel'] ?? null);
        }

        return $payment;
    }

    /**
     * Tell the payer their money is coming back.
     *
     * Dispatched from here rather than from each caller because this is the one
     * place a refund becomes a fact, whatever it was for. The event is
     * deliberately generic -- see `payment.refund_issued` in EmailEventRegistry.
     *
     * A failure here must never undo a refund that has already left Stripe, so
     * everything is caught and logged.
     */
    private function announceRefund(Payment $payment, ?string $subjectLabel): void
    {
        try {
            // Read as the email is worded: both are translated.
            $named = fn(string $table, mixed $id): ?string => $id === null ? null : TableRegistry::getTableLocator()
                ->get($table)->find()->where([$table . '.id' => $id])->first()?->get('name');

            (new \App\Service\Email\EmailDispatcher())->dispatch('payment.refund_issued', $payment, [
                'tokens' => fn(): array => [
                    'refund.amount'  => Number::currency((float)$payment->amount),
                    'refund.method'  => (string)(
                        $named('PaymentTypes', $payment->payment_type_id) ?? $payment->provider
                    ),
                    'refund.reason'  => (string)(
                        $named('PaymentRefundReasons', $payment->payment_refund_reason_id) ?? $payment->notes ?? ''
                    ),
                    'refund.for'     => (string)($subjectLabel ?? __('a payment to the club')),
                    'refund.date'    => LocalDate::day(DateTime::now()),
                    'refund.is_card' => $payment->provider === 'stripe' ? '1' : '',
                ],
            ]);
        } catch (\Throwable $e) {
            Log::error('[Refund] Could not send the refund notice for payment ' . $payment->id . ': ' . $e->getMessage());
        }
    }
}
