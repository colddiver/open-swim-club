<?php
declare(strict_types=1);

namespace App\Service\Ai;

use App\Lib\HeldSession;
use App\Model\Table\AiRunsTable;
use App\Service\Ai\Provider\AnthropicProvider;
use App\Service\Ai\Provider\FixtureProvider;
use App\Service\Ai\Provider\OpenAiCompatibleProvider;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use Throwable;

/**
 * The one gateway every AI feature goes through (Docs/ai-assistance.md, section 2).
 *
 * It picks the connection for the task's category, refuses what may not be sent and input over the
 * category's cap, calls the provider, checks the answer (against the request's schema, then the
 * task's own check), records the run in ai_runs, and turns any failure into
 * AiUnavailableException. Nothing it returns is saved: the caller shows it for a person to review.
 */
class AiClient
{
    /**
     * @var array<string, \App\Service\Ai\Provider\ProviderInterface>
     */
    private array $providers;

    /**
     * The keys in use, for describe() to leave out of what it says.
     *
     * @var array<string, string>
     */
    private static array $keys = [];

    /**
     * @param array<string, \App\Service\Ai\Provider\ProviderInterface> $providers By connection type (tests)
     */
    public function __construct(private readonly AiSettings $settings, array $providers = [])
    {
        $this->providers = $providers + [
            Connection::ANTHROPIC => new AnthropicProvider(),
            Connection::OPENAI => new OpenAiCompatibleProvider(),
            Connection::FIXTURE => new FixtureProvider(),
        ];
    }

    public static function fromSettings(): self
    {
        return new self(AiSettings::load());
    }

    public function settings(): AiSettings
    {
        return $this->settings;
    }

    public function isEnabled(string $category): bool
    {
        return $this->settings->isEnabled($category);
    }

    /**
     * Run a request and return the answer.
     *
     * @param callable(\App\Service\Ai\AiResponse): (string|null)|null $check The task's own check:
     *   a message refuses the answer
     * @throws \App\Service\Ai\AiUnavailableException
     */
    public function run(AiRequest $request, ?callable $check = null): AiResponse
    {
        $category = $this->settings->category($request->category);
        // Switched off is the same as not set up: the caller is told AI is unavailable.
        $connection = $this->settings->isEnabled($request->category)
            ? $this->settings->connection((int)$category['connection'])
            : null;

        return $this->call($request, $connection, $category['model'], $category, $check);
    }

    /**
     * A one-line request on one connection, whatever the categories say: the settings screen's
     * *Test* button and `bin/cake ai_check`.
     *
     * @throws \App\Service\Ai\AiUnavailableException
     */
    public function test(int $connectionNumber, ?string $userId = null): AiResponse
    {
        $request = new AiRequest('connection_test', 'test', 'Reply with the single word: ready', userId: $userId);

        return $this->call(
            $request,
            $this->settings->connection($connectionNumber),
            null,
            ['timeout' => 30, 'max_tokens' => 1000, 'max_input_chars' => 1000],
        );
    }

    /**
     * Whether a connection's model reads images: it is shown a number it cannot guess, drawn in a
     * picture, and asked to write it. A model that refuses images, errs on them or misreads the
     * number does not read them. The settings screen's *Test* records the answer, and the tasks
     * that send pictures (alt text, photos of workouts) are offered only where it was yes.
     */
    public function testImages(int $connectionNumber, ?string $userId = null, ?string $number = null): bool
    {
        // A test passes its own number; a real run draws one nobody could guess.
        $number ??= (string)random_int(100000, 999999);
        $request = new AiRequest(
            'connection_image_test',
            'test',
            'What number is written in this picture? Reply with the digits only.',
            userId: $userId,
            images: [['media_type' => 'image/png', 'data' => base64_encode(self::numberPicture($number))]],
        );
        try {
            $answer = $this->call(
                $request,
                $this->settings->connection($connectionNumber),
                null,
                ['timeout' => 60, 'max_tokens' => 1000, 'max_input_chars' => 1000],
            );
        } catch (AiUnavailableException | AiRefusedException) {
            return false;
        }

        return str_contains((string)preg_replace('/\D+/', '', $answer->text), $number);
    }

    /**
     * A PNG of a number, large and black on white.
     */
    public static function numberPicture(string $number): string
    {
        $small = imagecreatetruecolor(8 * strlen($number) + 8, 20);
        imagefill($small, 0, 0, (int)imagecolorallocate($small, 255, 255, 255));
        imagestring($small, 5, 4, 2, $number, (int)imagecolorallocate($small, 0, 0, 0));
        $width = imagesx($small) * 6;
        $height = imagesy($small) * 6;
        $big = imagecreatetruecolor($width, $height);
        imagecopyresized($big, $small, 0, 0, 0, 0, $width, $height, imagesx($small), imagesy($small));
        ob_start();
        imagepng($big);

        return (string)ob_get_clean();
    }

    /**
     * @param array{timeout: int, max_tokens: int, max_input_chars: int} $limits
     * @param callable(\App\Service\Ai\AiResponse): (string|null)|null $check
     */
    private function call(
        AiRequest $request,
        ?Connection $connection,
        ?string $model,
        array $limits,
        ?callable $check = null,
    ): AiResponse {
        $default = $connection?->type === Connection::ANTHROPIC ? AnthropicProvider::DEFAULT_MODEL : null;
        $model ??= $connection->model ?? $default;
        $run = [
            'task' => $request->task,
            'category' => $request->category,
            'connection' => $connection?->number,
            'provider' => $connection?->type,
            'model' => $model,
            'user_id' => $request->userId,
            'record_source' => $request->recordSource,
            'record_id' => $request->recordId !== null ? (string)$request->recordId : null,
        ];

        if ($connection === null || $model === null) {
            $this->record($run + ['outcome' => AiRunsTable::OUTCOME_OFF]);
            throw new AiUnavailableException("AI is off for {$request->category}.");
        }
        if ($request->memberData && !$this->settings->sendsMemberData()) {
            $this->record($run + [
                'outcome' => AiRunsTable::OUTCOME_REFUSED,
                'error' => 'Member data may not be sent.',
            ]);
            throw new AiRefusedException('Member data may not leave the server.');
        }
        $size = mb_strlen($request->prompt) + mb_strlen((string)$request->system)
            + ($request->messages !== []
                ? mb_strlen((string)json_encode($request->messages, JSON_UNESCAPED_UNICODE))
                : 0);
        if ($size > $limits['max_input_chars']) {
            $this->record($run + [
                'outcome' => AiRunsTable::OUTCOME_REFUSED,
                'error' => "Input of {$size} characters is over the limit of {$limits['max_input_chars']}.",
            ]);
            throw new AiRefusedException('Input too large for this category.');
        }

        $provider = $this->providers[$connection->type] ?? null;
        if ((string)$connection->key !== '') {
            self::$keys[$connection->key] = '…';
        }
        HeldSession::release(); // A model may take minutes.
        $started = hrtime(true);
        try {
            if ($provider === null) {
                throw new AiUnavailableException("No provider for type {$connection->type}.");
            }
            $response = $provider->complete($request, $connection, $model, [
                'timeout' => $limits['timeout'],
                'max_tokens' => $limits['max_tokens'],
            ]);
        } catch (Throwable $e) {
            $outcome = $e instanceof AiRefusedException ? AiRunsTable::OUTCOME_REFUSED : AiRunsTable::OUTCOME_ERROR;
            $this->record($run + [
                'outcome' => $outcome,
                'error' => self::describe($e),
                'latency_ms' => self::elapsed($started),
            ]);
            Log::warning(sprintf('AI %s/%s failed: %s', $request->category, $request->task, self::describe($e)));
            throw $e instanceof AiUnavailableException ? $e : new AiUnavailableException('AI call failed.', 0, $e);
        }

        $spent = [
            'model' => $response->model ?: $model,
            'input_tokens' => $response->inputTokens,
            'output_tokens' => $response->outputTokens,
            'latency_ms' => self::elapsed($started),
        ];
        $problem = null;
        if ($request->schema !== null) {
            $response->data = JsonAnswer::decode($response->text);
            $problem = $response->data === null
                ? 'the answer is not a JSON object'
                : JsonAnswer::problem($response->data, $request->schema);
        }
        $problem ??= $check !== null ? $check($response) : null;
        if ($problem !== null) {
            $this->record($run + $spent + [
                'outcome' => AiRunsTable::OUTCOME_REFUSED,
                'error' => 'Check failed: ' . $problem,
            ]);
            throw new AiRefusedException('The answer failed a check: ' . $problem);
        }
        $response->runId = $this->record($run + $spent + ['outcome' => AiRunsTable::OUTCOME_OK]);

        return $response;
    }

    /**
     * @param array<string, mixed> $data
     * @return int|null The ai_runs id
     */
    private function record(array $data): ?int
    {
        try {
            $runs = TableRegistry::getTableLocator()->get('AiRuns');
            $row = $runs->newEntity($data, ['accessibleFields' => ['*' => true]]);
            $runs->saveOrFail($row);

            return (int)$row->get('id');
        } catch (Throwable $e) {
            Log::error('Could not record an AI run.', ['exception' => $e]);

            return null;
        }
    }

    /** What went wrong, without a key that may have been echoed in it. */
    public static function describe(Throwable $e): string
    {
        $message = $e::class . ': ' . $e->getMessage();
        if ($e->getPrevious() !== null) {
            $message .= ' / ' . $e->getPrevious()->getMessage();
        }
        $message = strtr($message, self::$keys);
        $message = (string)preg_replace('/((?:sk-ant-|sk-|sk_)[A-Za-z0-9]{4})[A-Za-z0-9_-]+/', '$1…', $message);

        return mb_substr($message, 0, 2000);
    }

    private static function elapsed(int|float $started): int
    {
        return (int)round((hrtime(true) - $started) / 1e6);
    }
}
