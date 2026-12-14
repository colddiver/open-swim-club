<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The admin assistant's conversations (Docs/ai-assistance.md, section 9): kept so they can be
 * resumed and audited, deleted 90 days after their last message (Assistant::prune(), whenever one starts).
 *
 * - `ai_conversations`: whose, a title (its first question), the tokens spent on it so far.
 * - `ai_messages`: each turn in order: the person's question, the model's answer or its tool calls,
 *   the tools' results. `content` is JSON in the shape AiRequest::$messages takes, sent back as it
 *   is on the next question: a conversation is only ever appended to.
 */
class AiConversations extends BaseMigration
{
    public function change(): void
    {
        $this->table('ai_conversations', ['id' => false, 'primary_key' => ['id']])
            ->addColumn('id', 'integer', ['autoIncrement' => true, 'null' => false, 'signed' => false])
            ->addColumn('user_id', 'uuid', ['null' => false])
            ->addColumn('title', 'string', ['limit' => 255, 'null' => false, 'default' => ''])
            ->addColumn('tokens', 'integer', ['null' => false, 'signed' => false, 'default' => 0, 'comment' => 'Input and output tokens spent, all turns'])
            ->addColumn('created', 'datetime', ['null' => true])
            ->addColumn('modified', 'datetime', ['null' => true])
            ->addIndex(['user_id', 'modified'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
            ->create();

        $this->table('ai_messages', ['id' => false, 'primary_key' => ['id']])
            ->addColumn('id', 'integer', ['autoIncrement' => true, 'null' => false, 'signed' => false])
            ->addColumn('ai_conversation_id', 'integer', ['null' => false, 'signed' => false])
            ->addColumn('role', 'string', ['limit' => 10, 'null' => false, 'comment' => 'user, assistant or tool'])
            ->addColumn('content', 'text', ['limit' => 4294967295, 'null' => false, 'comment' => 'JSON, as AiRequest::$messages'])
            ->addColumn('ai_run_id', 'integer', ['null' => true, 'signed' => false, 'comment' => 'The model call that wrote it'])
            ->addColumn('created', 'datetime', ['null' => true])
            ->addIndex(['ai_conversation_id', 'id'])
            ->addForeignKey('ai_conversation_id', 'ai_conversations', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
            ->create();
    }
}
