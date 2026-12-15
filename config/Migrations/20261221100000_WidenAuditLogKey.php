<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Room in `audit_logs.primary_key` for a two-column key.
 *
 * Thirty-six characters hold an integer or a UUID. A link table's key is two columns, which the
 * persister writes as JSON naming both ({"club_practice_group_id":3,"season_practice_id":1234}),
 * and MariaDB refused it: every save through the ORM into such a table failed, the season
 * wizard's practice groups among them.
 */
class WidenAuditLogKey extends BaseMigration
{
    public function up(): void
    {
        $this->table('audit_logs')
            ->changeColumn('primary_key', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->update();
    }

    public function down(): void
    {
        $this->table('audit_logs')
            ->changeColumn('primary_key', 'string', ['limit' => 36, 'null' => true, 'default' => null])
            ->update();
    }
}
