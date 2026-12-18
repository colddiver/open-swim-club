<?php
declare(strict_types=1);

namespace App\Service\Checkout;

use App\Lib\PaymentRefusedException;
use App\Lib\SoldOutException;
use App\Model\Entity\CardCheckout;
use App\Service\PaymentReturn;
use App\Service\StripeService;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\I18n\I18n;
use Cake\Log\Log;
use Cake\ORM\Locator\LocatorAwareTrait;
use InvalidArgumentException;

/**
 * The card payments people have started: what each is for, and its delivery once it is paid.
 *
 * A payment is told of twice, by the browser that comes back and by the processor's webhook, in
 * either order and sometimes at the same moment; or by the webhook alone, when the tab was closed.
 * Both call settle(), and whichever is first delivers what was bought, all of it or nothing. The
 * other finds it done.
 *
 * What is delivered is what was agreed to when the payment was started, which is what this keeps:
 * not what the session, the cart or the price list says by the time the money arrives.
 */
final class CardCheckouts
{
    use LocatorAwareTrait;

    /** Long enough to find a card and type it in. */
    private const HELD_MINUTES = 15;

    /** Most payments started are never made. One still unpaid after this is not going to be. */
    private const KEPT_DAYS = 30;

    /**
     * Ask for a card payment, keep what it is for, and hold its goods while it is being made.
     *
     * @param string $kind One of the purchases' KIND.
     * @param array{user_id: ?string, foreign_key?: ?string, payload: array<string, mixed>} $checkout
     *     The payload's `regular` lines are goods on the shelf, and are held.
     * @return object The payment intent.
     * @throws \App\Lib\SoldOutException When somebody else has what it is for.
     */
    public function start(string $kind, int $cents, array $checkout): object
    {
        $table = $this->fetchTable('CardCheckouts');
        // Checkouts are not in Change History: what they deliver is.
        $table->deleteAll(['created <' => DateTime::now()->subDays(self::KEPT_DAYS)]);

        /** @var \App\Model\Entity\CardCheckout $row */
        $row = $table->newEmptyEntity()->patch([
            'kind' => $kind,
            'user_id' => $checkout['user_id'],
            'foreign_key' => $checkout['foreign_key'] ?? null,
            'payload' => $checkout['payload'],
            'locale' => I18n::getLocale(),
        ], ['guard' => false]);
        $purchase = self::purchase($row);
        // Which side of the processor it is paid on, decided once: the card form is given its key now.
        $row->set('is_test', $purchase->isTest(), ['guard' => false]);
        // Asked for first: it takes a second, and the shelf is locked below.
        $intent = $purchase->stripe()->createPaymentIntent(
            $cents,
            StripeService::currency(),
            $purchase->metadata(),
        );
        $row->set('payment_intent_id', (string)$intent->id, ['guard' => false]);

        // Only the last payment somebody starts holds anything: each opening of the payment page starts
        // another. Found before the transaction, and let go of by their ids in it, so that nothing is
        // locked but those rows; and before the shelf is, because a settlement holds its own row while
        // it writes against the same goods.
        $theirs = $table->find()
            ->select(['id'])
            ->where(['held_until IS NOT' => null])
            ->where($row->user_id !== null
                ? ['user_id' => $row->user_id]
                : ['user_id IS' => null, 'kind' => $kind, 'foreign_key IS' => $row->foreign_key])
            ->all()->extract('id')->toList();

        $table->getConnection()->transactional(function () use ($table, $row, $purchase, $theirs): void {
            if ($theirs !== []) {
                // Checkouts are not in Change History: what they deliver is.
                $table->updateAll(['held_until' => null], ['id IN' => $theirs]);
            }
            $this->hold($row, $purchase);
            $table->saveOrFail($row);
        });

        return $intent;
    }

    /** The checkout a payment is for, if it is of this kind, and this person's when one is named. */
    public function find(string $intentId, string $kind, ?string $userId = null): ?CardCheckout
    {
        $checkout = $this->byIntent($intentId);

        return $checkout === null || $checkout->kind !== $kind || ($userId !== null && $checkout->user_id !== $userId)
            ? null
            : $checkout;
    }

    /** The checkout a payment was started by, of whatever kind; null when it was not started by one. */
    public function startedBy(string $intentId): ?CardCheckout
    {
        return $this->byIntent($intentId);
    }

    /**
     * Deliver what a payment is for, once, if it paid for it.
     *
     * @param object $intent As the processor gives it, or as a webhook event carries it.
     * @return \App\Model\Entity\CardCheckout|null The checkout, delivered by this or before it; null
     *     when the payment was not started by one.
     * @throws \App\Lib\PaymentRefusedException When it did not pay for it, or no longer does.
     */
    public function settle(object $intent): ?CardCheckout
    {
        $checkout = $this->byIntent((string)$intent->id);
        if ($checkout === null || $checkout->settled_at !== null) {
            return $checkout;
        }
        if ($checkout->is_test && ($intent->livemode ?? false) === true) {
            // A rehearsal paid with real money: it is asked for on the sandbox's keys, so that cannot
            // happen by itself, and delivering it would put a real payment out of every figure. The
            // other way round is a sandbox site, where everything is paid in test mode.
            $line = sprintf(
                '[Payment] Payment %s was not accepted: it was made in live mode, and checkout %d is a rehearsal.',
                $intent->id,
                $checkout->id,
            );
            Log::error($line);

            throw new PaymentRefusedException(PaymentRefusedException::NOT_THIS_PURCHASE, $line);
        }
        $purchase = self::purchase($checkout);
        // Before anything is locked, because it takes seconds: the processor knows its own fee only
        // about 2.7 seconds after the card clears. Null means it could not say, not that it is free;
        // the webhook fills it in later.
        $chargeId = StripeService::chargeIdOf($intent);
        $settlement = ($intent->status ?? null) === 'succeeded'
            ? $purchase->stripe()->feeForCharge($chargeId, 3)
            : null;

        // The webhook has no language of its own, and what is written here is for the member.
        $locale = I18n::getLocale();
        I18n::setLocale($checkout->locale ?? $locale);
        try {
            $table = $this->fetchTable('CardCheckouts');
            $delivered = $table->getConnection()->transactional(
                function () use ($table, $checkout, $purchase, $intent, $chargeId, $settlement): bool {
                    $locked = $table->find()
                        ->where(['CardCheckouts.id' => $checkout->id])
                        ->epilog('FOR UPDATE')
                        ->firstOrFail();
                    if ($locked->get('settled_at') !== null) {
                        return false;
                    }
                    PaymentReturn::check(
                        $intent,
                        $checkout->payment_intent_id,
                        (int)round($purchase->due($intent) * 100),
                        $purchase->metadata(),
                    );
                    $result = $purchase->deliver([
                        'amount' => round((int)$intent->amount_received / 100, 2),
                        'method' => 'stripe',
                        'providerTransactionId' => $chargeId,
                        'providerIntentId' => $checkout->payment_intent_id,
                        'fee' => $settlement['fee'] ?? null,
                        'rawMetadata' => $settlement['raw'] ?? null,
                        'actorId' => $checkout->user_id,
                    ]);
                    $table->saveOrFail($locked->patch([
                        'settled_at' => DateTime::now(),
                        'held_until' => null,
                        'result_key' => $result,
                    ], ['guard' => false]));

                    return true;
                },
            );
            if ($delivered) {
                $purchase->announce();
            }
        } finally {
            I18n::setLocale($locale);
        }

        return $this->byIntent($checkout->payment_intent_id);
    }

    /** Keep the goods of this checkout for its buyer, if there are enough. */
    private function hold(CardCheckout $checkout, Purchase $purchase): void
    {
        $wanted = [];
        foreach ($checkout->payload['regular'] ?? [] as $line) {
            $wanted[(int)$line['variant_id']] = ($wanted[(int)$line['variant_id']] ?? 0) + (int)$line['qty'];
        }
        if ($wanted === []) {
            return;
        }
        // Before anything is read: whoever waits here then reads what the one before them held.
        $this->fetchTable('StoreProductVariants')->find()
            ->select(['id'])
            ->where(['StoreProductVariants.id IN' => array_keys($wanted)])
            ->orderBy(['StoreProductVariants.id' => 'ASC'])
            ->epilog('FOR UPDATE')
            ->all()
            ->toList();
        $available = $purchase->available(array_keys($wanted));
        foreach ($wanted as $variantId => $quantity) {
            if ($quantity > ($available[$variantId] ?? 0)) {
                throw new SoldOutException();
            }
        }
        $checkout->set('held_until', DateTime::now()->addMinutes(self::HELD_MINUTES), ['guard' => false]);
    }

    private function byIntent(string $intentId): ?CardCheckout
    {
        $checkout = $intentId === '' ? null : $this->fetchTable('CardCheckouts')->find()
            ->where(['payment_intent_id' => $intentId])
            ->first();

        return $checkout instanceof CardCheckout ? $checkout : null;
    }

    private static function purchase(EntityInterface $checkout): Purchase
    {
        /** @var \App\Model\Entity\CardCheckout $checkout */
        return match ($checkout->kind) {
            StorePurchase::KIND => new StorePurchase($checkout),
            GroupOrderPurchase::KIND => new GroupOrderPurchase($checkout),
            SeasonPurchase::KIND => new SeasonPurchase($checkout),
            MeetPurchase::KIND => new MeetPurchase($checkout),
            default => throw new InvalidArgumentException("No purchase is a {$checkout->kind}."),
        };
    }
}
