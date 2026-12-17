<?php
declare(strict_types=1);

namespace App\Service\Ai;

/**
 * One request to a model, as a task builds it.
 *
 * The prompt is assembled by the task from named fields, so what is sent is a property of the task
 * class and can be tested (Docs/ai-assistance.md, section 3). `schema` asks for a JSON answer: the
 * provider is told to keep to it, and AiClient checks the answer against it either way.
 */
final class AiRequest
{
    /**
     * @param string $task Feature name, recorded in ai_runs (e.g. `translate_record`)
     * @param string $category One of AiSettings::CATEGORIES
     * @param string $prompt The user message
     * @param string|null $system System instructions
     * @param array<string, mixed>|null $schema JSON Schema of the answer, or null for text
     * @param string|null $recordSource Table alias of the record concerned
     * @param string|int|null $recordId Its id
     * @param string|null $userId Who asked, for the run log
     * @param bool $memberData The prompt holds member data: sent only when `ai_send_member_data` is on
     * @param list<array{media_type: string, data: string}> $images Pictures sent before the prompt, the
     *   data base64-encoded (a scanned page to transcribe). Only a model that reads images can answer.
     * @param list<array<string, mixed>> $messages A conversation, sent in place of the prompt (the
     *   assistant): `['role' => 'user', 'text' => …, 'context' => …]` (what the
     *   model is told with the question, if anything), `['role' => 'assistant', 'text' => …, 'calls' =>
     *   [['id', 'name', 'input']], 'raw' => [provider => blocks]]` and `['role' => 'tool', 'results' =>
     *   [['id', 'name', 'content']]]`. `raw` is the model's own answer, sent back unchanged to the
     *   provider that gave it (its reasoning travels in it); any other provider is sent the rest.
     * @param list<array{name: string, description: string, schema: array<string, mixed>}> $tools
     *   What the model may call; its calls come back in AiResponse::$toolCalls.
     */
    public function __construct(
        public readonly string $task,
        public readonly string $category,
        public readonly string $prompt,
        public readonly ?string $system = null,
        public readonly ?array $schema = null,
        public readonly ?string $recordSource = null,
        public readonly string|int|null $recordId = null,
        public readonly ?string $userId = null,
        public readonly bool $memberData = false,
        public readonly array $images = [],
        public readonly array $messages = [],
        public readonly array $tools = [],
    ) {
    }

    /**
     * What a question of a conversation says to the model: its context, then the question.
     *
     * @param array<string, mixed> $message
     */
    public static function words(array $message): string
    {
        return ltrim(($message['context'] ?? '') . "\n\n" . $message['text']);
    }
}
