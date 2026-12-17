<?php
declare(strict_types=1);

namespace App\Lib;

use RuntimeException;

/**
 * A card payment that does not pay for what it was presented for. See \App\Service\PaymentReturn.
 */
class PaymentRefusedException extends RuntimeException
{
    /** Not succeeded, or not yet: nothing was taken, and the member can try again. */
    public const UNFINISHED = 'unfinished';

    /** A payment for something else, or somebody else. */
    public const NOT_THIS_PURCHASE = 'not_this_purchase';

    /** The purchase changed after its price was agreed. The card was charged the old price. */
    public const WRONG_AMOUNT = 'wrong_amount';

    /** Already in the books. */
    public const ALREADY_RECORDED = 'already_recorded';

    public function __construct(public readonly string $reason, string $detail)
    {
        parent::__construct($detail);
    }

    /** What the person who came back from paying is told. */
    public function forTheMember(): string
    {
        return (string)match ($this->reason) {
            self::UNFINISHED => __('Payment was not completed. Please try again.'),
            self::ALREADY_RECORDED => __('This payment has already been recorded.'),
            // phpcs:ignore Generic.Files.LineLength.TooLong
            self::WRONG_AMOUNT => __('Your card was charged, but the amount no longer matches your order, so nothing has been confirmed. Please do not pay again: contact the club, who will complete the order or return the money.'),
            default => __('Could not confirm your payment. Please contact the club.'),
        };
    }
}
