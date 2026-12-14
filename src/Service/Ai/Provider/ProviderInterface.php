<?php
declare(strict_types=1);

namespace App\Service\Ai\Provider;

use App\Service\Ai\AiRequest;
use App\Service\Ai\AiResponse;
use App\Service\Ai\Connection;

/**
 * A model provider. Implementations throw on any failure (an AiRefusedException when the model
 * declines); AiClient records it and turns it into AiUnavailableException.
 */
interface ProviderInterface
{
    /**
     * @param array{timeout: int, max_tokens: int} $limits The category's limits
     */
    public function complete(AiRequest $request, Connection $connection, string $model, array $limits): AiResponse;
}
