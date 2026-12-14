<?php
declare(strict_types=1);

namespace App\Model\Entity;

/**
 * An assistant conversation.
 *
 * @property int $id
 * @property string $user_id
 * @property string $title
 * @property int $tokens
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property \App\Model\Entity\User $user
 * @property \App\Model\Entity\AiMessage[] $ai_messages
 */
class AiConversation extends AppEntity
{
    protected array $_accessible = [
        'user_id' => true,
        'title' => true,
        'tokens' => true,
    ];
}
