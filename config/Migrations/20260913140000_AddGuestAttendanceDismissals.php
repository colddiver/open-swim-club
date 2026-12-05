<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Guest attendance somebody has looked at and decided is not the member it resembles.
 *
 * A guest swimmer is a name a coach typed at the side of the pool, so the only thing tying it to a
 * member is that the two names look alike. That will keep looking alike for ever: without a record
 * of the decision the overview would offer the same pair every week, and a card that cannot be
 * cleared is one that stops being read. Same reasoning as `user_duplicate_dismissals`.
 */
class AddGuestAttendanceDismissals extends BaseMigration
{
    public function up(): void
    {
        $this->table('season_practice_guest_dismissals')
            ->addColumn('season_practice_guest_id', 'integer', [
                'null' => false, 'signed' => false,
            ])
            ->addColumn('user_id', 'char', ['limit' => 36, 'null' => false])
            ->addColumn('created', 'datetime', ['null' => true])
            ->addColumn('created_by', 'char', ['limit' => 36, 'null' => true])
            ->addIndex(['season_practice_guest_id', 'user_id'], [
                'unique' => true, 'name' => 'uq_guest_member_pair',
            ])
            ->create();
    }

    public function down(): void
    {
        $this->table('season_practice_guest_dismissals')->drop()->save();
    }
}
