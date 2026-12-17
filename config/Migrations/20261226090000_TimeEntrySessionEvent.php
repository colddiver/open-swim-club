<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Which event of the meet's program a time from the timekeeper sheet was swum in.
 *
 * The swim event does not say: a meet can hold heats and a final of the same one. Null for imported
 * results and practice times. No time saved from the sheet exists yet to fill in: until now every
 * save failed.
 */
class TimeEntrySessionEvent extends BaseMigration
{
    public function change(): void
    {
        $this->table('swim_time_entries')
            ->addColumn('meet_session_event_id', 'integer', [
                'null' => true, 'default' => null, 'signed' => false, 'after' => 'practice_id',
                'comment' => 'From the timekeeper sheet only',
            ])
            ->addIndex(['meet_session_event_id'], ['name' => 'swim_time_entries_meet_session_event_id'])
            ->addForeignKey('meet_session_event_id', 'meet_session_events', 'id', [
                'delete' => 'SET_NULL', 'update' => 'NO_ACTION',
                'constraint' => 'fk_swim_time_entries_meet_session_event',
            ])
            ->update();
    }
}
