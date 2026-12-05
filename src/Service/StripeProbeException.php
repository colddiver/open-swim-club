<?php
declare(strict_types=1);

namespace App\Service;

use RuntimeException;

/**
 * A step of the Stripe probe that the provider accepted but answered wrongly: a payment that did
 * not succeed, a refund that failed. Errors the provider raised itself arrive as its own classes.
 */
final class StripeProbeException extends RuntimeException
{
}
