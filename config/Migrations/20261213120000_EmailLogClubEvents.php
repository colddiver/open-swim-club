<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Which club events a group email announced.
 *
 * Campaigns about an event used to go out with nothing tying them to the event, and often with no
 * event at all: it was missing from the calendar, its page, the RSVP and the next newsletter. A
 * campaign started from an event, or confirmed as being about one when it is sent, is now linked to
 * it, so the event shows when it was announced and the log shows what it announced.
 *
 * Both sides cascade: deleting an event or pruning a log takes the link with it.
 */
class EmailLogClubEvents extends BaseMigration
{
    public function change(): void
    {
        $this->table('email_log_club_events')
            ->addColumn('email_log_id', 'integer', [
                'null' => false,
                'comment' => 'The group email (email_logs.id)',
            ])
            ->addColumn('club_event_id', 'integer', [
                'null' => false,
                'signed' => false,
                'comment' => 'The club event it announced',
            ])
            ->addColumn('created', 'datetime', [
                'null' => true,
                'default' => null,
                'comment' => 'When the link was made (UTC)',
            ])
            ->addIndex(['email_log_id', 'club_event_id'], ['unique' => true, 'name' => 'email_log_club_event'])
            ->addIndex(['club_event_id'], ['name' => 'club_event_id'])
            ->addForeignKey('email_log_id', 'email_logs', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
                'constraint' => 'fk_email_log_club_events_log',
            ])
            ->addForeignKey('club_event_id', 'club_events', 'id', [
                'delete' => 'CASCADE',
                'update' => 'NO_ACTION',
                'constraint' => 'fk_email_log_club_events_event',
            ])
            ->create();
    }
}
