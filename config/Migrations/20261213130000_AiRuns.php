<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * One row per call to an AI model, failures included (Docs/ai-assistance.md, section 11.1): which
 * task, on which connection and model, for whom and about which record, what it cost in tokens and
 * time, and how it ended (`ok`, `off`, `refused`, `error`).
 *
 * `created` is an instant (UTC), like every `created`. Nothing the model said is kept here.
 */
class AiRuns extends BaseMigration
{
    public function change(): void
    {
        $this->table('ai_runs')
            ->addColumn('task', 'string', ['limit' => 64])
            ->addColumn('category', 'string', ['limit' => 32])
            ->addColumn('connection', 'tinyinteger', ['null' => true, 'default' => null, 'signed' => false])
            ->addColumn('provider', 'string', ['limit' => 32, 'null' => true, 'default' => null])
            ->addColumn('model', 'string', ['limit' => 128, 'null' => true, 'default' => null])
            ->addColumn('user_id', 'uuid', ['null' => true, 'default' => null])
            ->addColumn('record_source', 'string', ['limit' => 64, 'null' => true, 'default' => null])
            ->addColumn('record_id', 'string', ['limit' => 64, 'null' => true, 'default' => null])
            ->addColumn('input_tokens', 'integer', ['null' => true, 'default' => null, 'signed' => false])
            ->addColumn('output_tokens', 'integer', ['null' => true, 'default' => null, 'signed' => false])
            ->addColumn('latency_ms', 'integer', ['null' => true, 'default' => null, 'signed' => false])
            ->addColumn('outcome', 'string', ['limit' => 16])
            ->addColumn('error', 'text', ['null' => true, 'default' => null])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['created'])
            ->addIndex(['category', 'created'])
            ->addIndex(['user_id'])
            ->addForeignKey('user_id', 'users', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->create();
    }
}
