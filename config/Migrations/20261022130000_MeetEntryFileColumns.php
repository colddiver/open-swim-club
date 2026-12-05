<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * What an entry file carries that a meet could not hold.
 *
 * - `meet_swimmers.registration_number`: the swimmer's governing-body registration number (in
 *   Canada, their REMS ID). A member's is on their governing-body registration already; a visiting
 *   swimmer exists only as a meet swimmer, so theirs is kept here -- typed into the wizard, or read
 *   from the entry file their club sent. It is what the governing body checks every entry and
 *   result against.
 * - `meet_session_events.age_min` / `age_max`: the ages an event is open to, as a meet events file
 *   and an entry file both state them. Null means no limit on that side.
 */
class MeetEntryFileColumns extends BaseMigration
{
    public function change(): void
    {
        $this->table('meet_swimmers')
            ->addColumn('registration_number', 'string', [
                'limit' => 20,
                'null' => true,
                'default' => null,
                'after' => 'is_registered_with_governing_body',
                'comment' => 'Governing-body registration number; a member\'s own is on club_governing_body_registrations',
            ])
            ->update();

        $this->table('meet_session_events')
            ->addColumn('age_min', 'integer', [
                'limit' => 3,
                'null' => true,
                'default' => null,
                'signed' => false,
                'after' => 'event_number',
                'comment' => 'Youngest age the event is open to; null = no lower limit',
            ])
            ->addColumn('age_max', 'integer', [
                'limit' => 3,
                'null' => true,
                'default' => null,
                'signed' => false,
                'after' => 'age_min',
                'comment' => 'Oldest age the event is open to; null = no upper limit',
            ])
            ->update();
    }
}
