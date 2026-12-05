<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Add state_code to locations.
 *
 * HERE API returns address.stateCode (ISO 3166-2 subdivision code, e.g. "QC", "ON", "NY").
 * This is language-independent so it is stored as a physical column, not via TranslateBehavior.
 *
 * A host whose own schema already carries the column and its index (Open Swim Club's baseline does) gets
 * neither added a second time.
 *
 * Run: bin/cake migrations migrate --plugin HereGeocoding
 */
class AddStateCodeToLocations extends BaseMigration
{
    public function up(): void
    {
        $table = $this->table('locations');
        if (!$table->hasColumn('state_code')) {
            $table->addColumn('state_code', 'string', [
                'limit'   => 10,
                'null'    => true,
                'default' => null,
                'comment' => 'ISO 3166-2 subdivision code (e.g. QC, ON, NY) from HERE API address.stateCode',
                'after'   => 'country_code',
            ]);
        }
        if (!$table->hasIndexByName('idx_locations_state_code')) {
            $table->addIndex(['state_code'], ['name' => 'idx_locations_state_code']);
        }
        $table->update();
    }

    /**
     * Leaves the column where it is, for the reason CreateLocations::down() gives: on Open Swim Club the host's
     * baseline owns it, and up() may have added nothing.
     */
    public function down(): void
    {
    }
}
