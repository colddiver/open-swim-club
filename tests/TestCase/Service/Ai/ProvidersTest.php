<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Ai;

use App\Service\Ai\AiRequest;
use App\Service\Ai\Connection;
use App\Service\Ai\Provider\AnthropicProvider;
use App\Service\Ai\Provider\OpenAiCompatibleProvider;
use App\Test\TestCase\AppTestCase;
use Cake\Http\Client;
use Cake\Http\Client\Response;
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
