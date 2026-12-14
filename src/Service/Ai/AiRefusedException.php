<?php
declare(strict_types=1);

namespace App\Service\Ai;

/**
 * The request was not sent, or the answer was set aside: content that may not leave the server,
 * input over the category's cap, a refusal by the model, or an answer that failed a check.
 */
class AiRefusedException extends AiUnavailableException
{
    public function userMessage(): string
    {
        return __('The AI suggestion failed a check and was set aside. Try again, or carry on without it.');
    }
}
