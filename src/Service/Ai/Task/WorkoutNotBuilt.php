<?php
declare(strict_types=1);

namespace App\Service\Ai\Task;

use App\Service\Ai\AiRefusedException;
use Throwable;

/**
 * The model answered, but its workout did not add up to its own shorthand, twice.
 *
 * Carries the shorthand it last wrote, so that what was read on a board reaches the coach even
 * when nothing could be filled: correcting one number is quicker than typing the board out again.
 */
final class WorkoutNotBuilt extends AiRefusedException
{
    public function __construct(string $message, public readonly string $shorthand, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
