<?php
declare(strict_types=1);

namespace App\Service\Ai;

/**
 * A model's answer and what it cost. `data` is the decoded answer when the request had a schema;
 * `runId` is its ai_runs row, set by AiClient. `toolCalls` are the tools the model asked to call
 * (a request with tools), and `raw` its answer as the provider gave it, to be sent back unchanged.
 */
final class AiResponse
{
    /**
     * @param array<string, mixed>|null $data
     * @param list<array{id: string, name: string, input: array<string, mixed>}> $toolCalls
     * @param array<string, mixed> $raw By provider type
     */
    public function __construct(
        public readonly string $text,
        public readonly string $model,
        public readonly ?int $inputTokens = null,
        public readonly ?int $outputTokens = null,
        public ?array $data = null,
        public ?int $runId = null,
        public array $toolCalls = [],
        public array $raw = [],
    ) {
    }
}
