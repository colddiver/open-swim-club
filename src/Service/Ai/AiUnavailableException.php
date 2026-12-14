<?php
declare(strict_types=1);

namespace App\Service\Ai;

use RuntimeException;

/**
 * The one error a screen sees from any AI feature. The detail is in ai_runs and the log; the screen
 * shows userMessage() and carries on without the suggestion.
 */
class AiUnavailableException extends RuntimeException
{
    public function userMessage(): string
    {
        return __('AI assistance is not available right now. You can continue without it.');
    }
}
