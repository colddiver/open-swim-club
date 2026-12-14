<?php
declare(strict_types=1);

namespace App\Service\Ai\Provider;

use App\Service\Ai\AiRequest;
use App\Service\Ai\AiResponse;
use App\Service\Ai\Connection;
use RuntimeException;
use Throwable;

/**
 * Recorded answers, so every AI feature is tested, and can be shown, without a network or a key.
 *
 * An answer is looked up by task: queued in code (queue()), or read from
 * `tests/Fixture/ai/<task>.json` (`{"text": "..."}`), or from the folder a fixture connection's
 * endpoint names.
 */
class FixtureProvider implements ProviderInterface
{
    /**
     * @var array<string, list<\App\Service\Ai\AiResponse|\Throwable|string>>
     */
    private static array $queue = [];

    /**
     * Every request this provider was given, for a test to read what was sent.
     *
     * @var list<\App\Service\Ai\AiRequest>
     */
    public static array $received = [];

    /** The next answer for a task: its text, a whole response (tool calls), or an exception to throw. */
    public static function queue(string $task, string|Throwable|AiResponse $answer): void
    {
        self::$queue[$task][] = $answer;
    }

    public static function reset(): void
    {
        self::$queue = [];
        self::$received = [];
    }

    public function complete(AiRequest $request, Connection $connection, string $model, array $limits): AiResponse
    {
        self::$received[] = $request;
        if (!empty(self::$queue[$request->task])) {
            $answer = array_shift(self::$queue[$request->task]);
        } else {
            $folder = $connection->endpoint ?: ROOT . DS . 'tests' . DS . 'Fixture' . DS . 'ai';
            $file = $folder . DS . basename($request->task) . '.json';
            if (!is_file($file)) {
                throw new RuntimeException("No recorded answer for task {$request->task}.");
            }
            $answer = (string)(json_decode((string)file_get_contents($file), true)['text'] ?? '');
        }
        if ($answer instanceof Throwable) {
            throw $answer;
        }
        if ($answer instanceof AiResponse) {
            return $answer;
        }

        return new AiResponse(
            $answer,
            $model,
            (int)ceil(mb_strlen($request->prompt . $request->system) / 4),
            (int)ceil(mb_strlen($answer) / 4),
        );
    }
}
