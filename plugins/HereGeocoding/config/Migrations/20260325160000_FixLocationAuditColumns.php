<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Fix created_by / modified_by on the locations table.
 *
 * The first version of CreateLocations declared these as integer, but user IDs in this app are
 * UUIDs (char 36). The WhoDidIt behavior tries to store a UUID string and CakePHP throws an
 * InvalidArgumentException on save.
 *
 * Only a table built by that first version needs this. It is dated before CreateLocations, so on a
 * fresh database it runs while there is no table yet, and CreateLocations now creates the columns
 * as strings; a host whose own schema already carries the table (Open Swim Club's baseline does) has them
 * as strings too. Either way there is nothing to change, and this leaves it alone.
 */
class FixLocationAuditColumns extends BaseMigration
{
    public function up(): void
    {
        $table = $this->table('locations');
        if (!$table->exists() || $table->getColumn('created_by')?->getType() !== 'integer') {
            return;
        }

        $table
            ->changeColumn('created_by', 'string', [
                'limit'   => 36,
                'null'    => true,
                'default' => null,
            ])
            ->changeColumn('modified_by', 'string', [
                'limit'   => 36,
                'null'    => true,
                'default' => null,
            ])
            ->update();
    }

    public function down(): void
    {
        // Rolled back after CreateLocations has dropped the table, there is nothing left to change.
        $table = $this->table('locations');
        if (!$table->exists()) {
            return;
        }

        $table
            ->changeColumn('created_by', 'integer', [
                'limit'   => 10,
                'signed'  => false,
                'null'    => true,
                'default' => null,
            ])
            ->changeColumn('modified_by', 'integer', [
                'limit'   => 10,
                'signed'  => false,
                'null'    => true,
                'default' => null,
            ])
            ->update();
    }
}
