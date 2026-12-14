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
    ) {
    }
}
