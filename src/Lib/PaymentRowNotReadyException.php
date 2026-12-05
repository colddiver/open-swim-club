<?php
declare(strict_types=1);

namespace App\Lib;

use RuntimeException;

/**
 * A Stripe event arrived before the payment row it describes.
 *
 * Not a fault: Stripe delivers `payment_intent.succeeded` within a second or two of confirming the
 * card, while the member is still being redirected back, and the membership and meet flows do not
 * write their payment row until they return. The event is simply early.
 *
 * It is separate from a handler error so the webhook can tell the two apart. Both ask Stripe to
 * come back, but only one of them means something is broken.
 */
class PaymentRowNotReadyException extends RuntimeException
{
}
