<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant;

/**
 * Who is asking, and in which language: what every tool checks before it answers.
 */
final class AssistantContext
{
    /**
     * @param \Cake\Datasource\EntityInterface $identity The signed-in user, as the screens see them
     */
    public function __construct(
        public readonly mixed $identity,
        public readonly string $userId,
        public readonly string $locale,
        public readonly ?int $conversationId = null,
        public readonly ?string $callId = null,
    ) {
    }

    /**
     * The same person, running one tool call of a conversation: what a tool that prepares a screen
     * names in its link (Drafts::ref()).
     */
    public function withCall(int $conversationId, string $callId): self
    {
        return new self($this->identity, $this->userId, $this->locale, $conversationId, $callId);
    }
}
