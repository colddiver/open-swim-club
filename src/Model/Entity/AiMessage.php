<?php
declare(strict_types=1);

namespace App\Model\Entity;

/**
 * One turn of an assistant conversation.
 *
 * @property int $id
 * @property int $ai_conversation_id
 * @property string $role
 * @property array<string, mixed> $content
 * @property int|null $ai_run_id
 * @property \Cake\I18n\DateTime|null $created
 * @property \App\Model\Entity\AiConversation $ai_conversation
 */
class AiMessage extends AppEntity
{
    protected array $_accessible = [
        'ai_conversation_id' => true,
        'role' => true,
        'content' => true,
        'ai_run_id' => true,
    ];
}
