<?php
declare(strict_types=1);

namespace App\Service\Season;

use RuntimeException;
use Throwable;

/**
 * Something in a season wizard could not be saved, so nothing was: which step it is in, and why.
 */
final class SeasonWizardRefused extends RuntimeException
{
    public function __construct(public readonly int $step, string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
