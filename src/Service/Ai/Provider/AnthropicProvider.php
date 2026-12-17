<?php
declare(strict_types=1);

namespace App\Service\Ai\Provider;

use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\InternalServerException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Service\Ai\AiRefusedException;
use App\Service\Ai\AiRequest;
use App\Service\Ai\AiResponse;
use App\Service\Ai\Connection;
use Psr\Http\Client\ClientInterface;
use RuntimeException;

/**
 * Anthropic's Messages API, through the official PHP SDK.
 *
 * A request with a schema asks for structured output (`output_config.format`, a JSON schema), which
 * the API holds the answer to; current models refuse a forced tool choice, the older way of getting
 * JSON. On models that accept it the server-side refusal fallback is on, so a request a safety
 * classifier declines is retried on a suitable model instead of simply stopping.
 *
 * The API compiles a schema into a grammar and refuses one past its limits with a 400 ("Schema is
 * too complex for compilation"): at most 16 parameters of a union type (`["string", "null"]`,
 * `anyOf`) and 24 optional ones. A schema past them is written into the system prompt instead, and
 * the answer is held to it by `AiClient`'s own check, as every answer is. The API has limits these
 * counts do not see (the compiled grammar's size, which a season's document passed), so a 400
 * refusing the schema is retried once the same way. The email scan and the
 * meet document reading failed on every call before this, with nothing on screen to say why.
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

    /**
     * The API's limit on parameters of a union type, across the schema.
     */
    public const MAX_UNION_PARAMETERS = 16;

    /**
     * The API's limit on optional parameters, across the schema.
     */
    public const MAX_OPTIONAL_PARAMETERS = 24;

    /**
     * @param \Psr\Http\Client\ClientInterface|null $http What sends the requests (tests)
     * @param int $pause Seconds to wait before asking a busy service again
     */
    public function __construct(private readonly ?ClientInterface $http = null, private readonly int $pause = 2)
    {
    }

    public function complete(AiRequest $request, Connection $connection, string $model, array $limits): AiResponse
    {
        $message = $this->send($request, $connection, $model, $limits);
        if ($message->stopReason === 'refusal') {
            throw new AiRefusedException('Model refused: ' . ($message->stopDetails->category ?? 'unspecified'));
        }
        if ($message->stopReason === 'max_tokens') {
            throw new RuntimeException('The answer was cut off at the output limit.');
        }
        $text = '';
        $calls = [];
        $blocks = [];
        foreach ($message->content as $block) {
            // As the API sent it (`input` is read this way: the SDK will not hand an empty one out).
            $wire = (array)json_decode((string)json_encode($block), true);
            $blocks[] = $wire;
            if ($block->type === 'text') {
                $text .= $block->text;
            } elseif ($block->type === 'tool_use') {
                $calls[] = [
                    'id' => (string)$wire['id'],
                    'name' => (string)$wire['name'],
                    'input' => (array)($wire['input'] ?? []),
                ];
            }
        }

        return new AiResponse(
            $text,
            (string)$message->model,
            $message->usage->inputTokens,
            $message->usage->outputTokens,
            toolCalls: $calls,
            raw: $calls !== [] ? [Connection::ANTHROPIC => $blocks] : [],
        );
    }

    /**
     * Ask, and where a refusal says how to ask better, ask once more that way: with the schema in the
     * prompt, without reasoning the API no longer takes back, or after a pause when it is busy. All of it
     * within the request's time: the SDK's own retry gives a call that ran out of time all of it again.
     *
     * @param array{timeout: int, max_tokens: int} $limits
     */
    private function send(AiRequest $request, Connection $connection, string $model, array $limits): BetaMessage
    {
        $until = microtime(true) + $limits['timeout'];
        $schemaInPrompt = $withoutReasoning = $again = false;
        while (true) {
            $client = $this->client($connection, max(1.0, $until - microtime(true)));
            try {
                return $client->beta->messages->create(
                    ...$this->params($request, $model, $limits, $schemaInPrompt, $withoutReasoning),
                );
            } catch (BadRequestException $e) {
                // The API refused the schema as a format: past a limit compiles() does not know (the
                // grammar's size), or a construct it does not take.
                if ($request->schema !== null && !$schemaInPrompt && self::schemaRefused($e->getMessage())) {
                    $schemaInPrompt = true;
                } elseif (!$withoutReasoning && self::reasoningRefused($e->getMessage())) {
                    $withoutReasoning = true;
                } else {
                    throw $e;
                }
            } catch (APIStatusException $e) {
                $busy = $e instanceof RateLimitException || $e instanceof InternalServerException;
                if (!$busy || $again || microtime(true) + $this->pause >= $until) {
                    throw $e;
                }
                $again = true;
                sleep($this->pause);
            }
        }
    }

    /**
     * Whether a 400 is the API refusing a piece of the model's earlier reasoning: each is tied to the
     * instructions, tools and turns before it, so a new version of the site, whose tools are described
     * otherwise, ends its validity.
     */
    public static function reasoningRefused(string $message): bool
    {
        return preg_match('/signature.{0,40}thinking|thinking.{0,40}signature/is', $message) === 1;
    }

    /**
     * The request's parameters, as named arguments of `beta->messages->create()`.
     *
     * @param array{timeout: int, max_tokens: int} $limits
     * @return array<string, mixed>
     */
    public function params(
        AiRequest $request,
        string $model,
        array $limits,
        bool $schemaInPrompt = false,
        bool $withoutReasoning = false,
    ): array {
        $params = [
            'model' => $model,
            'maxTokens' => $limits['max_tokens'],
            'messages' => $request->messages !== []
                ? self::conversation($request->messages, $withoutReasoning)
                : [['role' => 'user', 'content' => $this->content($request)]],
        ];
        if ($request->tools !== []) {
            $params['tools'] = array_map(fn(array $tool): array => [
                'name' => $tool['name'],
                'description' => $tool['description'],
                'inputSchema' => $tool['schema'],
            ], $request->tools);
        }
        $system = $request->system;
        if ($request->schema !== null && !$schemaInPrompt && self::compiles($request->schema)) {
            $params['outputConfig'] = ['format' => ['type' => 'json_schema', 'schema' => $request->schema]];
        } elseif ($request->schema !== null) {
            $system = ($system !== null ? $system . "\n\n" : '')
                . 'Answer with one JSON object and nothing else. It must follow this JSON Schema, every '
                . "required property present, null where the schema allows it and you have no value:\n"
                . json_encode($request->schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if ($system !== null) {
            $params['system'] = $system;
        }
        if (in_array($model, self::FALLBACK_MODELS, true)) {
            $params['fallbacks'] = 'default';
            $params['betas'] = ['server-side-fallback-2026-07-01'];
        }

        return $params;
    }

    /**
     * A conversation (AiRequest::$messages) as the API's messages. The model's own turns go back as
     * it gave them, when they came from this provider: its reasoning is in them, and the API wants
     * it back with the tool results that answer it.
     *
     * @param list<array<string, mixed>> $messages
     * @param bool $withoutReasoning Leave the reasoning out: the API no longer takes it back
     * @return list<array<string, mixed>>
     */
    public static function conversation(array $messages, bool $withoutReasoning = false): array
    {
        $out = [];
        foreach ($messages as $message) {
            switch ($message['role']) {
                case 'user':
                    $out[] = ['role' => 'user', 'content' => AiRequest::words($message)];
                    break;
                case 'assistant':
                    $blocks = $message['raw'][Connection::ANTHROPIC] ?? null;
                    if (!is_array($blocks)) {
                        $blocks = (string)($message['text'] ?? '') !== ''
                            ? [['type' => 'text', 'text' => (string)$message['text']]]
                            : [];
                        foreach ((array)($message['calls'] ?? []) as $call) {
                            $blocks[] = [
                                'type' => 'tool_use', 'id' => $call['id'], 'name' => $call['name'],
                                'input' => (object)$call['input'],
                            ];
                        }
                    }
                    if ($withoutReasoning) {
                        $blocks = array_values(array_filter($blocks, fn(array $block): bool => !in_array(
                            $block['type'],
                            ['thinking', 'redacted_thinking'],
                            true,
                        )));
                    }
                    // A turn with nothing in it is refused.
                    if ($blocks !== []) {
                        $out[] = ['role' => 'assistant', 'content' => $blocks];
                    }
                    break;
                case 'tool':
                    $out[] = ['role' => 'user', 'content' => array_map(fn(array $r): array => [
                        'type' => 'tool_result',
                        'toolUseID' => $r['id'],
                        'content' => (string)$r['content'],
                    ], (array)$message['results'])];
                    break;
            }
        }

        // Turns alternate: tool results and the question after them are one user turn.
        $merged = [];
        foreach ($out as $turn) {
            $last = array_key_last($merged);
            if ($last !== null && $turn['role'] === 'user' && $merged[$last]['role'] === 'user') {
                $blocks = fn(string|array $c): array => is_string($c) ? [['type' => 'text', 'text' => $c]] : $c;
                $merged[$last]['content'] = array_merge($blocks($merged[$last]['content']), $blocks($turn['content']));
                continue;
            }
            $merged[] = $turn;
        }

        return $merged;
    }

    /**
     * Whether a 400 is the API refusing the request's schema as an output format: "The compiled
     * grammar is too large", "Schema is too complex", "output_config.format.schema: Invalid schema".
     */
    public static function schemaRefused(string $message): bool
    {
        return preg_match('/grammar|output_config\.format|schema is too complex|invalid schema/i', $message) === 1;
    }

    /**
     * Whether the API can compile the schema into its grammar: within its limits on union-typed
     * and optional parameters.
     *
     * @param array<string, mixed> $schema
     */
    public static function compiles(array $schema): bool
    {
        $count = ['union' => 0, 'optional' => 0];
        self::countParameters($schema, $count);

        return $count['union'] <= self::MAX_UNION_PARAMETERS && $count['optional'] <= self::MAX_OPTIONAL_PARAMETERS;
    }

    /**
     * @param array<string, mixed> $schema
     * @param array{union: int, optional: int} $count
     */
    private static function countParameters(array $schema, array &$count): void
    {
        if (is_array($schema['type'] ?? null) || isset($schema['anyOf'])) {
            $count['union']++;
        }
        $required = (array)($schema['required'] ?? []);
        foreach ((array)($schema['properties'] ?? []) as $name => $property) {
            if (!in_array($name, $required, true)) {
                $count['optional']++;
            }
            if (is_array($property)) {
                self::countParameters($property, $count);
            }
        }
        foreach (['items', 'additionalProperties'] as $key) {
            if (is_array($schema[$key] ?? null)) {
                self::countParameters($schema[$key], $count);
            }
        }
        foreach (['anyOf', 'allOf'] as $key) {
            foreach ((array)($schema[$key] ?? []) as $branch) {
                if (is_array($branch)) {
                    self::countParameters($branch, $count);
                }
            }
        }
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

    private function client(Connection $connection, float $timeout): Client
    {
        if (!$connection->key) {
            // Never fall back to credentials found on the server: the key is the one on the screen.
            throw new RuntimeException('No API key for this connection.');
        }

        return new Client(
            apiKey: $connection->key,
            baseUrl: $connection->endpoint ?: null,
            requestOptions: ['maxRetries' => 0]
                + ($this->http !== null ? ['transporter' => $this->http] : ['timeout' => $timeout]),
        );
    }
}
