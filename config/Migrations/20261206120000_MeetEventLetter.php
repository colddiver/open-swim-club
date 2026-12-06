<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The letter after a host's event number: `1A`, `1B`, `101U`.
 *
 * Meet Manager splits an event into age groups (and masters relays into age bands and genders)
 * under one number, each group its own event with a letter: `1A` is the 25 fly for girls 8 and
 * under, `1B` the same for boys. An entry file names the event by number and letter, so both are
 * needed to enter a swimmer in the right one. Before this column the letter was dropped on import
 * and every group under a number overwrote the one before it.
 *
 * Null for an event that has no letter, which is most of them at a meet without age groups.
 */
class MeetEventLetter extends BaseMigration
{
    public function change(): void
    {
        $this->table('meet_session_events')
            ->addColumn('event_letter', 'char', [
                'limit' => 1,
                'null' => true,
                'default' => null,
                'after' => 'event_number',
                'comment' => 'The letter after the host\'s event number (1A, 101U); null when there is none',
            ])
            ->update();
    }
}
