<?php
declare(strict_types=1);

namespace App\Service\Ai\Provider;

use Anthropic\Client;
use App\Service\Ai\AiRefusedException;
use App\Service\Ai\AiRequest;
use App\Service\Ai\AiResponse;
use App\Service\Ai\Connection;
use RuntimeException;

/**
 * Anthropic's Messages API, through the official PHP SDK.
 *
 * A request with a schema asks for structured output (`output_config.format`, a JSON schema), which
 * the API holds the answer to; current models refuse a forced tool choice, the older way of getting
 * JSON. On models that accept it the server-side refusal fallback is on, so a request a safety
 * classifier declines is retried on a suitable model instead of simply stopping.
 */
class AnthropicProvider implements ProviderInterface
{
    public const DEFAULT_MODEL = 'claude-opus-5-5';

    /**
     * Models that accept `fallbacks: "default"`.
     *
     * @var list<string>
     */
    public const FALLBACK_MODELS = [
        'claude-fable-5-2', 'claude-fable-5-1', 'claude-opus-5-5', 'claude-opus-5', 'claude-sonnet-5-5',
    ];

    public function complete(AiRequest $request, Connection $connection, string $model, array $limits): AiResponse
    {
        $params = $this->params($request, $model, $limits);
        $message = $this->client($connection, $limits)->beta->messages->create(...$params);

        if ($message->stopReason === 'refusal') {
            throw new AiRefusedException('Model refused: ' . ($message->stopDetails->category ?? 'unspecified'));
        }
        if ($message->stopReason === 'max_tokens') {
            throw new RuntimeException('The answer was cut off at the output limit.');
        }
        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        return new AiResponse(
            $text,
            (string)$message->model,
            $message->usage->inputTokens,
            $message->usage->outputTokens,
        );
    }

    /**
     * The request's parameters, as named arguments of `beta->messages->create()`.
     *
     * @param array{timeout: int, max_tokens: int} $limits
     * @return array<string, mixed>
     */
    public function params(AiRequest $request, string $model, array $limits): array
    {
        $params = [
            'model' => $model,
            'maxTokens' => $limits['max_tokens'],
            'messages' => [['role' => 'user', 'content' => $this->content($request)]],
        ];
        if ($request->system !== null) {
            $params['system'] = $request->system;
        }
        if ($request->schema !== null) {
            $params['outputConfig'] = ['format' => ['type' => 'json_schema', 'schema' => $request->schema]];
        }
        if (in_array($model, self::FALLBACK_MODELS, true)) {
            $params['fallbacks'] = 'default';
            $params['betas'] = ['server-side-fallback-2026-07-01'];
        }

        return $params;
    }

    /**
     * The user message: the prompt alone, or the images first and the prompt after them.
     *
     * @return list<array<string, mixed>>|string
     */
    private function content(AiRequest $request): string|array
    {
        if ($request->images === []) {
            return $request->prompt;
        }
        $blocks = [];
        foreach ($request->images as $image) {
            // The SDK's own key is mediaType; it sends media_type (BetaBase64ImageSource).
            $blocks[] = ['type' => 'image', 'source' => [
                'type' => 'base64', 'mediaType' => $image['media_type'], 'data' => $image['data'],
            ]];
        }
        $blocks[] = ['type' => 'text', 'text' => $request->prompt];

        return $blocks;
    }

    /**
     * @param array{timeout: int, max_tokens: int} $limits
     */
    private function client(Connection $connection, array $limits): Client
    {
        if (!$connection->key) {
            // Never fall back to credentials found on the server: the key is the one on the screen.
            throw new RuntimeException('No API key for this connection.');
        }

        return new Client(
            apiKey: $connection->key,
            baseUrl: $connection->endpoint ?: null,
            requestOptions: ['timeout' => (float)$limits['timeout'], 'maxRetries' => 1],
        );
    }
}
