<?php
declare(strict_types=1);

namespace App\Service\Ai\Provider;

use App\Service\Ai\AiRequest;
use App\Service\Ai\AiResponse;
use App\Service\Ai\Connection;
use Cake\Http\Client;
use Cake\Http\Client\Response;
use RuntimeException;

/**
 * Any service that speaks the chat completions API: OpenAI, OpenRouter, and self-hosted models
 * (Ollama, vLLM, llama.cpp).
 *
 * A request with a schema sends it as `response_format` (a strict JSON schema). Plenty of
 * compatible servers do not support that and answer 400; the request is then sent once more
 * without it, with the schema in the instructions, and AiClient checks the answer either way.
 */
class OpenAiCompatibleProvider implements ProviderInterface
{
    public function __construct(private ?Client $http = null)
    {
    }

    public function complete(AiRequest $request, Connection $connection, string $model, array $limits): AiResponse
    {
        if (!$connection->endpoint) {
            throw new RuntimeException('No endpoint for this connection.');
        }
        $response = $this->post($request, $connection, $model, $limits, $request->schema !== null);
        if ($request->schema !== null && in_array($response->getStatusCode(), [400, 422], true)) {
            $response = $this->post($request, $connection, $model, $limits, false);
        }
        if (!$response->isOk()) {
            throw new RuntimeException(sprintf(
                'HTTP %d: %s',
                $response->getStatusCode(),
                mb_substr($response->getStringBody(), 0, 500),
            ));
        }
        $data = $response->getJson();
        $choice = $data['choices'][0] ?? null;
        $calls = [];
        foreach ((array)($choice['message']['tool_calls'] ?? []) as $call) {
            $calls[] = [
                'id' => (string)($call['id'] ?? ''),
                'name' => (string)($call['function']['name'] ?? ''),
                'input' => (array)(json_decode((string)($call['function']['arguments'] ?? '{}'), true) ?? []),
            ];
        }
        if (!is_array($choice) || (!isset($choice['message']['content']) && $calls === [])) {
            throw new RuntimeException('Unexpected response shape.');
        }
        if (($choice['finish_reason'] ?? null) === 'length') {
            throw new RuntimeException('The answer was cut off at the output limit.');
        }

        return new AiResponse(
            (string)($choice['message']['content'] ?? ''),
            (string)($data['model'] ?? $model),
            isset($data['usage']['prompt_tokens']) ? (int)$data['usage']['prompt_tokens'] : null,
            isset($data['usage']['completion_tokens']) ? (int)$data['usage']['completion_tokens'] : null,
            toolCalls: $calls,
        );
    }

    /**
     * @param array{timeout: int, max_tokens: int} $limits
     */
    private function post(
        AiRequest $request,
        Connection $connection,
        string $model,
        array $limits,
        bool $strict,
    ): Response {
        $system = (string)$request->system;
        if ($request->schema !== null && !$strict) {
            $system = trim($system . "\n\nAnswer with one JSON object only, matching this JSON Schema:\n"
                . json_encode($request->schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        }
        $messages = [];
        if ($system !== '') {
            $messages[] = ['role' => 'system', 'content' => $system];
        }
        $content = $request->prompt;
        if ($request->images !== []) {
            // Chat Completions' picture parts; a model without vision answers with an error.
            $content = [];
            foreach ($request->images as $image) {
                $content[] = [
                    'type' => 'image_url',
                    'image_url' => ['url' => 'data:' . $image['media_type'] . ';base64,' . $image['data']],
                ];
            }
            $content[] = ['type' => 'text', 'text' => $request->prompt];
        }
        if ($request->messages !== []) {
            array_push($messages, ...self::conversation($request->messages));
        } else {
            $messages[] = ['role' => 'user', 'content' => $content];
        }
        $body = ['model' => $model, 'messages' => $messages, 'max_tokens' => $limits['max_tokens']];
        if ($request->tools !== []) {
            $body['tools'] = array_map(fn(array $tool): array => ['type' => 'function', 'function' => [
                'name' => $tool['name'],
                'description' => $tool['description'],
                'parameters' => $tool['schema'],
            ]], $request->tools);
        }
        if ($strict) {
            $body['response_format'] = [
                'type' => 'json_schema',
                'json_schema' => ['name' => 'answer', 'strict' => true, 'schema' => $request->schema],
            ];
        }
        $headers = ['Content-Type' => 'application/json'];
        if ($connection->key) {
            $headers['Authorization'] = 'Bearer ' . $connection->key;
        }
        $http = $this->http ?? new Client(['timeout' => $limits['timeout']]);

        return $http->post(
            rtrim($connection->endpoint, '/') . '/chat/completions',
            (string)json_encode($body),
            ['headers' => $headers, 'timeout' => $limits['timeout']],
        );
    }

    /**
     * A conversation (AiRequest::$messages) as Chat Completions messages.
     *
     * @param list<array<string, mixed>> $messages
     * @return list<array<string, mixed>>
     */
    public static function conversation(array $messages): array
    {
        $out = [];
        foreach ($messages as $message) {
            if ($message['role'] === 'user') {
                $out[] = ['role' => 'user', 'content' => AiRequest::words($message)];
            } elseif ($message['role'] === 'assistant') {
                $turn = ['role' => 'assistant', 'content' => (string)($message['text'] ?? '')];
                $calls = (array)($message['calls'] ?? []);
                if ($calls !== []) {
                    $turn['tool_calls'] = array_map(fn(array $call): array => [
                        'id' => $call['id'],
                        'type' => 'function',
                        'function' => [
                            'name' => $call['name'],
                            'arguments' => (string)json_encode((object)$call['input'], JSON_UNESCAPED_UNICODE),
                        ],
                    ], $calls);
                }
                // A turn with nothing in it is refused.
                if ($turn['content'] !== '' || $calls !== []) {
                    $out[] = $turn;
                }
            } elseif ($message['role'] === 'tool') {
                foreach ((array)$message['results'] as $result) {
                    $out[] = [
                        'role' => 'tool',
                        'tool_call_id' => $result['id'],
                        'content' => (string)$result['content'],
                    ];
                }
            }
        }

        return $out;
    }
}
