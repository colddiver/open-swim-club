<?php
declare(strict_types=1);

namespace App\Lib;

use RuntimeException;

/**
 * Some of these practices have been paid for since the page was opened.
 */
class AlreadyPaidException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct((string)__(
            'Some of these practices have just been paid for. Nothing more was paid. Check what is left below.',
        ));
    }
}
