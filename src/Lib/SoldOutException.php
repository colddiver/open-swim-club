<?php
declare(strict_types=1);

namespace App\Lib;

use RuntimeException;

/**
 * Somebody else is paying for the last one, or has, since this person was told there was one.
 */
class SoldOutException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct((string)__(
            'Something in your order was just taken by somebody else. Reload this page to see what is left.',
        ));
    }
}
