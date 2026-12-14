<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * What a model found and what a person did with it (Docs/ai-assistance.md, sections 5.4 and 11.1).
 *
 * The first user is the campaign check: one row per activity a group email announces, written
 * when Send is pressed, before there is an email log to point at. `subject_id` is filled in when
 * the email goes, and stays empty for a check whose email was never sent. `payload` is the
 * activity as found, with the words each value came from. `decided_at` and `created` are instants.
 */
class AiSuggestions extends BaseMigration
{
    public function change(): void
    {
        $this->table('ai_suggestions')
            ->addColumn('task', 'string', ['limit' => 64])
            ->addColumn('subject_source', 'string', ['limit' => 64])
            ->addColumn('subject_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('payload', 'text')
            ->addColumn('status', 'string', ['limit' => 16, 'default' => 'proposed'])
            ->addColumn('reason', 'string', ['limit' => 32, 'null' => true, 'default' => null])
            ->addColumn('club_event_id', 'integer', ['null' => true, 'default' => null, 'signed' => false])
            ->addColumn('ai_run_id', 'integer', ['null' => true, 'default' => null])
            ->addColumn('decided_by', 'uuid', ['null' => true, 'default' => null])
            ->addColumn('decided_at', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['subject_source', 'subject_id'])
            ->addIndex(['status'])
            ->addIndex(['club_event_id'])
            ->addForeignKey('club_event_id', 'club_events', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->addForeignKey('decided_by', 'users', 'id', ['delete' => 'SET_NULL', 'update' => 'CASCADE'])
            ->create();
    }
}
