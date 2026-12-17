<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\PaymentRefusedException;
use ArrayAccess;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;

/**
 * Whether a card payment pays for the purchase it is presented for.
 *
 * The page the processor sends a member back to carries the payment's id in its address, and the
 * address is the member's to write. Every handler of such a page asks here before it fulfils
 * anything, and so does the webhook where it fulfils something itself.
 *
 * There were four handlers with four sets of checks, and three of them asked only whether the
 * payment had succeeded: any old payment bought anything, again and again.
 */
final class PaymentReturn
{
    /**
     * Refuses unless the payment succeeded, is the one this purchase is waiting for, is for
     * exactly what the purchase costs, and is not in the books already.
     *
     * @param object $intent The intent as the processor gives it, or as a webhook event carries it.
     * @param string|null $expectedId The id kept when the intent was created. Null only for the
     *     webhook, which is told of the payment by the processor and has no session to ask.
     * @param int $dueCents What the purchase costs, worked out now from what will be fulfilled,
     *     never from the intent or the request.
     * @param array<string, string|int> $metadata What the intent was created with.
     * @throws \App\Lib\PaymentRefusedException
     */
    public static function check(object $intent, ?string $expectedId, int $dueCents, array $metadata): void
    {
        $id = (string)($intent->id ?? '');
        if ($id === '' || ($expectedId !== null && $id !== $expectedId)) {
            self::refuse(PaymentRefusedException::NOT_THIS_PURCHASE, $id, 'this purchase waits for another');
        }
        foreach ($metadata as $key => $value) {
            if (self::metadata($intent, $key) !== (string)$value) {
                self::refuse(PaymentRefusedException::NOT_THIS_PURCHASE, $id, "its {$key} is not this purchase's");
            }
        }
        // `processing` is not paid: it can still fail, and nothing would undo what was fulfilled.
        if (($intent->status ?? null) !== 'succeeded') {
            self::refuse(PaymentRefusedException::UNFINISHED, $id, 'its status is ' . ($intent->status ?? 'unknown'));
        }
        if (self::isRecorded($id, StripeService::chargeOf($intent))) {
            self::refuse(PaymentRefusedException::ALREADY_RECORDED, $id, 'it is already recorded');
        }
        $received = (int)($intent->amount_received ?? 0);
        if ($received !== $dueCents) {
            self::refuse(
                PaymentRefusedException::WRONG_AMOUNT,
                $id,
                sprintf('%d cents were received and the purchase costs %d', $received, $dueCents),
            );
        }
    }

    /**
     * Whether a card payment is in the books. By its charge too: payments recorded before the
     * intent had a column of its own are known by one or the other.
     */
    public static function isRecorded(string $intentId, ?string $chargeId = null): bool
    {
        return TableRegistry::getTableLocator()->get('Payments')
            ->find('byProcessorId', $intentId, $chargeId)
            ->count() > 0;
    }

    /** One value of an intent's metadata, which is an object, an array or Stripe's own mix of both. */
    public static function metadata(object $intent, string $key): ?string
    {
        $metadata = $intent->metadata ?? null;
        $value = match (true) {
            is_array($metadata), $metadata instanceof ArrayAccess => $metadata[$key] ?? null,
            is_object($metadata) => $metadata->{$key} ?? null,
            default => null,
        };

        return is_scalar($value) ? (string)$value : null;
    }

    private static function refuse(string $reason, string $intentId, string $why): never
    {
        $line = sprintf('[Payment] Payment %s was not accepted: %s.', $intentId === '' ? '(none)' : $intentId, $why);
        // Money taken for something that was not delivered is for somebody to put right.
        if ($reason === PaymentRefusedException::WRONG_AMOUNT) {
            Log::error($line);
        } elseif ($reason !== PaymentRefusedException::UNFINISHED) {
            Log::warning($line);
        }

        throw new PaymentRefusedException($reason, $line);
    }
}
