<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * One turn of an assistant conversation: `content` in the shape AiRequest::$messages takes.
 *
 * @property \App\Model\Table\AiConversationsTable&\Cake\ORM\Association\BelongsTo $AiConversations
 * @method \App\Model\Entity\AiMessage newEntity(array<mixed> $data, array<string, mixed> $options = [])
 * @method \App\Model\Entity\AiMessage saveOrFail(\Cake\Datasource\EntityInterface $entity, array<string, mixed> $options = [])
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class AiMessagesTable extends Table
{
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->setTable('ai_messages');
        $this->setPrimaryKey('id');
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => ['created' => 'new']]]);
        $this->belongsTo('AiConversations', ['foreignKey' => 'ai_conversation_id', 'joinType' => 'INNER']);
        $this->getSchema()->setColumnType('content', 'json');
    }

    public function validationDefault(Validator $validator): Validator
    {
        return $validator
            ->integer('ai_conversation_id')
            ->inList('role', ['user', 'assistant', 'tool']);
    }
}
