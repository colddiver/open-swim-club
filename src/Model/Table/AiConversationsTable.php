<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * The admin assistant's conversations (App\Service\Ai\Assistant\Assistant).
 *
 * @property \App\Model\Table\AiMessagesTable&\Cake\ORM\Association\HasMany $AiMessages
 * @property \App\Model\Table\UsersTable&\Cake\ORM\Association\BelongsTo $Users
 * @method \App\Model\Entity\AiConversation newEntity(array<mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\AiConversation get(mixed $primaryKey, array<string, mixed>|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\AiConversation saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class AiConversationsTable extends Table
{
    /** Days a conversation is kept after its last message. */
    public const KEEP_DAYS = 90;

    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('ai_conversations');
        $this->setDisplayField('title');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp');
        $this->belongsTo('Users', ['foreignKey' => 'user_id', 'joinType' => 'INNER']);
        $this->hasMany('AiMessages', [
            'foreignKey' => 'ai_conversation_id',
            'dependent' => true,
            'sort' => ['AiMessages.id' => 'ASC'],
        ]);
    }

    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->uuid('user_id')
            ->requirePresence('user_id', 'create')
            ->scalar('title')
            ->maxLength('title', 255);
    }
}
