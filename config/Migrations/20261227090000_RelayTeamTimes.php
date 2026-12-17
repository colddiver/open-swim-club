<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The relay team a time from the timekeeper sheet belongs to: one time for a team, so it is unique.
 *
 * A relay swims in no age group of its own, so the age group may now be missing. It stays optional
 * on the way down: relay times saved by then have none.
 */
class RelayTeamTimes extends BaseMigration
{
    public function up(): void
    {
        $this->table('swim_time_entries')
            ->changeColumn('swim_age_group_id', 'integer', [
                'null' => true, 'default' => null, 'signed' => true, 'comment' => 'Null for a relay',
            ])
            ->addColumn('meet_relay_team_id', 'integer', [
                'null' => true, 'default' => null, 'signed' => false, 'after' => 'meet_session_event_id',
                'comment' => 'From the timekeeper sheet only',
            ])
            ->addIndex(['meet_relay_team_id'], ['name' => 'swim_time_entries_meet_relay_team_id', 'unique' => true])
            ->addForeignKey('meet_relay_team_id', 'meet_relay_teams', 'id', [
                'delete' => 'SET_NULL', 'update' => 'NO_ACTION',
                'constraint' => 'fk_swim_time_entries_meet_relay_team',
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('swim_time_entries')
            ->dropForeignKey('meet_relay_team_id')
            ->update();
        $this->table('swim_time_entries')
            ->removeIndexByName('swim_time_entries_meet_relay_team_id')
            ->removeColumn('meet_relay_team_id')
            ->update();
    }
}
