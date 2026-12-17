<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Ai;

use Anthropic\Beta\Messages\MessageCreateParams;
use Anthropic\Core\Exceptions\APIStatusException;
use App\Service\Ai\AiRequest;
use App\Service\Ai\AiResponse;
use App\Service\Ai\Connection;
use App\Service\Ai\Provider\AnthropicProvider;
use App\Service\Ai\Provider\OpenAiCompatibleProvider;
use App\Service\Ai\Task\CampaignEventExtraction;
use App\Service\Ai\Task\MeetDocumentExtraction;
use App\Test\TestCase\AppTestCase;
use Cake\Http\Client;
use Cake\Http\Client\Response;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * What each provider sends. No request leaves the machine: Anthropic's parameters are read before
 * the SDK is called, and the OpenAI-compatible provider is given an HTTP client that answers itself.
 */
class ProvidersTest extends AppTestCase
{
    private const LIMITS = ['timeout' => 10, 'max_tokens' => 500];

    private const SCHEMA = [
        'type' => 'object',
        'properties' => ['title' => ['type' => 'string']],
        'required' => ['title'],
        'additionalProperties' => false,
    ];

    public function testAnthropicAsksForStructuredOutputAndTheRefusalFallback(): void
    {
        $request = new AiRequest('extract', 'extraction', 'An email', 'Read it.', self::SCHEMA);

        $params = (new AnthropicProvider())->params($request, 'claude-opus-5-5', self::LIMITS);

        $this->assertSame(['format' => ['type' => 'json_schema', 'schema' => self::SCHEMA]], $params['outputConfig']);
        $this->assertSame('Read it.', $params['system']);
        $this->assertSame(500, $params['maxTokens']);
        $this->assertSame('default', $params['fallbacks']);
        $this->assertSame(['server-side-fallback-2026-07-01'], $params['betas']);
        $this->assertArrayNotHasKey('toolChoice', $params, 'current models refuse a forced tool choice');
    }

    public function testASchemaPastTheApisLimitsGoesInThePromptInstead(): void
    {
        $nullable = ['type' => ['string', 'null']];
        $schema = [
            'type' => 'object',
            'properties' => array_fill_keys(array_map(fn($i) => "f{$i}", range(1, 17)), $nullable),
            'required' => array_map(fn($i) => "f{$i}", range(1, 17)),
            'additionalProperties' => false,
        ];
        $request = new AiRequest('extract', 'extraction', 'An email', 'Read it.', $schema);

        $params = (new AnthropicProvider())->params($request, 'claude-opus-5-5', self::LIMITS);

        $this->assertArrayNotHasKey('outputConfig', $params, '17 nullable fields: the API answers 400');
        $this->assertStringStartsWith("Read it.\n\nAnswer with one JSON object", $params['system']);
        $this->assertStringContainsString('"f17":{"type":["string","null"]}', $params['system']);

        $schema['properties']['f17'] = ['type' => 'string'];
        $params = (new AnthropicProvider())->params(
            new AiRequest('extract', 'extraction', 'An email', 'Read it.', $schema),
            'claude-opus-5-5',
            self::LIMITS,
        );
        $this->assertArrayHasKey('outputConfig', $params, '16 is within the limit');
        $this->assertSame('Read it.', $params['system']);
    }

    public function testASchemaTheApiRefusesIsSentAgainInThePrompt(): void
    {
        // The messages the API gave on the club's site (the run log, December 2026).
        $this->assertTrue(AnthropicProvider::schemaRefused(
            'Anthropic Bad Request Exception 400 The compiled grammar is too large, which would cause performance issues.',
        ));
        $this->assertTrue(AnthropicProvider::schemaRefused(
            "400 output_config.format.schema: Invalid schema: Enum value 'cancel' does not match declared type",
        ));
        $this->assertFalse(AnthropicProvider::schemaRefused('400 max_tokens: must be at most 128000'));

        $request = new AiRequest('extract', 'extraction', 'An email', 'Read it.', self::SCHEMA);
        $params = (new AnthropicProvider())->params($request, 'claude-opus-5-5', self::LIMITS, true);
        $this->assertArrayNotHasKey('outputConfig', $params);
        $this->assertStringContainsString('"title":{"type":"string"}', $params['system']);
    }

    public function testNoSchemaPairsAnEnumWithATypeList(): void
    {
        // "Enum value 'cancel' does not match declared type ['string', 'null']": the API refuses it.
        $find = function (array $schema, string $path) use (&$find): ?string {
            if (isset($schema['enum']) && is_array($schema['type'] ?? null)) {
                return $path;
            }
            foreach (['properties', 'items'] as $key) {
                foreach ((array)($schema[$key] ?? []) as $name => $child) {
                    $child = $key === 'items' ? (array)$schema['items'] : (array)$child;
                    $found = $find($child, $path . '.' . $name);
                    if ($found !== null) {
                        return $found;
                    }
                    if ($key === 'items') {
                        break;
                    }
                }
            }

            return null;
        };
        $this->assertNull($find((new ReflectionMethod(CampaignEventExtraction::class, 'schema'))->invoke(null, ['en', 'fr']), '$'));
        $this->assertNull($find(MeetDocumentExtraction::schema(), '$'));
    }

    public function testTheEmailScanAndMeetDocumentAreTooComplexForAFormat(): void
    {
        $bilingual = ['en', 'fr'];
        $schemas = [
            'campaign' => (new ReflectionMethod(CampaignEventExtraction::class, 'schema'))->invoke(null, $bilingual),
            'meet document' => MeetDocumentExtraction::schema(),
        ];
        foreach ($schemas as $name => $schema) {
            $this->assertIsArray($schema, $name);
            $this->assertFalse(AnthropicProvider::compiles($schema), "{$name}: past the API's limits, so it is not sent as a format");
        }
    }

    public function testAnthropicLeavesTheFallbackOffForModelsWithoutIt(): void
    {
        $params = (new AnthropicProvider())->params(new AiRequest('t', 'translation', 'x'), 'claude-haiku-5-5', self::LIMITS);

        $this->assertArrayNotHasKey('fallbacks', $params);
        $this->assertArrayNotHasKey('outputConfig', $params);
        $this->assertArrayNotHasKey('system', $params);
    }

    public function testAnthropicNeverRunsWithoutTheKeyFromTheScreen(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No API key');
        (new AnthropicProvider())->complete(
            new AiRequest('t', 'translation', 'x'),
            new Connection(1, Connection::ANTHROPIC, null, null, null),
            'claude-opus-5-5',
            self::LIMITS,
        );
    }

    /** The reasoning is tied to the instructions and tools of its day, and an update changes both. */
    public function testReasoningTheApiNoLongerTakesIsLeftOutAndTheQuestionAskedAgain(): void
    {
        $http = $this->api([
            [400, ['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' =>
                'messages.1.content.0: Invalid `signature` in `thinking` block. The block is bound to a different conversation.']]],
            [200, self::ANSWER],
        ]);

        $response = $this->ask($http, new AiRequest('assistant', 'assistant', 'And then?', messages: self::CONVERSATION));

        $this->assertSame('Ready.', $response->text);
        $types = fn(int $i): array => array_column($http->sent[$i]['messages'][1]['content'], 'type');
        $this->assertSame(['thinking', 'tool_use'], $types(0));
        $this->assertSame(['tool_use'], $types(1));
    }

    /** The SDK's own retry gave a call that ran out of time all of it again. */
    public function testABusyServiceIsAskedOnceMoreAndNoMore(): void
    {
        $busy = [529, ['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']]];
        $request = new AiRequest('t', 'translation', 'x');

        $this->assertSame('Ready.', $this->ask($this->api([$busy, [200, self::ANSWER]]), $request)->text);

        $http = $this->api([$busy, $busy, $busy]);
        try {
            $this->ask($http, $request);
            $this->fail('It never answered.');
        } catch (APIStatusException) {
            $this->assertCount(2, $http->sent);
        }
    }

    /** An answer with no words was sent back as an empty turn, which both services refuse from then on. */
    public function testAnEmptyAnswerIsNotSentBack(): void
    {
        $turns = [['role' => 'user', 'text' => 'A'], ['role' => 'assistant', 'text' => ''], ['role' => 'user', 'text' => 'B']];

        $this->assertSame(['user'], array_column(AnthropicProvider::conversation($turns), 'role'));
        $this->assertSame(['user', 'user'], array_column(OpenAiCompatibleProvider::conversation($turns), 'role'));
    }

    private const ANSWER = [
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
        'content' => [['type' => 'text', 'text' => 'Ready.']], 'stop_reason' => 'end_turn', 'stop_sequence' => null,
        'usage' => ['input_tokens' => 10, 'output_tokens' => 2],
    ];

    private function ask(ClientInterface $http, AiRequest $request): AiResponse
    {
        return (new AnthropicProvider($http, 0))->complete(
            $request,
            new Connection(1, Connection::ANTHROPIC, null, 'key-of-a-test', null),
            'claude-opus-5-5',
            self::LIMITS,
        );
    }

    /**
     * Anthropic's API, answering these in turn.
     *
     * @param list<array{int, array<string, mixed>}> $answers
     */
    private function api(array $answers): ClientInterface
    {
        return new class ($answers) implements ClientInterface {
            /**
             * @var list<array<string, mixed>>
             */
            public array $sent = [];

            /**
             * @param list<array{int, array<string, mixed>}> $answers
             */
            public function __construct(private array $answers)
            {
            }

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->sent[] = json_decode((string)$request->getBody(), true);
                [$status, $body] = array_shift($this->answers) ?? [500, []];

                return new PsrResponse($status, ['Content-Type' => 'application/json'], (string)json_encode($body));
            }
        };
    }

    /** A conversation with tools, as the assistant sends it. */
    private const CONVERSATION = [
        ['role' => 'user', 'text' => 'How do I enter a meet?'],
        ['role' => 'assistant', 'text' => '', 'calls' => [['id' => 'c1', 'name' => 'search_help', 'input' => []]], 'raw' => [
            'anthropic' => [
                ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'],
                ['type' => 'tool_use', 'id' => 'c1', 'name' => 'search_help', 'input' => []],
            ],
        ]],
        ['role' => 'tool', 'results' => [['id' => 'c1', 'name' => 'search_help', 'content' => '{"topics":[]}']]],
        ['role' => 'user', 'text' => 'And then?'],
    ];

    public function testAnthropicSendsTheConversationBackAsItCame(): void
    {
        $request = new AiRequest('assistant', 'assistant', 'And then?', 'Be brief.', messages: self::CONVERSATION, tools: [
            ['name' => 'search_help', 'description' => 'Search.', 'schema' => ['type' => 'object', 'properties' => []]],
        ]);
        [$wire] = MessageCreateParams::parseRequest(
            (new AnthropicProvider())->params($request, 'claude-opus-5-5', self::LIMITS),
            null,
        );
        $json = (string)json_encode($wire);
        $wire = json_decode($json, true);

        $this->assertSame('search_help', $wire['tools'][0]['name']);
        $this->assertArrayHasKey('input_schema', $wire['tools'][0]);
        $this->assertSame(['user', 'assistant', 'user'], array_column($wire['messages'], 'role'), 'the tool results and the next question are one turn');
        $this->assertSame('sig', $wire['messages'][1]['content'][0]['signature'], 'the model’s reasoning goes back unchanged');
        $this->assertStringContainsString('"name":"search_help","input":{}', $json, 'an empty input is an object');
        $this->assertSame(['tool_result', 'text'], array_column($wire['messages'][2]['content'], 'type'));
        $this->assertSame('c1', $wire['messages'][2]['content'][0]['tool_use_id']);

        // Another provider's answer has no blocks of this one: it is rebuilt from the calls.
        $other = self::CONVERSATION;
        unset($other[1]['raw']);
        $rebuilt = AnthropicProvider::conversation($other);
        $this->assertSame(['tool_use'], array_column($rebuilt[1]['content'], 'type'));
    }

    public function testOpenAiCompatibleCallsToolsAndIsAnsweredInToolMessages(): void
    {
        $http = new class extends Client {
            /**
             * @var list<array<string, mixed>>
             */
            public array $sent = [];

            public function post(string $url, mixed $data = [], array $options = []): Response
            {
                $this->sent[] = json_decode((string)$data, true);

                return new Response(['HTTP/1.1 200 OK', 'Content-Type: application/json'], (string)json_encode([
                    'model' => 'llama',
                    'choices' => [['message' => ['content' => null, 'tool_calls' => [
                        ['id' => 'call_9', 'type' => 'function', 'function' => ['name' => 'read_help', 'arguments' => '{"slug":"seasons"}']],
                    ]], 'finish_reason' => 'tool_calls']],
                ]));
            }
        };
        $request = new AiRequest('assistant', 'assistant', 'And then?', messages: self::CONVERSATION, tools: [
            ['name' => 'read_help', 'description' => 'Read.', 'schema' => ['type' => 'object', 'properties' => []]],
        ]);
        $response = (new OpenAiCompatibleProvider($http))->complete(
            $request,
            new Connection(2, Connection::OPENAI, 'http://models.example.invalid/v1/', null, 'llama'),
            'llama',
            self::LIMITS,
        );

        $this->assertSame([['id' => 'call_9', 'name' => 'read_help', 'input' => ['slug' => 'seasons']]], $response->toolCalls);
        $body = $http->sent[0];
        $this->assertSame('function', $body['tools'][0]['type']);
        $this->assertSame(['user', 'assistant', 'tool', 'user'], array_column($body['messages'], 'role'));
        $this->assertSame('{}', $body['messages'][1]['tool_calls'][0]['function']['arguments']);
        $this->assertSame('c1', $body['messages'][2]['tool_call_id']);
    }

    public function testOpenAiCompatibleSendsTheSchemaAndFallsBackWhenTheServerRefusesIt(): void
    {
        $http = new class extends Client {
            /**
             * @var list<array{url: string, body: array<string, mixed>, headers: array<string, string>}>
             */
            public array $sent = [];

            public function post(string $url, mixed $data = [], array $options = []): Response
            {
                $this->sent[] = ['url' => $url, 'body' => json_decode((string)$data, true), 'headers' => $options['headers']];
                if (count($this->sent) === 1) {
                    return new Response(['HTTP/1.1 400 Bad Request'], '{"error": "response_format not supported"}');
                }

                return new Response(['HTTP/1.1 200 OK', 'Content-Type: application/json'], (string)json_encode([
                    'model' => 'llama-local',
                    'choices' => [['message' => ['content' => '{"title": "Gala"}'], 'finish_reason' => 'stop']],
                    'usage' => ['prompt_tokens' => 40, 'completion_tokens' => 6],
                ]));
            }
        };
        $connection = new Connection(2, Connection::OPENAI, 'http://models.example.invalid/v1/', 'sk-local', 'llama');

        $response = (new OpenAiCompatibleProvider($http))->complete(
            new AiRequest('extract', 'extraction', 'An email', 'Read it.', self::SCHEMA),
            $connection,
            'llama',
            self::LIMITS,
        );

        $this->assertSame('{"title": "Gala"}', $response->text);
        $this->assertSame(40, $response->inputTokens);
        $this->assertCount(2, $http->sent);
        $this->assertSame('http://models.example.invalid/v1/chat/completions', $http->sent[0]['url']);
        $this->assertSame('Bearer sk-local', $http->sent[0]['headers']['Authorization']);
        $this->assertSame(self::SCHEMA, $http->sent[0]['body']['response_format']['json_schema']['schema']);
        $this->assertArrayNotHasKey('response_format', $http->sent[1]['body']);
        $this->assertStringContainsString('JSON Schema', $http->sent[1]['body']['messages'][0]['content']);
    }
}
