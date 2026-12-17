<?php
declare(strict_types=1);

namespace App\Service;

use RuntimeException;
use Throwable;

/**
 * A script stopped at a statement that failed.
 */
class SqlScriptFailedException extends RuntimeException
{
    /**
     * @param bool $changed Whether statements before the failure may still be in place.
     */
    public function __construct(public readonly bool $changed, Throwable $cause)
    {
        parent::__construct($cause->getMessage(), 0, $cause);
    }
}
