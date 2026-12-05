<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Creates the locations table used by the HereGeocoding plugin.
 *
 * Stores geocoded result data from the HERE API. The geographic names (title, label, country_name,
 * state, county, city, district, street) are translated by LocationsTable through the shared
 * content_translations EAV table with `defaultLocale => ''`, so every value, the default language
 * included, lives there and none of them has a column here. Run the host's own migrations first so
 * that table exists.
 *
 * A host may already carry this table in its own schema -- Open Swim Club's baseline does -- and then there
 * is nothing to create: the migration is recorded as applied and the table is left as it is.
 *
 * Run: bin/cake migrations migrate --plugin HereGeocoding
 */
class CreateLocations extends BaseMigration
{
    public function up(): void
    {
        if ($this->hasTable('locations')) {
            return;
        }

        $this->table('locations', ['signed' => false])
            // HERE API identifier — used for deduplication
            ->addColumn('here_id', 'string', [
                'limit'   => 255,
                'null'    => true,
                'default' => null,
                'comment' => 'HERE API item.id',
            ])
            // item.resultType: houseNumber, place, locality, administrativeArea, etc.
            ->addColumn('result_type', 'string', [
                'limit'   => 50,
                'null'    => true,
                'default' => null,
            ])
            ->addColumn('house_number', 'string', [
                'limit'   => 50,
                'null'    => true,
                'default' => null,
            ])
            ->addColumn('postal_code', 'string', [
                'limit'   => 20,
                'null'    => true,
                'default' => null,
            ])
            ->addColumn('country_code', 'string', [
                'limit'   => 10,
                'null'    => true,
                'default' => null,
                'comment' => 'ISO 3166-1 alpha-3',
            ])
            ->addColumn('lat', 'decimal', [
                'precision' => 10,
                'scale'     => 6,
                'null'      => true,
                'default'   => null,
            ])
            ->addColumn('lng', 'decimal', [
                'precision' => 10,
                'scale'     => 6,
                'null'      => true,
                'default'   => null,
            ])
            // — Timestamps / audit —
            ->addColumn('created', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('modified', 'datetime', ['null' => true, 'default' => null])
            // User ids are UUIDs.
            ->addColumn('created_by', 'string', [
                'limit'   => 36,
                'null'    => true,
                'default' => null,
            ])
            ->addColumn('modified_by', 'string', [
                'limit'   => 36,
                'null'    => true,
                'default' => null,
            ])
            ->addIndex(['here_id'], ['unique' => true, 'name' => 'uq_locations_here_id'])
            ->create();
    }

    /**
     * Leaves the table where it is.
     *
     * up() creates nothing on a host whose schema already has it, and nothing records which case
     * applied, so dropping here took Open Swim Club's own table -- every member's and venue's address -- with
     * a plugin rollback. Addresses are data, not plugin scaffolding: drop the table by hand if that
     * is really what is wanted.
     */
    public function down(): void
    {
    }
}
