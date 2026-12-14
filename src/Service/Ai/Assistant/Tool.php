<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant;

/**
 * Something the assistant's model may call: it reads, never writes (Docs/ai-assistance.md,
 * section 9). A tool sees only what its user's own screens show them.
 */
interface Tool
{
    /** The name the model calls it by: lower case and underscores. */
    public function name(): string;

    /** What it does and when to use it, for the model. */
    public function description(): string;

    /**
     * The JSON Schema of its input: an object.
     *
     * @return array<string, mixed>
     */
    public function schema(): array;

    /**
     * Is it offered to this person at all? A tool they could only be refused is left out of the
     * list the model sees; {@see self::run()} still checks for itself.
     */
    public function available(AssistantContext $context): bool;

    /**
     * Its answer, as text for the model (JSON when it is data). A refusal or a miss is an answer
     * too, said in words: the model reads it and tells the person.
     *
     * @param array<string, mixed> $input
     */
    public function run(array $input, AssistantContext $context): string;
}
