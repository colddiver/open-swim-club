<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\PaymentProvider;
use App\Model\Entity\Payment;
use App\Model\Entity\SeasonMembership;
use Cake\I18n\Number;
use Cake\ORM\TableRegistry;

/**
 * Records membership payments (and refunds) as `payments` + polymorphic
 * `payment_items` rows so that "amount paid" / "amount due" can be derived
 * consistently — for Stripe charges, admin-recorded offline payments
 * (eTransfer / cash / cheque), and outbound refunds alike.
 *
 * Historically the public registration wizard only flipped `is_paid` and never
 * wrote a payment row, so refunds were impossible and balances untrackable;
 * this service is the single place that closes that gap.
 */
class MembershipPaymentService
{
    public const MODEL = 'SeasonMemberships';

    /**
     * Record an inbound payment against a membership.
     *
     * @param \App\Model\Entity\SeasonMembership $membership
     * @param array{
     *     amount: float,
     *     method: string,                 // payment type code: 'stripe'|'etransfer'|'cash'|'cheque'|...
     *     status?: string,                // 'succeeded' (default) | 'pending' | 'failed'
     *     providerTransactionId?: ?string,// Stripe charge/intent id, or an offline reference
     *     providerIntentId?: ?string,    // the card payment, when there is one
     *     fee?: ?float,                 // null = the processor could not tell us
     *     rawMetadata?: ?array,          // the processor's own settlement record
     *     notes?: ?string,
     *     actorId?: ?string,              // acting user (admin) id for audit columns
     *     extraItems?: array<int, array{model: string, foreign_key: string, amount: float}>,
     * } $opts `amount` is the membership's share. `extraItems` are whatever else the same charge
     *         paid for (the wizard's store order and group items); the payment is for the sum,
     *         so one charge stays one payment and its fee is shared across everything it bought.
     */
    public function record(SeasonMembership $membership, array $opts): Payment
    {
        return $this->write($membership, 'inbound', $opts);
    }

    /**
     * Record an outbound refund against a membership.
     *
     * @param \App\Model\Entity\SeasonMembership $membership
     * @param array $opts Same shape as record(); `providerTransactionId` is the
     *                    Stripe refund id (or an offline reference), and
     *                    `refundedPaymentId` the inbound payment being reversed
     *                    (omitted only by callers that refund the membership as
     *                    a whole rather than one specific charge), and
     *                    `refundReasonId` the club's reason for issuing it.
     */
    public function refund(SeasonMembership $membership, array $opts): Payment
    {
        return $this->write($membership, 'outbound', $opts);
    }

    /**
     * Which of a membership's payments may be deleted, and why not where they may not.
     *
     * Deleting is for a payment recorded by hand in error -- money that never arrived,
     * entered twice, or entered against the wrong membership. Anything else that has to
     * come off the balance is a refund, which keeps both sides on record and tells the
     * member. So only manual payments are listed here at all; a card payment is never
     * deletable, because the provider's record of it would still exist.
     *
     * A manual payment that has been refunded, even in part, stays: the refund points at
     * it, and deleting it would leave a refund of nothing and a balance that no longer adds
     * up. One that also pays for something other than this membership stays too, since
     * deleting it here would take the other record's money with it.
     *
     * Closed books are not judged here; the controller refuses those before asking.
     *
     * @param array<int, array{payment: \App\Model\Entity\Payment, refunded: float}> $refundable
     *        the `refundable` side of SeasonMembershipsTable::paymentLedger()
     * @return array<string, string|null> payment id => reason it cannot be deleted, or null when it can
     */
    public function deletionBlockers(string $membershipId, array $refundable): array
    {
        $manual = [];
        foreach ($refundable as $entry) {
            if (PaymentProvider::describe($entry['payment']->get('provider'))['manual']) {
                $manual[(string)$entry['payment']->id] = $entry;
            }
        }
        if ($manual === []) {
            return [];
        }

        $ids     = array_keys($manual);
        $locator = TableRegistry::getTableLocator();

        // Refunds recorded against one of these, settled or not. The ledger's own figure
        // counts settled refunds only, and a pending one depends on its payment just as much.
        $refundedIds = $locator->get('Payments')->find()
            ->select(['refunded_payment_id'])
            ->where(['refunded_payment_id IN' => $ids, 'direction' => 'outbound'])
            ->all()
            ->extract('refunded_payment_id')
            ->toList();

        $sharedIds = $locator->get('PaymentItems')->find()
            ->select(['payment_id'])
            ->where([
                'payment_id IN' => $ids,
                'NOT' => ['model' => self::MODEL, 'foreign_key' => $membershipId],
            ])
            ->all()
            ->extract('payment_id')
            ->toList();

        $blockers = [];
        foreach ($manual as $id => $entry) {
            $blockers[$id] = match (true) {
                $entry['refunded'] > 0 => (string)__(
                    '{0} of it has already been refunded, and the refund is recorded against it. '
                    . 'Deleting it would leave a refund of nothing and a balance that no longer adds up.',
                    Number::currency($entry['refunded']),
                ),
                in_array($id, $refundedIds, true) => (string)__(
                    'A refund is recorded against it. '
                    . 'Deleting it would leave a refund of nothing and a balance that no longer adds up.',
                ),
                in_array($id, $sharedIds, true) => (string)__(
                    'It also pays for something other than this membership, '
                    . 'and deleting it here would remove that money too.',
                ),
                default => null,
            };
        }

        return $blockers;
    }

    /**
     * Delete a manual payment recorded in error, with its line items.
     *
     * Through the ORM, one entity at a time, so the change history records each
     * deletion. Nobody is notified: nothing happened to the member's money, the
     * club's books simply stop claiming something that was not so. Callers check
     * deletionBlockers() and the season's books first.
     */
    public function delete(Payment $payment): void
    {
        $locator  = TableRegistry::getTableLocator();
        $payments = $locator->get('Payments');
        $items    = $locator->get('PaymentItems');

        $payments->getConnection()->transactional(function () use ($payment, $payments, $items): void {
            foreach ($items->find()->where(['payment_id' => $payment->id])->all() as $item) {
                $items->deleteOrFail($item);
            }
            $payments->deleteOrFail($payment);
        });
    }

    private function write(SeasonMembership $membership, string $direction, array $opts): Payment
    {
        // The generic writer owns the shape of a payment row, the fee rule and
        // the refund notice; this class only knows how a membership names itself.
        $season = $membership->season ?? TableRegistry::getTableLocator()
            ->get('Seasons')->find()->where(['Seasons.id' => $membership->season_id])->first();

        $amount = round((float)($opts['amount'] ?? 0), 2);

        // The membership's own line, unless the charge paid for nothing of the membership's.
        $items = $amount > 0 || empty($opts['extraItems']) ? [[
            'model'       => self::MODEL,
            'foreign_key' => (string)$membership->id,
            'amount'      => $amount,
        ]] : [];
        foreach ($opts['extraItems'] ?? [] as $extra) {
            $items[] = $extra;
        }

        $ledger = new PaymentLedgerService();
        $args   = [
            'userId'                => $membership->user_id,
            'amount'                => round(array_sum(array_column($items, 'amount')), 2),
            'method'                => (string)($opts['method'] ?? 'stripe'),
            'status'                => (string)($opts['status'] ?? 'succeeded'),
            'providerTransactionId' => $opts['providerTransactionId'] ?? '',
            'providerIntentId'      => $opts['providerIntentId'] ?? null,
            'notes'                 => $opts['notes'] ?? null,
            'refundedPaymentId'     => $opts['refundedPaymentId'] ?? null,
            'refundReasonId'        => $opts['refundReasonId'] ?? null,
            'actorId'               => $opts['actorId'] ?? $membership->user_id,
            'subjectLabel'          => __('your {0} membership', $season?->name ?? __('club')),
            'items'                 => $items,
        ];
        // Passed through only when the caller said something about it, so the
        // ledger can tell "no fee" from "nobody asked".
        if (array_key_exists('fee', $opts)) {
            $args['fee'] = $opts['fee'];
        }
        if (isset($opts['rawMetadata'])) {
            $args['rawMetadata'] = $opts['rawMetadata'];
        }
        if (isset($opts['id'])) {
            $args['id'] = (string)$opts['id'];
        }

        return $direction === 'outbound' ? $ledger->refund($args) : $ledger->record($args);
    }
}