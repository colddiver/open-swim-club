<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Let a guest swim in a lane.
 *
 * `season_practices_season_memberships` has carried a nullable `lane` since the beginning, so a
 * registered swimmer could always be recorded as present without one. Guests had no such column,
 * which is why every guest landed in the "no lane" pile and stayed there: there was nowhere to
 * write the lane even if the screen had offered to.
 *
 * Nullable, like the members' column, and for the same reason. "Somebody was here but I do not
 * know where they swam" is a real answer and worth keeping -- it is better than the attendance
 * going unrecorded because the coach could not say which lane.
 */
class AddLaneToPracticeGuests extends BaseMigration
{
    public function up(): void
    {
        $this->table('season_practice_guests')
            ->addColumn('lane', 'smallinteger', [
                'default' => null,
                'null' => true,
                'signed' => false,
                'after' => 'name',
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('season_practice_guests')
            ->removeColumn('lane')
            ->update();
    }
}
