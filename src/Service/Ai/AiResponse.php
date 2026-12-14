<?php
declare(strict_types=1);

namespace App\Service\Ai;

/**
 * A model's answer and what it cost. `data` is the decoded answer when the request had a schema;
 * `runId` is its ai_runs row, set by AiClient.
 */
final class AiResponse
{
    /**
     * @param array<string, mixed>|null $data
     */
    public function __construct(
        public readonly string $text,
        public readonly string $model,
        public readonly ?int $inputTokens = null,
        public readonly ?int $outputTokens = null,
        public ?array $data = null,
        public ?int $runId = null,
    ) {
    }
}
