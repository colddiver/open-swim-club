<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * A group email can go to several groups at once, and its log records all of them.
 *
 * `email_logs.recipient_group` holds their keys joined with commas
 * (`season_members,coaches`), which outgrows the 50 characters a single key needed.
 */
class EmailLogRecipientGroups extends BaseMigration
{
    public function up(): void
    {
        $this->table('email_logs')
            ->changeColumn('recipient_group', 'string', [
                'limit' => 255,
                'null' => true,
                'default' => null,
                'comment' => 'Group keys, comma-joined: season_members | coaches | meet_swimmers | meet_volunteers | '
                    . 'club_executives | committee_members; or individual | trigger:<event> | NULL',
            ])
            ->update();
    }

    public function down(): void
    {
        $this->table('email_logs')
            ->changeColumn('recipient_group', 'string', [
                'limit' => 50,
                'null' => true,
                'default' => null,
                'comment' => 'season_members | meet_swimmers | meet_volunteers | club_executives | committee_members | individual | NULL',
            ])
            ->update();
    }
}
