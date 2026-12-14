<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant;

use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Screens the assistant prepared, found again when the person opens them (Docs/ai-assistance.md,
 * 9, 6c).
 *
 * Nothing new is stored. A tool that prepares a screen was called with what goes on it, and that
 * call is kept with the conversation (`ai_messages`) like every other: so the link names the
 * conversation and the call, and the screen reads the call's input back. Only the conversation's
 * owner finds it, and it lasts as long as the conversation does.
 */
final class Drafts
{
    use LocatorAwareTrait;

    /** The query parameter a prepared screen reads. */
    public const PARAM = 'assistant_draft';

    /** How a prepared screen is named in its link: the conversation, then the call. */
    public static function ref(AssistantContext $context): ?string
    {
        if ($context->conversationId === null || $context->callId === null) {
            return null;
        }

        return $context->conversationId . '.' . $context->callId;
    }

    /**
     * The link to a screen prepared by this tool call.
     *
     * @param array<string|int, mixed> $url The screen's route
     */
    public static function link(array $url, AssistantContext $context): string
    {
        return ScreenAccess::url($url) . '?' . self::PARAM . '=' . rawurlencode((string)self::ref($context));
    }

    /**
     * What the tool was called with, if this person owns the conversation and the call was to
     * that tool; otherwise null.
     *
     * @return array<string, mixed>|null
     */
    public function find(string $userId, string $ref, string $tool): ?array
    {
        if ($userId === '' || !preg_match('/^(\d+)\.([A-Za-z0-9_-]{1,128})$/', $ref, $m)) {
            return null;
        }
        $owned = $this->fetchTable('AiConversations')->exists(['id' => (int)$m[1], 'user_id' => $userId]);
        if (!$owned) {
            return null;
        }
        $messages = $this->fetchTable('AiMessages')->find()
            ->where(['ai_conversation_id' => (int)$m[1], 'role' => 'assistant'])
            ->orderBy(['id' => 'DESC'])
            ->all();
        foreach ($messages as $message) {
            foreach ((array)($message->get('content')['calls'] ?? []) as $call) {
                if (($call['id'] ?? null) === $m[2] && ($call['name'] ?? null) === $tool) {
                    return (array)($call['input'] ?? []);
                }
            }
        }

        return null;
    }
}
