<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The schema as it stands, generated with `bake migration_snapshot` and verified against the
 * live database: every table, column, index and foreign key compared one by one.
 *
 * This replaces the baseline of 2026-08-18 and the 36 migrations that followed it. Those
 * remain in git history; nothing about them is needed to build the schema. The data-only ones
 * among them -- unifying the legacy PayPal payments, importing the summer 2026 season from a
 * spreadsheet, retiring the wizard's estimated expenses, naming the right pool -- described
 * repairs to this club's database, not anything a new one starts with.
 *
 * What those migrations *did* create, and a new database still needs, is reference data:
 * refund reasons, governing-body fee types, store order statuses, inventory movement reasons,
 * expense and revenue types. All of it is seeded now (config/Seeds), which is also a repair:
 * while the migrations inserted a row or two of it, every seed guarding itself with "skip if
 * this table has anything in it" skipped the rest, so a fresh install ended up with one
 * expense type instead of fifteen.
 *
 * Collation is deliberately not expressed here, because a snapshot cannot: it inherits the
 * database default. SetSchemaCollation runs first and pins that default.
 *
 * Future changes go in their own migrations. `bake migration_diff` writes them against this
 * baseline.
 */
class InitialSchema extends BaseMigration
{
    public bool $autoId = false;

    /**
     * Up Method.
     *
     * More information on this method is available here:
     * https://book.cakephp.org/migrations/5/guides/writing-migrations/migration-methods.html#the-up-method
     *
     * @return void
     */
    public function up(): void
    {
        // A database that already holds this schema is not built again. The
        // club's own database has been through the 36 migrations this replaces
        // and has every table already; a deploy that runs migrations by itself
        // would otherwise try to create them a second time and stop the deploy
        // dead. Finding the schema in place, this records itself as applied and
        // leaves it alone.
        if ($this->hasTable('users')) {
            return;
        }

        $this->table('cake_seeds')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('plugin', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => true,
            ])
            ->addColumn('seed_name', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => false,
            ])
            ->addColumn('executed_at', 'timestamp', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('club_assets')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('quantity', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('unit_purchase_price', 'float', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('purchase_date', 'date', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('serial_number', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => true,
            ])
            ->addColumn('is_discarded', 'boolean', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('discarded_date', 'date', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('photo', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => true,
            ])
            ->addColumn('photo_dir', 'string', [
                'default' => null,
                'limit' => 200,
                'null' => true,
            ])
            ->addColumn('user_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('club_award_recipients')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('season_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('user_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('club_award_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->create();

        $this->table('club_awards')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('club_bylaw_docs')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('club_coach_roles')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('club_coaches')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('user_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('season_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('fee', 'decimal', [
                'default' => null,
                'null' => true,
                'precision' => 10,
                'scale' => 2,
                'signed' => false,
            ])
            ->addColumn('is_swimmer_registration_paid', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_coach_registration_paid', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_place_pass_provided', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_club_membership_waived', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('fee_type', 'string', [
                'default' => 'hourly',
                'limit' => 20,
                'null' => false,
            ])
            ->addColumn('club_coach_role_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addIndex(
                $this->index('club_coach_role_id')
                    ->setName('fk_coaches_coach_role')
            )
            ->create();

        $this->table('club_coaches_season_practices')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('club_coach_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('season_practice_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('coach_fee', 'decimal', [
                'default' => null,
                'null' => true,
                'precision' => 10,
                'scale' => 2,
                'signed' => false,
            ])
            ->addColumn('is_paid', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addIndex(
                $this->index('is_paid')
                    ->setName('idx_ccsp_is_paid')
            )
            ->create();

        $this->table('club_committee_members')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('season_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('club_committee_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('user_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('is_chair', 'boolean', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('club_committee_objectives')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('club_committee_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('season_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('club_committees')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('season_id', 'integer', [
                'comment' => 'Season this committee belongs to (null = club-level, not season-specific)',
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('season_id')
                    ->setName('idx_club_committees_season_id')
            )
            ->create();

        $this->table('club_event_participants')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('user_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('club_event_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('is_needing_transportation', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_providing_transportation', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('club_event_types')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('icon', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => false,
            ])
            ->addColumn('is_retired', 'boolean', [
                'comment' => 'Hidden from pickers; existing events keep the type.',
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->create();

        $this->table('club_events')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('season_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('club_event_type_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('date', 'date', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('start_time', 'time', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('end_time', 'time', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('requires_travel', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_tentative', 'boolean', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('legacy_location', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => true,
            ])
            ->addColumn('place_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('club_committee_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('club_committee_objective_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('cost', 'float', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_submitted', 'boolean', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_approved', 'boolean', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('club_executive_roles')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('club_executives')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('club_executive_role_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('user_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('season_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('club_expense_types')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('code', 'string', [
                'comment' => 'Stable machine identifier; what the application looks a type up by.',
                'default' => null,
                'limit' => 50,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('code')
                    ->setName('idx_club_expense_types_code')
                    ->setType('unique')
            )
            ->create();

        $this->table('club_expenses')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('model', 'string', [
                'comment' => 'What owns this row: Seasons, Meets, Store…',
                'default' => null,
                'limit' => 50,
                'null' => false,
            ])
            ->addColumn('foreign_key', 'string', [
                'comment' => 'Which one. Null where the owner is a whole domain rather than a record.',
                'default' => null,
                'limit' => 36,
                'null' => true,
            ])
            ->addColumn('club_expense_type_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('amount', 'decimal', [
                'default' => null,
                'null' => false,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('date', 'date', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('covers_from', 'date', [
                'comment' => 'First day of the period this expense pays for; null means the month it is dated in.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('covers_to', 'date', [
                'comment' => 'Last day of the period this expense pays for.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('payment_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index([
                        'model',
                        'foreign_key',
                    ])
                    ->setName('idx_club_expenses_owner')
            )
            ->addIndex(
                $this->index('date')
                    ->setName('idx_club_expenses_date')
            )
            ->create();

        $this->table('club_fee_schedules')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('club_fee_type_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('season_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('club_governing_body_year_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('amount', 'decimal', [
                'default' => null,
                'null' => false,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('non_refundable_amount', 'decimal', [
                'default' => '0.00',
                'null' => false,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('non_refundable_after', 'date', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('valid_from', 'date', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('valid_until', 'date', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('club_fee_type_id')
                    ->setName('club_fee_type_id')
            )
            ->addIndex(
                $this->index('season_id')
                    ->setName('season_id')
            )
            ->addIndex(
                $this->index('club_governing_body_year_id')
                    ->setName('club_governing_body_year_id')
            )
            ->create();

        $this->table('club_fee_types')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('code', 'string', [
                'default' => null,
                'limit' => 50,
                'null' => false,
            ])
            ->addColumn('applies_to', 'string', [
                'default' => 'swimmer',
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('is_governing_body_fee', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('code')
                    ->setName('code')
                    ->setType('unique')
            )
            ->create();

        $this->table('club_governing_bodies')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('club_governing_body_registrations')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('user_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('club_governing_body_year_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('registered_on', 'date', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('registration_number', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index([
                        'user_id',
                        'club_governing_body_year_id',
                    ])
                    ->setName('user_id')
                    ->setType('unique')
            )
            ->addIndex(
                $this->index('club_governing_body_year_id')
                    ->setName('club_governing_body_year_id')
            )
            ->create();

        $this->table('club_governing_body_years')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('club_governing_body_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('year_label', 'string', [
                'default' => null,
                'limit' => 20,
                'null' => false,
            ])
            ->addColumn('start_date', 'date', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('end_date', 'date', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('club_registration_number', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => true,
            ])
            ->addColumn('club_registered_on', 'date', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('club_governing_body_id')
                    ->setName('club_governing_body_id')
            )
            ->create();

        $this->table('club_liability_waivers')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('club_news_articles')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('season_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('club_practice_groups')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('sort_order', 'integer', [
                'default' => '0',
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('color', 'string', [
                'comment' => 'Hex colour for UI display, e.g. #3d85c8',
                'default' => null,
                'limit' => 7,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('club_practice_groups_season_practices')
            ->addColumn('club_practice_group_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('season_practice_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['club_practice_group_id', 'season_practice_id'])
            ->addIndex(
                $this->index('season_practice_id')
                    ->setName('season_practice_id')
            )
            ->create();

        $this->table('club_privacy_policies')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('club_revenue_types')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('code', 'string', [
                'comment' => 'Stable machine identifier; what the application looks a type up by.',
                'default' => null,
                'limit' => 50,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('code')
                    ->setName('idx_club_revenue_types_code')
                    ->setType('unique')
            )
            ->create();

        $this->table('club_revenues')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('model', 'string', [
                'comment' => 'What owns this row: Seasons, Meets, Store…',
                'default' => null,
                'limit' => 50,
                'null' => false,
            ])
            ->addColumn('foreign_key', 'string', [
                'comment' => 'Which one. Null where the owner is a whole domain rather than a record.',
                'default' => null,
                'limit' => 36,
                'null' => true,
            ])
            ->addColumn('club_revenue_type_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('amount', 'decimal', [
                'default' => null,
                'null' => false,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('date', 'date', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index([
                        'model',
                        'foreign_key',
                    ])
                    ->setName('idx_club_revenues_owner')
            )
            ->addIndex(
                $this->index('date')
                    ->setName('idx_club_revenues_date')
            )
            ->create();

        $this->table('club_workout_types')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('club_workouts')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('club_workout_type_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('workout_json', 'text', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('distance', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('cms_media_item_types')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('cms_media_items')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('cms_media_item_type_id', 'integer', [
                'default' => '1',
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('file_name', 'string', [
                'comment' => 'UUID-based filename stored on disk, e.g. 550e8400-....svg',
                'default' => null,
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('file_path', 'string', [
                'comment' => 'Web-accessible path, e.g. /img/550e8400-....svg',
                'default' => null,
                'limit' => 500,
                'null' => false,
            ])
            ->addColumn('mime_type', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => true,
            ])
            ->addColumn('file_size', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('cms_media_item_type_id')
                    ->setName('fk_cms_media_items_type')
            )
            ->create();

        $this->table('cms_menu_items')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('cms_menu_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('parent_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('sort_order', 'integer', [
                'default' => '0',
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('link_type', 'string', [
                'default' => 'url',
                'limit' => 10,
                'null' => false,
            ])
            ->addColumn('cms_page_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('url', 'string', [
                'default' => null,
                'limit' => 500,
                'null' => true,
            ])
            ->addColumn('opens_new_tab', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('is_visible', 'boolean', [
                'default' => true,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('cms_menu_id')
                    ->setName('idx_site_menu_items_menu')
            )
            ->addIndex(
                $this->index('parent_id')
                    ->setName('idx_site_menu_items_parent')
            )
            ->addIndex(
                $this->index('cms_page_id')
                    ->setName('idx_site_menu_items_page')
            )
            ->create();

        $this->table('cms_menus')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('handle', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => false,
            ])
            ->addColumn('label', 'string', [
                'default' => '',
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('handle')
                    ->setName('idx_site_menus_handle')
                    ->setType('unique')
            )
            ->create();

        $this->table('cms_pages')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('slug', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('status', 'string', [
                'default' => 'draft',
                'limit' => 10,
                'null' => false,
            ])
            ->addColumn('published_at', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('slug')
                    ->setName('idx_cms_pages_slug')
                    ->setType('unique')
            )
            ->create();

        $this->table('cms_theme_blocks')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('block_name', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => false,
            ])
            ->addColumn('label', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => true,
            ])
            ->addColumn('description', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('block_html', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('default_html', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('block_name')
                    ->setName('block_name')
                    ->setType('unique')
            )
            ->create();

        $this->table('cms_tokens')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('token_key', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => false,
            ])
            ->addColumn('type', 'string', [
                'default' => 'text',
                'limit' => 10,
                'null' => false,
            ])
            ->addColumn('description', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('token_key')
                    ->setName('token_key')
                    ->setType('unique')
            )
            ->create();

        $this->table('cms_widget_templates')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('cms_widget_type_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('name', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => false,
            ])
            ->addColumn('description', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('template_html', 'text', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('helper_html', 'text', [
                'comment' => 'Wizard skeleton HTML with __PLACEHOLDER__ markers; kept separate from user-editable template_html',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_system', 'boolean', [
                'comment' => 'System templates ship with the app; users may add custom ones',
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('cms_widget_type_id')
                    ->setName('widget_templates_widget_type_id')
            )
            ->create();

        $this->table('cms_widget_types')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('name', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => false,
            ])
            ->addColumn('slug', 'string', [
                'default' => null,
                'limit' => 50,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('slug')
                    ->setName('slug')
                    ->setType('unique')
            )
            ->create();

        $this->table('cms_widgets')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('meet_id', 'integer', [
                'comment' => 'Optional FK to meets — enables {{meet.*}} token resolution at render time',
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('name', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => false,
            ])
            ->addColumn('cms_widget_type_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('cms_widget_template_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('html_content', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_active', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('sort_order', 'integer', [
                'default' => '0',
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('season_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('position', 'string', [
                'comment' => 'top | main-top | sidebar-top | sidebar-bottom',
                'default' => 'top',
                'limit' => 20,
                'null' => false,
            ])
            ->addColumn('store_group_order_id', 'uuid', [
                'comment' => 'Optional FK to store_group_orders.id (jumbotron for a group order)',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('cms_widget_type_id')
                    ->setName('widgets_widget_type_id')
            )
            ->addIndex(
                $this->index('cms_widget_template_id')
                    ->setName('widgets_widget_template_id')
            )
            ->addIndex(
                $this->index('meet_id')
                    ->setName('cms_widgets_meet_id')
            )
            ->addIndex(
                $this->index('season_id')
                    ->setName('cms_widgets_season_id')
            )
            ->addIndex(
                $this->index('store_group_order_id')
                    ->setName('store_group_order_id')
            )
            ->create();

        $this->table('content_translations')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('locale', 'string', [
                'default' => null,
                'limit' => 10,
                'null' => false,
            ])
            ->addColumn('model', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('foreign_key', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('field', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('content', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index([
                        'locale',
                        'model',
                        'foreign_key',
                        'field',
                    ])
                    ->setName('ct_unique_translation')
                    ->setType('unique')
            )
            ->create();

        $this->table('email_logs')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('email_template_id', 'integer', [
                'comment' => 'FK to email_templates; NULL for ad-hoc / legacy system sends.',
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('template_slug', 'string', [
                'comment' => 'Snapshot of the template slug at send time.',
                'default' => null,
                'limit' => 100,
                'null' => true,
            ])
            ->addColumn('recipient_group', 'string', [
                'comment' => 'season_members | meet_swimmers | meet_volunteers | club_executives | committee_members | individual | NULL',
                'default' => null,
                'limit' => 50,
                'null' => true,
            ])
            ->addColumn('recipient_filter', 'text', [
                'comment' => 'JSON filter params used to resolve the recipient list (meet_id, season_id, status, user_id, etc.).',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('subject', 'string', [
                'comment' => 'Exact subject line sent.',
                'default' => '',
                'limit' => 300,
                'null' => false,
            ])
            ->addColumn('body_html_sent', 'text', [
                'comment' => 'Exact full HTML email sent (template shell + injected body + resolved tokens).',
                'default' => '',
                'limit' => 2147483647,
                'null' => false,
            ])
            ->addColumn('sent_to_count', 'integer', [
                'comment' => 'Number of recipients in the BCC list (or 1 for individual sends).',
                'default' => '0',
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('sent_at', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('sent_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('status', 'string', [
                'comment' => 'sent | failed | partial',
                'default' => 'sent',
                'limit' => 20,
                'null' => false,
            ])
            ->addColumn('error_message', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('period_start', 'date', [
                'comment' => 'Newsletter: start of the covered period.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('period_end', 'date', [
                'comment' => 'Newsletter: end of the covered period.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('sent_at')
                    ->setName('sent_at')
            )
            ->addIndex(
                $this->index('recipient_group')
                    ->setName('recipient_group')
            )
            ->addIndex(
                $this->index('email_template_id')
                    ->setName('email_template_id')
            )
            ->create();

        $this->table('email_templates')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('slug', 'string', [
                'comment' => 'Machine name used to load this template in code (e.g. password_reset, meet_registration_confirm).',
                'default' => null,
                'limit' => 100,
                'null' => false,
            ])
            ->addColumn('name', 'string', [
                'comment' => 'Human-readable label shown in the admin UI.',
                'default' => null,
                'limit' => 200,
                'null' => false,
            ])
            ->addColumn('category', 'string', [
                'comment' => 'system = transactional, group = targeted broadcast, newsletter = periodic with dynamic period tokens.',
                'default' => 'system',
                'limit' => 20,
                'null' => false,
            ])
            ->addColumn('description', 'text', [
                'comment' => 'Admin-facing notes describing purpose and available tokens.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('body_html', 'text', [
                'comment' => 'Monaco-edited HTML shell. Must contain {{body}} where the message body is injected.',
                'default' => '',
                'limit' => 2147483647,
                'null' => false,
            ])
            ->addColumn('subject', 'string', [
                'comment' => 'Default subject line (translatable via content_translations; used as-is for group/bilingual sends).',
                'default' => '',
                'limit' => 300,
                'null' => false,
            ])
            ->addColumn('default_body', 'text', [
                'comment' => 'Default body content (translatable; Quill-edited rich HTML; injected into {{body}} when no body is provided at send time).',
                'default' => null,
                'limit' => 2147483647,
                'null' => true,
            ])
            ->addColumn('is_active', 'boolean', [
                'default' => true,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('slug')
                    ->setName('slug')
                    ->setType('unique')
            )
            ->create();

        $this->table('email_triggers')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('event_key', 'string', [
                'comment' => 'Canonical event from EmailEventRegistry, e.g. season_registration.completed',
                'default' => null,
                'limit' => 100,
                'null' => false,
            ])
            ->addColumn('name', 'string', [
                'comment' => 'Admin-facing label (translatable; value in content_translations)',
                'default' => null,
                'limit' => 200,
                'null' => true,
            ])
            ->addColumn('email_template_id', 'integer', [
                'comment' => 'FK to email_templates.id (the template this trigger renders)',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('recipient_roles', 'text', [
                'comment' => 'JSON array, subset of [\"actor\",\"subject\",\"executives\",\"coaches\"]',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('conditions', 'text', [
                'comment' => 'Optional JSON field-gate, e.g. {\"is_complete\":true,\"is_paid\":true}',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_active', 'boolean', [
                'default' => true,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('recipient_emails', 'text', [
                'comment' => 'JSON array of literal email addresses to also notify',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('event_key')
                    ->setName('event_key')
            )
            ->addIndex(
                $this->index('email_template_id')
                    ->setName('email_template_id')
            )
            ->addIndex(
                $this->index('is_active')
                    ->setName('is_active')
            )
            ->create();

        $this->table('failed_password_attempts')
            ->addColumn('id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('user_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addIndex(
                $this->index('user_id')
                    ->setName('user_id')
            )
            ->create();

        $this->table('groups')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('locations')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('here_id', 'string', [
                'comment' => 'HERE API item.id',
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('result_type', 'string', [
                'default' => null,
                'limit' => 50,
                'null' => true,
            ])
            ->addColumn('house_number', 'string', [
                'default' => null,
                'limit' => 50,
                'null' => true,
            ])
            ->addColumn('postal_code', 'string', [
                'default' => null,
                'limit' => 20,
                'null' => true,
            ])
            ->addColumn('country_code', 'string', [
                'comment' => 'ISO 3166-1 alpha-3',
                'default' => null,
                'limit' => 10,
                'null' => true,
            ])
            ->addColumn('state_code', 'string', [
                'comment' => 'ISO 3166-2 subdivision code (e.g. QC, ON, NY) from HERE API address.stateCode',
                'default' => null,
                'limit' => 10,
                'null' => true,
            ])
            ->addColumn('lat', 'decimal', [
                'default' => null,
                'null' => true,
                'precision' => 10,
                'scale' => 6,
            ])
            ->addColumn('lng', 'decimal', [
                'default' => null,
                'null' => true,
                'precision' => 10,
                'scale' => 6,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'string', [
                'default' => null,
                'limit' => 36,
                'null' => true,
            ])
            ->addColumn('modified_by', 'string', [
                'default' => null,
                'limit' => 36,
                'null' => true,
            ])
            ->addIndex(
                $this->index('here_id')
                    ->setName('uq_locations_here_id')
                    ->setType('unique')
            )
            ->addIndex(
                $this->index('state_code')
                    ->setName('idx_locations_state_code')
            )
            ->create();

        $this->table('meet_event_combo_items')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('combo_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('meet_session_event_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addIndex(
                $this->index([
                        'combo_id',
                        'meet_session_event_id',
                    ])
                    ->setName('combo_id')
                    ->setType('unique')
            )
            ->addIndex(
                $this->index('meet_session_event_id')
                    ->setName('meet_event_combo_items_meet_session_event_id')
            )
            ->create();

        $this->table('meet_event_combos')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('meet_session_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('event_number', 'smallinteger', [
                'comment' => 'Optional event number for this combo in the session program',
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('fee', 'decimal', [
                'default' => null,
                'null' => true,
                'precision' => 8,
                'scale' => 2,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('meet_session_id')
                    ->setName('meet_event_combos_meet_session_id')
            )
            ->create();

        $this->table('meet_external_ids')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('meet_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('service_identifier', 'string', [
                'default' => null,
                'limit' => 50,
                'null' => false,
            ])
            ->addColumn('external_id', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => false,
            ])
            ->addIndex(
                $this->index([
                        'service_identifier',
                        'external_id',
                    ])
                    ->setName('uq_mei_service_external')
                    ->setType('unique')
            )
            ->addIndex(
                $this->index('meet_id')
                    ->setName('idx_mei_meet_id')
            )
            ->create();

        $this->table('meet_fees')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('meet_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('fee_type', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('amount', 'decimal', [
                'default' => null,
                'null' => false,
                'precision' => 8,
                'scale' => 2,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('label', 'string', [
                'default' => null,
                'limit' => 200,
                'null' => true,
            ])
            ->addIndex(
                $this->index('meet_id')
                    ->setName('meet_fees_meet_id')
            )
            ->create();

        $this->table('meet_participants')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('user_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('meet_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('is_attending', 'boolean', [
                'default' => true,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('is_needing_transportation', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('is_providing_transportation', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index([
                        'user_id',
                        'meet_id',
                    ])
                    ->setName('uq_meet_participants_user_meet')
                    ->setType('unique')
            )
            ->addIndex(
                $this->index('meet_id')
                    ->setName('fk_mp_meet')
            )
            ->create();

        $this->table('meet_registration_event_combos')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('meet_swimmer_registration_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('meet_event_combo_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addIndex(
                $this->index([
                        'meet_swimmer_registration_id',
                        'meet_event_combo_id',
                    ])
                    ->setName('meet_swimmer_id')
                    ->setType('unique')
            )
            ->addIndex(
                $this->index('meet_event_combo_id')
                    ->setName('meet_swimmer_event_combos_combo_id')
            )
            ->create();

        $this->table('meet_registration_events')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('meet_swimmer_registration_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('meet_session_event_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('seed_time', 'integer', [
                'comment' => 'Hundredths of seconds; NULL = NT',
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('swim_age_group_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('computed_age', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addIndex(
                $this->index([
                        'meet_swimmer_registration_id',
                        'meet_session_event_id',
                    ])
                    ->setName('meet_swimmer_id')
                    ->setType('unique')
            )
            ->addIndex(
                $this->index('meet_session_event_id')
                    ->setName('meet_swimmer_events_meet_session_event_id')
            )
            ->create();

        $this->table('meet_relay_team_members')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('meet_relay_team_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('meet_swimmer_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('position', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index([
                        'meet_relay_team_id',
                        'position',
                    ])
                    ->setName('uq_relay_team_position')
                    ->setType('unique')
            )
            ->addIndex(
                $this->index('meet_relay_team_id')
                    ->setName('meet_relay_team_members_team_id')
            )
            ->addIndex(
                $this->index('meet_swimmer_id')
                    ->setName('meet_relay_team_members_swimmer_id')
            )
            ->create();

        $this->table('meet_relay_teams')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('meet_session_event_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('team_name', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => true,
            ])
            ->addColumn('club_code', 'string', [
                'default' => null,
                'limit' => 20,
                'null' => true,
            ])
            ->addColumn('seed_time_ms', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('meet_session_event_id')
                    ->setName('meet_relay_teams_session_event_id')
            )
            ->create();

        $this->table('meet_roles')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('is_core_official', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('number_required', 'integer', [
                'comment' => 'How many of this role are needed per session or per lane',
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('per_session', 'boolean', [
                'default' => true,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('per_pool_lane', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('meet_rule_groups')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('meet_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('session_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('rule_type', 'string', [
                'default' => null,
                'limit' => 50,
                'null' => true,
            ])
            ->addColumn('event_category', 'string', [
                'comment' => 'null/all = all events, individual = individual events only, relay = relay events only',
                'default' => null,
                'limit' => 20,
                'null' => true,
            ])
            ->addColumn('scope', 'string', [
                'default' => 'meet',
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('logic', 'string', [
                'default' => 'AND',
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('min_required', 'tinyinteger', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('max_allowed', 'tinyinteger', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('description', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('meet_id')
                    ->setName('meet_rule_groups_meet_id')
            )
            ->addIndex(
                $this->index('session_id')
                    ->setName('meet_rule_groups_session_id')
            )
            ->create();

        $this->table('meet_rule_items')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('meet_rule_group_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('item_type', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('item_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addIndex(
                $this->index('meet_rule_group_id')
                    ->setName('meet_rule_items_rule_group_id')
            )
            ->create();

        $this->table('meet_session_events')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('meet_session_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('swim_event_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('event_number', 'smallinteger', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('is_open', 'boolean', [
                'default' => true,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('display_order', 'integer', [
                'default' => '0',
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('meet_session_id')
                    ->setName('meet_session_events_meet_session_id')
            )
            ->addIndex(
                $this->index('swim_event_id')
                    ->setName('meet_session_events_meet_event_id')
            )
            ->create();

        $this->table('meet_session_role_requirements')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('meet_session_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('meet_role_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('required_count', 'smallinteger', [
                'default' => '1',
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addIndex(
                $this->index([
                        'meet_session_id',
                        'meet_role_id',
                    ])
                    ->setName('meet_session_id')
                    ->setType('unique')
            )
            ->addIndex(
                $this->index('meet_role_id')
                    ->setName('meet_session_role_requirements_meet_role_id')
            )
            ->create();

        $this->table('meet_sessions')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('meet_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('date', 'date', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('start_time', 'time', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('end_time', 'time', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('warm_up_start_time', 'time', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('warm_up_end_time', 'time', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('place_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('tech_meeting_place_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('tech_meeting_datetime', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('additional_instructions', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('swim_course_id', 'integer', [
                'default' => '1',
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('place_hourly_cost', 'decimal', [
                'default' => null,
                'null' => true,
                'precision' => 8,
                'scale' => 2,
            ])
            ->addColumn('pauses', 'text', [
                'comment' => 'JSON array of {sort_order, duration_minutes} pause/break entries',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('lanes', 'text', [
                'comment' => 'JSON array of lane numbers used, e.g. [1,2,3,4]',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('heat_sheet_json', 'text', [
                'comment' => 'Serialized heat sheet JSON; null = not yet generated',
                'default' => null,
                'limit' => 16777215,
                'null' => true,
            ])
            ->addColumn('timekeeper_json', 'text', [
                'comment' => 'Timekeeper sheet config JSON; null = not yet configured',
                'default' => null,
                'limit' => 16777215,
                'null' => true,
            ])
            ->addIndex(
                $this->index('meet_id')
                    ->setName('meet_sessions_meet_id')
            )
            ->addIndex(
                $this->index('place_id')
                    ->setName('fk_meet_sessions_pool_id')
            )
            ->addIndex(
                $this->index('tech_meeting_place_id')
                    ->setName('tech_meeting_facility_id')
            )
            ->create();

        $this->table('meet_swimmer_registrations')
            ->addColumn('id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('meet_swimmer_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('registration_status', 'string', [
                'default' => 'pending',
                'limit' => 20,
                'null' => false,
            ])
            ->addColumn('payment_status', 'string', [
                'default' => 'not_required',
                'limit' => 20,
                'null' => false,
            ])
            ->addColumn('wizard_step', 'tinyinteger', [
                'default' => '1',
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('wizard_data', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('total_amount', 'decimal', [
                'default' => null,
                'null' => true,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('provider_payment_reference', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('meet_swimmer_id')
                    ->setName('meet_swimmer_id')
            )
            ->create();

        $this->table('meet_swimmers')
            ->addColumn('id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('meet_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('first_name', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => false,
            ])
            ->addColumn('last_name', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => false,
            ])
            ->addColumn('date_of_birth', 'date', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('swim_gender_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('club_name', 'string', [
                'default' => null,
                'limit' => 150,
                'null' => true,
            ])
            ->addColumn('club_code', 'string', [
                'default' => null,
                'limit' => 10,
                'null' => true,
            ])
            ->addColumn('email', 'string', [
                'default' => null,
                'limit' => 150,
                'null' => true,
            ])
            ->addColumn('user_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('email_verified_at', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_registered_with_governing_body', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('meet_id')
                    ->setName('meet_swimmers_meet_id')
            )
            ->addIndex(
                $this->index('swim_gender_id')
                    ->setName('fk_meet_swimmers_gender')
            )
            ->create();

        $this->table('meet_volunteer_assignments')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('meet_volunteer_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('meet_session_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('meet_role_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('require_evaluation', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('access_token', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('notes', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index([
                        'meet_volunteer_id',
                        'meet_session_id',
                    ])
                    ->setName('uq_volunteer_session')
                    ->setType('unique')
            )
            ->addIndex(
                $this->index('meet_session_id')
                    ->setName('meet_volunteer_assignments_meet_session_id')
            )
            ->addIndex(
                $this->index('meet_role_id')
                    ->setName('meet_volunteer_assignments_meet_role_id')
            )
            ->create();

        $this->table('meet_volunteers')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('user_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('meet_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('first_name', 'string', [
                'default' => null,
                'limit' => 80,
                'null' => false,
            ])
            ->addColumn('last_name', 'string', [
                'default' => null,
                'limit' => 80,
                'null' => false,
            ])
            ->addColumn('email', 'string', [
                'default' => null,
                'limit' => 150,
                'null' => false,
            ])
            ->addColumn('city', 'string', [
                'default' => null,
                'limit' => 80,
                'null' => true,
            ])
            ->addColumn('phone', 'string', [
                'default' => null,
                'limit' => 30,
                'null' => true,
            ])
            ->addColumn('comments', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('meet_id')
                    ->setName('meet_volunteers_meet_id')
            )
            ->create();

        $this->table('meets')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('is_externally_hosted', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('has_club_registration', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('place_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('swim_course_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('start_datetime', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('end_datetime', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('registration_deadline', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('registration_change_deadline', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('per_meet_sanction_fee', 'decimal', [
                'default' => null,
                'null' => true,
                'precision' => 8,
                'scale' => 2,
            ])
            ->addColumn('per_swimmer_fee', 'decimal', [
                'default' => null,
                'null' => true,
                'precision' => 8,
                'scale' => 2,
            ])
            ->addColumn('is_published', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('place_type_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('manager_name', 'string', [
                'default' => null,
                'limit' => 200,
                'null' => true,
            ])
            ->addColumn('manager_email', 'string', [
                'default' => null,
                'limit' => 200,
                'null' => true,
            ])
            ->addColumn('age_rule', 'string', [
                'default' => 'age_on_dec31',
                'limit' => 30,
                'null' => false,
            ])
            ->addColumn('age_rule_date', 'date', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('meet_package_file', 'string', [
                'comment' => 'Filename of the uploaded meet package (PDF)',
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('meet_package_dir', 'string', [
                'comment' => 'UUID directory seed for Proffer path',
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('financials_locked_at', 'datetime', [
                'comment' => 'When this meet was marked financially complete. Set = closed, whatever the season says.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('financials_unlocked_at', 'datetime', [
                'comment' => 'When it was last reopened; kept as the audit trail for a closed meet that was edited.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('place_type_id')
                    ->setName('meets_facility_type_id')
            )
            ->addIndex(
                $this->index('swim_course_id')
                    ->setName('meets_swim_course_id')
            )
            ->addIndex(
                $this->index('place_id')
                    ->setName('fk_meets_place_id')
            )
            ->create();

        $this->table('payment_items')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('payment_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('model', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('foreign_key', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('amount', 'decimal', [
                'default' => null,
                'null' => false,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('payment_id')
                    ->setName('payment_id')
            )
            ->addIndex(
                $this->index([
                        'model',
                        'foreign_key',
                    ])
                    ->setName('model')
            )
            ->create();

        $this->table('payment_refund_reasons')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('code', 'string', [
                'comment' => 'Stable machine identifier; system rows are looked up by it.',
                'default' => null,
                'limit' => 50,
                'null' => false,
            ])
            ->addColumn('provider_reason', 'string', [
                'comment' => 'duplicate | fraudulent | requested_by_customer — sent to the Stripe API.',
                'default' => null,
                'limit' => 30,
                'null' => true,
            ])
            ->addColumn('is_system_type', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('is_active', 'boolean', [
                'comment' => 'Hidden from the picker; refunds already using it keep it.',
                'default' => true,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('sort_order', 'integer', [
                'default' => '0',
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('code')
                    ->setName('idx_payment_refund_reasons_code')
                    ->setType('unique')
            )
            ->create();

        $this->table('payment_types')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('code', 'string', [
                'default' => null,
                'limit' => 50,
                'null' => true,
            ])
            ->addColumn('is_system_type', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('payments')
            ->addColumn('id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('direction', 'string', [
                'default' => 'inbound',
                'limit' => 10,
                'null' => false,
            ])
            ->addColumn('payment_type_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('user_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('amount', 'float', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('fee', 'float', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('notes', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('provider', 'string', [
                'default' => '',
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('provider_transaction_id', 'string', [
                'default' => '',
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('refunded_payment_id', 'uuid', [
                'comment' => 'For an outbound refund: the inbound payment it reverses.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('payment_refund_reason_id', 'integer', [
                'comment' => 'For an outbound refund: why the club issued it.',
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('raw_metadata', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('provider_transfer_id', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('provider_transfer_status', 'string', [
                'default' => null,
                'limit' => 50,
                'null' => true,
            ])
            ->addColumn('provider_payout_account_id', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('status', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addIndex(
                $this->index('direction')
                    ->setName('idx_payments_direction')
            )
            ->addIndex(
                $this->index('refunded_payment_id')
                    ->setName('idx_payments_refunded_payment_id')
            )
            ->addIndex(
                $this->index('payment_refund_reason_id')
                    ->setName('idx_payments_refund_reason')
            )
            ->create();

        $this->table('payments_removed_log')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('payment_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('reason', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('payload', 'text', [
                'comment' => 'The payment row and its items, as they were when removed.',
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('removed_at', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addIndex(
                $this->index('payment_id')
                    ->setName('idx_payments_removed_log_payment')
            )
            ->create();

        $this->table('place_types')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('is_system_type', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('places')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('place_type_id', 'integer', [
                'comment' => 'FK to facility_types.id',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('lanes', 'integer', [
                'comment' => 'Total number of lanes in this pool',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('pool_length', 'smallinteger', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('pool_length_unit', 'string', [
                'default' => null,
                'limit' => 2,
                'null' => true,
            ])
            ->addColumn('location_id', 'integer', [
                'comment' => 'FK → locations.id (HereGeocoding plugin)',
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('is_used_for_season_practices', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('hourly_rental_rate', 'decimal', [
                'comment' => 'What the club is charged per hour here; used to project rental costs.',
                'default' => null,
                'null' => true,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('is_used_for_club_events', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addIndex(
                $this->index('place_type_id')
                    ->setName('fk_facilities_facility_type_id')
            )
            ->create();

        $this->table('places_swim_courses')
            ->addColumn('place_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('swim_course_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['place_id', 'swim_course_id'])
            ->addIndex(
                $this->index('swim_course_id')
                    ->setName('facilities_swim_courses_swim_course_id')
            )
            ->create();

        $this->table('season_membership_group_history')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('season_membership_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('from_group_id', 'integer', [
                'comment' => 'NULL on initial assignment',
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('to_group_id', 'integer', [
                'comment' => 'NULL if group is being removed without replacement',
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('changed_at', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('changed_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('season_membership_id')
                    ->setName('season_membership_id')
            )
            ->create();

        $this->table('season_membership_package_fees')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('season_membership_package_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('club_fee_schedule_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('sort_order', 'integer', [
                'default' => '0',
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('season_membership_package_id')
                    ->setName('season_membership_package_id')
            )
            ->addIndex(
                $this->index('club_fee_schedule_id')
                    ->setName('club_fee_schedule_id')
            )
            ->create();

        $this->table('season_membership_package_practice_groups')
            ->addColumn('season_membership_package_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('club_practice_group_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['season_membership_package_id', 'club_practice_group_id'])
            ->addIndex(
                $this->index('club_practice_group_id')
                    ->setName('idx_smppg_group')
            )
            ->create();

        $this->table('season_membership_packages')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('season_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('fee', 'decimal', [
                'comment' => 'Total fee charged to the member for this package',
                'default' => null,
                'null' => true,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('available_start_date', 'date', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('available_end_date', 'date', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('validity_start_date', 'date', [
                'comment' => 'First day the package covers; null = season start.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('validity_end_date', 'date', [
                'comment' => 'Last day the package covers; null = season end.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('expiry_date', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_for_new_swimmers', 'boolean', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_coach_package', 'boolean', [
                'comment' => 'When true this package is only available to coaches, never shown in swimmer registration',
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('weekly_practice_limit', 'decimal', [
                'comment' => 'Practices/week included; NULL = unlimited',
                'default' => null,
                'null' => true,
                'precision' => 6,
                'scale' => 2,
            ])
            ->addColumn('total_practice_limit', 'decimal', [
                'comment' => 'Total practices included for the season; NULL = unlimited',
                'default' => null,
                'null' => true,
                'precision' => 6,
                'scale' => 2,
            ])
            ->create();

        $this->table('season_membership_rebates')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('season_membership_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('season_rebate_type_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('amount', 'decimal', [
                'comment' => 'Actual rebate amount applied (always positive)',
                'default' => null,
                'null' => false,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('notes', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('season_membership_id')
                    ->setName('season_membership_id')
            )
            ->addIndex(
                $this->index('season_rebate_type_id')
                    ->setName('season_rebate_type_id')
            )
            ->create();

        $this->table('season_memberships')
            ->addColumn('id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('user_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('season_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('season_membership_package_id', 'integer', [
                'comment' => 'Null for seasons sold without packages (the club\'s first five).',
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('swim_age_group_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('club_practice_group_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('total_cost', 'decimal', [
                'default' => null,
                'null' => true,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('is_waiver_accepted', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_paid', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('offline_payment_requested_at', 'datetime', [
                'comment' => 'When the member chose to pay by cheque or e-transfer; null = never asked.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_registered_with_governing_body', 'boolean', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_complete', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_cancelled', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('cancelled_at', 'datetime', [
                'comment' => 'When the cancellation took effect; null on rows cancelled before this was tracked.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('cancellation_notes', 'text', [
                'comment' => 'Why it was cancelled, in the registrar’s words.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_coach_membership', 'boolean', [
                'comment' => 'True when this membership was auto-created for a coach in the season wizard',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_admin_created', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('invitation_sent_at', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('wizard_step', 'integer', [
                'default' => '1',
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('wizard_data', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('swim_age_group_id')
                    ->setName('season_memberships_swim_age_group_id')
            )
            ->addIndex(
                $this->index('club_practice_group_id')
                    ->setName('club_practice_group_id')
            )
            ->create();

        $this->table('season_practice_guests')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('season_practice_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('name', 'string', [
                'default' => null,
                'limit' => 200,
                'null' => false,
            ])
            ->create();

        $this->table('season_practices')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('date', 'date', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('start_time', 'time', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('end_time', 'time', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('season_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('place_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('place_type_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('club_workout_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('distance', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('attendance', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('is_cancelled', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('is_not_regular_datetime', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('lanes', 'text', [
                'comment' => 'JSON array of lane numbers used, e.g. [1,2,3,4]',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('place_id')
                    ->setName('fk_practices_pool_id')
            )
            ->create();

        $this->table('season_practices_season_memberships')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('season_practice_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('season_membership_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('lane', 'smallinteger', [
                'comment' => 'Lane number the member swam in (1..facilities.lanes)',
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->create();

        $this->table('season_rebate_rules')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('season_rebate_type_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('season_id', 'integer', [
                'comment' => 'NULL = applies to all seasons',
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('min_family_members', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('min_age', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('max_age', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('requires_student_status', 'boolean', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('requires_senior_status', 'boolean', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('season_rebate_type_id')
                    ->setName('season_rebate_type_id')
            )
            ->addIndex(
                $this->index('season_id')
                    ->setName('season_id')
            )
            ->create();

        $this->table('season_rebate_types')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('code', 'string', [
                'default' => null,
                'limit' => 50,
                'null' => false,
            ])
            ->addColumn('is_percentage', 'boolean', [
                'default' => true,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('amount', 'decimal', [
                'default' => null,
                'null' => false,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('max_amount', 'decimal', [
                'comment' => 'Cap for percentage-based rebates',
                'default' => null,
                'null' => true,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('code')
                    ->setName('code')
                    ->setType('unique')
            )
            ->create();

        $this->table('seasons')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('start_date', 'date', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('end_date', 'date', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('is_closed_for_registration', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('financials_locked_at', 'datetime', [
                'comment' => 'When the accounts were closed. Set = locked, whatever the dates say.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('financials_unlocked_at', 'datetime', [
                'comment' => 'When a superuser last reopened them; keeps the date default from re-closing it.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('club_liability_waiver_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('club_governing_body_year_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addIndex(
                $this->index('club_liability_waiver_id')
                    ->setName('club_liability_waiver_id')
            )
            ->addIndex(
                $this->index('club_governing_body_year_id')
                    ->setName('club_governing_body_year_id')
            )
            ->create();

        $this->table('site_settings')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('setting_key', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => false,
            ])
            ->addColumn('setting_value', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('setting_key')
                    ->setName('setting_key')
                    ->setType('unique')
            )
            ->create();

        $this->table('site_styles')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('style_key', 'string', [
                'comment' => 'Identifier for the stylesheet, e.g. \\\\\\\"custom\\\\\\\"',
                'default' => null,
                'limit' => 50,
                'null' => false,
            ])
            ->addColumn('css_content', 'text', [
                'comment' => 'CSS with {{token}} placeholders',
                'default' => null,
                'limit' => 2147483647,
                'null' => true,
            ])
            ->addColumn('deployed_hash', 'string', [
                'comment' => 'SHA-256 of last resolved CSS written to disk',
                'default' => null,
                'limit' => 64,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('style_key')
                    ->setName('uq_site_styles_style_key')
                    ->setType('unique')
            )
            ->create();

        $this->table('social_accounts')
            ->addColumn('id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('user_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('provider', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('username', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('reference', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('avatar', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('description', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('link', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('token', 'string', [
                'default' => null,
                'limit' => 500,
                'null' => false,
            ])
            ->addColumn('token_secret', 'string', [
                'default' => null,
                'limit' => 500,
                'null' => true,
            ])
            ->addColumn('token_expires', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('active', 'boolean', [
                'default' => true,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('data', 'text', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addIndex(
                $this->index('user_id')
                    ->setName('user_id')
            )
            ->create();

        $this->table('staged_meets')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('import_session_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('service_identifier', 'string', [
                'default' => null,
                'limit' => 50,
                'null' => false,
            ])
            ->addColumn('external_meet_id', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => false,
            ])
            ->addColumn('proposed_name', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('proposed_location', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('start_date', 'date', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('club_code', 'string', [
                'default' => null,
                'limit' => 20,
                'null' => true,
            ])
            ->addColumn('status', 'string', [
                'comment' => 'unmatched | matched | create_new',
                'default' => 'unmatched',
                'limit' => 20,
                'null' => false,
            ])
            ->addColumn('matched_meet_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addIndex(
                $this->index('import_session_id')
                    ->setName('idx_sm_session_id')
            )
            ->addIndex(
                $this->index([
                        'service_identifier',
                        'external_meet_id',
                    ])
                    ->setName('idx_sm_service_external')
            )
            ->create();

        $this->table('staged_swim_time_entries')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('import_session_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('staged_meet_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('swim_event_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('swim_gender_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('swim_age_group_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('time', 'integer', [
                'comment' => 'Centiseconds',
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('seed_time', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('place', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('course', 'string', [
                'default' => 'LC',
                'limit' => 2,
                'null' => false,
            ])
            ->addColumn('raw_event_string', 'string', [
                'default' => '',
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('invalid_reason_code', 'string', [
                'default' => null,
                'limit' => 10,
                'null' => true,
            ])
            ->addColumn('is_rejected', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addIndex(
                $this->index('import_session_id')
                    ->setName('idx_sste_session_id')
            )
            ->addIndex(
                $this->index('staged_meet_id')
                    ->setName('idx_sste_staged_meet_id')
            )
            ->create();

        $this->table('staged_swim_time_entry_splits')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('staged_swim_time_entry_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('distance', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('lap_time', 'integer', [
                'comment' => 'Centiseconds for this lap',
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('cumulative_time', 'integer', [
                'comment' => 'Centiseconds cumulative',
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addIndex(
                $this->index('staged_swim_time_entry_id')
                    ->setName('idx_sstes_entry_id')
            )
            ->create();

        $this->table('store_group_order_fulfillments')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('store_group_order_user_item_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('quantity_fulfilled', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('fulfilled_at', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('fulfilled_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('store_group_order_user_item_id')
                    ->setName('store_group_order_user_item_id')
            )
            ->create();

        $this->table('store_group_order_items')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('store_group_order_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('store_product_variant_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('min_quantity', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('store_group_order_id')
                    ->setName('store_group_order_id')
            )
            ->addIndex(
                $this->index('store_product_variant_id')
                    ->setName('store_product_variant_id')
            )
            ->create();

        $this->table('store_group_order_user_items')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('store_group_order_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('meet_swimmer_registration_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('user_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('season_membership_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('store_product_variant_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('quantity', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('is_paid', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('is_received', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('received_at', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('notes', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('status', 'string', [
                'default' => 'active',
                'limit' => 20,
                'null' => false,
            ])
            ->addColumn('status_changed_at', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('status_notes', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('store_group_order_id')
                    ->setName('store_group_order_id')
            )
            ->addIndex(
                $this->index('user_id')
                    ->setName('user_id')
            )
            ->addIndex(
                $this->index('store_product_variant_id')
                    ->setName('store_product_variant_id')
            )
            ->addIndex(
                $this->index('meet_swimmer_registration_id')
                    ->setName('meet_swimmer_registration_id')
            )
            ->addIndex(
                $this->index('season_membership_id')
                    ->setName('season_membership_id')
            )
            ->create();

        $this->table('store_group_orders')
            ->addColumn('id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('season_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('meet_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('min_total_amount', 'decimal', [
                'default' => null,
                'null' => true,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('min_total_quantity', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('deadline', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('store_order_status_id', 'integer', [
                'default' => '1',
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('season_id')
                    ->setName('season_id')
            )
            ->addIndex(
                $this->index('store_order_status_id')
                    ->setName('store_order_status_id')
            )
            ->addIndex(
                $this->index('meet_id')
                    ->setName('meet_id')
            )
            ->create();

        $this->table('store_inventory_movement_reasons')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('code', 'string', [
                'comment' => 'Stable machine identifier; what the application matches on.',
                'default' => null,
                'limit' => 50,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('code')
                    ->setName('idx_store_movement_reasons_code')
                    ->setType('unique')
            )
            ->create();

        $this->table('store_inventory_movements')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('store_product_variant_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('change_amount', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('store_inventory_movement_reason_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('store_product_variant_id')
                    ->setName('store_product_variant_id')
            )
            ->addIndex(
                $this->index('store_inventory_movement_reason_id')
                    ->setName('store_inventory_movement_reason_id')
            )
            ->create();

        $this->table('store_order_items')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('store_order_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('store_product_variant_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('quantity', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('quantity_received', 'integer', [
                'comment' => 'How many of this line have been handed to the buyer.',
                'default' => '0',
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('quantity_cancelled', 'integer', [
                'comment' => 'How many of this line were cancelled or refunded.',
                'default' => '0',
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('unit_price', 'decimal', [
                'default' => null,
                'null' => false,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('is_gift', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('store_order_id')
                    ->setName('store_order_id')
            )
            ->addIndex(
                $this->index('store_product_variant_id')
                    ->setName('store_product_variant_id')
            )
            ->create();

        $this->table('store_order_statuses')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('code', 'string', [
                'comment' => 'Stable machine identifier; what the application matches on instead of an id.',
                'default' => null,
                'limit' => 50,
                'null' => true,
            ])
            ->addColumn('applies_to_individual_orders', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('applies_to_group_orders', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('display_order', 'integer', [
                'default' => '0',
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('code')
                    ->setName('idx_store_order_statuses_code')
                    ->setType('unique')
            )
            ->create();

        $this->table('store_orders')
            ->addColumn('id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('season_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('user_id', 'uuid', [
                'comment' => 'The buyer, when they have an account; a meet entry names them instead.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('season_membership_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('meet_swimmer_registration_id', 'uuid', [
                'comment' => 'The meet entry this order was bought with, if any.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('store_order_status_id', 'integer', [
                'default' => '1',
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('total', 'decimal', [
                'default' => '0.00',
                'null' => false,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('season_membership_id')
                    ->setName('season_membership_id')
            )
            ->addIndex(
                $this->index('meet_swimmer_registration_id')
                    ->setName('idx_store_orders_meet_registration')
            )
            ->create();

        $this->table('store_product_entitlements')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('store_product_id', 'integer', [
                'comment' => 'FK to store_products.id',
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('audience', 'string', [
                'comment' => 'member | coach | executive',
                'default' => null,
                'limit' => 20,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index([
                        'store_product_id',
                        'audience',
                    ])
                    ->setName('uq_store_product_entitlement')
                    ->setType('unique')
            )
            ->create();

        $this->table('store_product_photos')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('store_product_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('store_product_variant_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('file_path', 'string', [
                'default' => '',
                'limit' => 500,
                'null' => false,
            ])
            ->addColumn('display_order', 'integer', [
                'default' => '0',
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('store_product_id')
                    ->setName('store_product_id')
            )
            ->addIndex(
                $this->index('store_product_variant_id')
                    ->setName('store_product_variant_id')
            )
            ->create();

        $this->table('store_product_variants')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('store_product_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('size', 'string', [
                'default' => null,
                'limit' => 50,
                'null' => true,
            ])
            ->addColumn('price', 'decimal', [
                'default' => null,
                'null' => true,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('quantity', 'integer', [
                'default' => '0',
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('photo', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => true,
            ])
            ->addColumn('photo_dir', 'string', [
                'default' => null,
                'limit' => 200,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('store_product_id')
                    ->setName('store_product_id')
            )
            ->create();

        $this->table('store_products')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('base_price', 'float', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('is_active', 'boolean', [
                'default' => true,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('is_discontinued', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('photo', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => true,
            ])
            ->addColumn('photo_dir', 'string', [
                'default' => null,
                'limit' => 200,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('store_products_meets')
            ->addColumn('store_product_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('meet_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['store_product_id', 'meet_id'])
            ->create();

        $this->table('store_products_seasons')
            ->addColumn('store_product_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('season_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['store_product_id', 'season_id'])
            ->create();

        $this->table('store_purchase_order_items')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('store_purchase_order_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('store_product_variant_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('quantity', 'integer', [
                'default' => '1',
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('quantity_received', 'integer', [
                'comment' => 'What turned up. Null until the order is received.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('unit_cost', 'decimal', [
                'comment' => 'What the supplier charged per unit, before tax and shipping.',
                'default' => '0.00',
                'null' => false,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('store_purchase_order_id')
                    ->setName('idx_store_po_items_order')
            )
            ->addIndex(
                $this->index('store_product_variant_id')
                    ->setName('idx_store_po_items_variant')
            )
            ->create();

        $this->table('store_purchase_orders')
            ->addColumn('id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('store_group_order_id', 'uuid', [
                'comment' => 'The group order this restock was raised from, if any.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('supplier', 'string', [
                'default' => null,
                'limit' => 200,
                'null' => true,
            ])
            ->addColumn('reference', 'string', [
                'comment' => 'The supplier’s invoice or order number, for reconciling.',
                'default' => null,
                'limit' => 100,
                'null' => true,
            ])
            ->addColumn('ordered_on', 'date', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('received_on', 'date', [
                'comment' => 'Null until the stock arrives; receiving is what moves inventory and books the expense.',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('tax_amount', 'decimal', [
                'comment' => 'Charged across the whole order, shared out by value.',
                'default' => '0.00',
                'null' => false,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('shipping_amount', 'decimal', [
                'comment' => 'Charged across the whole order, shared out by value.',
                'default' => '0.00',
                'null' => false,
                'precision' => 10,
                'scale' => 2,
            ])
            ->addColumn('notes', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('club_expense_id', 'integer', [
                'comment' => 'The expense booked when this order was received, so it is not booked twice.',
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('ordered_on')
                    ->setName('idx_store_purchase_orders_ordered')
            )
            ->addIndex(
                $this->index('store_group_order_id')
                    ->setName('idx_store_purchase_orders_group_order')
            )
            ->create();

        $this->table('swim_age_groups')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('min_age', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('max_age', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->create();

        $this->table('swim_courses')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('distance', 'integer', [
                'comment' => 'Pool length in metres (25 = SCM, 50 = LCM)',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('swim_event_definitions')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('swim_event_type_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('swim_stroke_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('distance', 'decimal', [
                'default' => null,
                'null' => true,
                'precision' => 8,
                'scale' => 2,
            ])
            ->addColumn('is_custom_distance', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('is_relay', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('swim_relay_size_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('max_course_length', 'decimal', [
                'default' => null,
                'null' => true,
                'precision' => 5,
                'scale' => 2,
            ])
            ->addIndex(
                $this->index([
                        'swim_event_type_id',
                        'swim_stroke_id',
                        'distance',
                        'is_relay',
                    ])
                    ->setName('uq_event_definition')
                    ->setType('unique')
            )
            ->addIndex(
                $this->index('swim_event_type_id')
                    ->setName('swim_event_type_id')
            )
            ->addIndex(
                $this->index('swim_stroke_id')
                    ->setName('swim_stroke_id')
            )
            ->addIndex(
                $this->index('swim_relay_size_id')
                    ->setName('swim_relay_size_id')
            )
            ->create();

        $this->table('swim_event_types')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->create();

        $this->table('swim_events')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('swim_event_definition_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('swim_gender_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('custom_distance_original', 'decimal', [
                'default' => null,
                'null' => true,
                'precision' => 8,
                'scale' => 2,
            ])
            ->addColumn('custom_distance_unit', 'string', [
                'default' => null,
                'limit' => 10,
                'null' => true,
            ])
            ->addColumn('custom_distance_in_metres', 'decimal', [
                'default' => null,
                'null' => true,
                'precision' => 8,
                'scale' => 2,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('swim_event_definition_id')
                    ->setName('swim_event_definition_id')
            )
            ->addIndex(
                $this->index('swim_gender_id')
                    ->setName('swim_gender_id')
            )
            ->create();

        $this->table('swim_genders')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('applies_to_individuals', 'boolean', [
                'default' => true,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('applies_to_events', 'boolean', [
                'default' => true,
                'limit' => null,
                'null' => false,
            ])
            ->create();

        $this->table('swim_record_sets')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('service_identifier', 'string', [
                'default' => null,
                'limit' => 20,
                'null' => false,
            ])
            ->addColumn('region_id', 'string', [
                'default' => null,
                'limit' => 5,
                'null' => false,
            ])
            ->addColumn('region_name', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => false,
            ])
            ->addColumn('country', 'string', [
                'default' => null,
                'limit' => 50,
                'null' => true,
            ])
            ->addColumn('province', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => true,
            ])
            ->addColumn('record_category', 'string', [
                'default' => null,
                'limit' => 50,
                'null' => true,
            ])
            ->addColumn('gender', 'string', [
                'default' => null,
                'limit' => 1,
                'null' => false,
            ])
            ->addColumn('last_fetched', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index([
                        'service_identifier',
                        'region_id',
                        'gender',
                    ])
                    ->setName('uq_record_sets')
                    ->setType('unique')
            )
            ->create();

        $this->table('swim_records')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('record_set_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('is_current', 'boolean', [
                'default' => true,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('min_age', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('max_age', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('distance', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('stroke', 'string', [
                'default' => null,
                'limit' => 30,
                'null' => false,
            ])
            ->addColumn('course', 'string', [
                'default' => null,
                'limit' => 5,
                'null' => false,
            ])
            ->addColumn('holder_name', 'string', [
                'default' => null,
                'limit' => 150,
                'null' => false,
            ])
            ->addColumn('holder_club', 'string', [
                'default' => null,
                'limit' => 50,
                'null' => true,
            ])
            ->addColumn('holder_external_id', 'string', [
                'default' => null,
                'limit' => 20,
                'null' => true,
            ])
            ->addColumn('meet_name', 'string', [
                'default' => null,
                'limit' => 200,
                'null' => true,
            ])
            ->addColumn('time_ms', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('record_date', 'date', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('record_year', 'smallinteger', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addIndex(
                $this->index('record_set_id')
                    ->setName('record_set_id')
            )
            ->addIndex(
                $this->index([
                        'record_set_id',
                        'is_current',
                    ])
                    ->setName('record_set_id_2')
            )
            ->create();

        $this->table('swim_relay_sizes')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('team_size', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->create();

        $this->table('swim_service_clubs')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('service_identifier', 'string', [
                'comment' => 'Swim service this club belongs to, e.g. mso',
                'default' => null,
                'limit' => 50,
                'null' => false,
            ])
            ->addColumn('club_code', 'string', [
                'comment' => 'Code as it appears on imported entries, e.g. SWIM',
                'default' => null,
                'limit' => 20,
                'null' => false,
            ])
            ->addColumn('external_club_id', 'string', [
                'comment' => 'The service\'s own club id, e.g. MSO ClubID 340',
                'default' => null,
                'limit' => 100,
                'null' => true,
            ])
            ->addColumn('club_name', 'string', [
                'default' => null,
                'limit' => 200,
                'null' => true,
            ])
            ->addColumn('is_own_club', 'boolean', [
                'comment' => 'Times swum under this code count towards club records',
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index([
                        'service_identifier',
                        'club_code',
                    ])
                    ->setName('uq_ssc_service_code')
                    ->setType('unique')
            )
            ->addIndex(
                $this->index('is_own_club')
                    ->setName('idx_ssc_is_own_club')
            )
            ->create();

        $this->table('swim_strokes')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('code', 'string', [
                'default' => null,
                'limit' => 10,
                'null' => false,
            ])
            ->addIndex(
                $this->index('code')
                    ->setName('uq_strokes_code')
                    ->setType('unique')
            )
            ->create();

        $this->table('swim_time_entries')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('swim_age_group_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('swim_gender_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('meet_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('practice_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('swim_event_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('sub_event_name', 'string', [
                'default' => null,
                'limit' => 150,
                'null' => true,
            ])
            ->addColumn('club_name', 'string', [
                'default' => null,
                'limit' => 250,
                'null' => true,
            ])
            ->addColumn('club_code', 'string', [
                'default' => null,
                'limit' => 10,
                'null' => true,
            ])
            ->addColumn('date', 'date', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('time', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('is_valid', 'boolean', [
                'default' => true,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('invalid_reason_code', 'string', [
                'default' => null,
                'limit' => 10,
                'null' => true,
            ])
            ->addColumn('seed_time_date', 'date', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('seed_time', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('seed_time_improvement', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('notes', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('place', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('is_personal_best', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('is_editable', 'boolean', [
                'default' => true,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('counts_for_club_records', 'boolean', [
                'comment' => 'Resolved from club_code against swim_service_clubs.is_own_club',
                'default' => true,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('club_records_locked', 'boolean', [
                'comment' => 'Admin set eligibility by hand; recomputation leaves it alone',
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('splits_fetched', 'boolean', [
                'comment' => 'A source carrying splits has been read for this entry',
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addIndex(
                $this->index('swim_age_group_id')
                    ->setName('swim_time_entries_age_group_id')
            )
            ->addIndex(
                $this->index('swim_gender_id')
                    ->setName('swim_time_entries_gender_id')
            )
            ->addIndex(
                $this->index('meet_id')
                    ->setName('swim_time_entries_meet_id')
            )
            ->addIndex(
                $this->index('practice_id')
                    ->setName('swim_time_entries_practice_id')
            )
            ->addIndex(
                $this->index('swim_event_id')
                    ->setName('swim_time_entries_swim_event_id')
            )
            ->addIndex(
                $this->index('counts_for_club_records')
                    ->setName('idx_ste_club_records')
            )
            ->addIndex(
                $this->index('splits_fetched')
                    ->setName('idx_ste_splits_fetched')
            )
            ->create();

        $this->table('swim_time_entry_splits')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('swim_time_entry_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('distance', 'decimal', [
                'default' => null,
                'null' => false,
                'precision' => 10,
                'scale' => 3,
                'signed' => false,
            ])
            ->addColumn('lap_time', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('cumulative_time', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addIndex(
                $this->index('swim_time_entry_id')
                    ->setName('swim_time_entry_splits_entry_id')
            )
            ->create();

        $this->table('swim_time_entry_swimmers')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('swim_time_entry_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('user_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('meet_swimmer_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('swim_time_entry_id')
                    ->setName('swim_time_entry_swimmers_entry_id')
            )
            ->addIndex(
                $this->index('user_id')
                    ->setName('swim_time_entry_swimmers_user_id')
            )
            ->addIndex(
                $this->index('meet_swimmer_id')
                    ->setName('swim_time_entry_swimmers_meet_swimmer_id')
            )
            ->create();

        $this->table('user_import_sessions')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('user_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('service_identifier', 'string', [
                'default' => null,
                'limit' => 50,
                'null' => false,
            ])
            ->addColumn('external_id', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => false,
            ])
            ->addColumn('status', 'string', [
                'comment' => 'pending_review | approved | rejected | imported',
                'default' => 'pending_review',
                'limit' => 20,
                'null' => false,
            ])
            ->addColumn('summary', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addIndex(
                $this->index('user_id')
                    ->setName('idx_uis_user_id')
            )
            ->addIndex(
                $this->index('status')
                    ->setName('idx_uis_status')
            )
            ->create();

        $this->table('user_swim_services')
            ->addColumn('id', 'integer', [
                'autoIncrement' => true,
                'default' => null,
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('user_id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('service_identifier', 'string', [
                'default' => null,
                'limit' => 50,
                'null' => false,
            ])
            ->addColumn('external_id', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => false,
            ])
            ->addColumn('display_name', 'string', [
                'default' => null,
                'limit' => 200,
                'null' => true,
            ])
            ->addColumn('last_synced_at', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addIndex(
                $this->index([
                        'user_id',
                        'service_identifier',
                        'external_id',
                    ])
                    ->setName('uq_uss_user_service_identity')
                    ->setType('unique')
            )
            ->addIndex(
                $this->index([
                        'service_identifier',
                        'external_id',
                    ])
                    ->setName('idx_uss_service_external')
            )
            ->create();

        $this->table('users')
            ->addColumn('id', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addPrimaryKey(['id'])
            ->addColumn('username', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('email', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('password', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => false,
            ])
            ->addColumn('first_name', 'string', [
                'default' => null,
                'limit' => 50,
                'null' => true,
            ])
            ->addColumn('last_name', 'string', [
                'default' => null,
                'limit' => 50,
                'null' => true,
            ])
            ->addColumn('token', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('token_expires', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('api_token', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('activation_date', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('secret', 'string', [
                'default' => null,
                'limit' => 32,
                'null' => true,
            ])
            ->addColumn('secret_verified', 'boolean', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('tos_date', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('active', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('is_superuser', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('role', 'string', [
                'default' => 'user',
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('created', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('modified', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('additional_data', 'text', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('last_login', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('lockout_time', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('login_token', 'string', [
                'default' => null,
                'limit' => 32,
                'null' => true,
            ])
            ->addColumn('login_token_date', 'datetime', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('token_send_requested', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('group_id', 'integer', [
                'default' => '2',
                'limit' => null,
                'null' => false,
                'signed' => false,
            ])
            ->addColumn('swim_gender_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('date_of_birth', 'date', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('phone', 'string', [
                'default' => null,
                'limit' => 45,
                'null' => true,
            ])
            ->addColumn('club_privacy_policy_id', 'integer', [
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('photo', 'string', [
                'default' => null,
                'limit' => 100,
                'null' => true,
            ])
            ->addColumn('photo_dir', 'string', [
                'default' => null,
                'limit' => 200,
                'null' => true,
            ])
            ->addColumn('created_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('modified_by', 'uuid', [
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addColumn('location_id', 'integer', [
                'comment' => 'FK → locations.id (HereGeocoding plugin)',
                'default' => null,
                'limit' => null,
                'null' => true,
                'signed' => false,
            ])
            ->addColumn('address_unit', 'string', [
                'default' => null,
                'limit' => 20,
                'null' => true,
            ])
            ->addColumn('preferred_language', 'string', [
                'comment' => 'User\'s preferred UI language (e.g. \\\\\"en\\\\\", \\\\\"fr\\\\\"). Null means use the site default.',
                'default' => null,
                'limit' => 10,
                'null' => true,
            ])
            ->addColumn('provider_payout_account_id', 'string', [
                'default' => null,
                'limit' => 255,
                'null' => true,
            ])
            ->addColumn('provider_payout_onboarding_complete', 'boolean', [
                'default' => false,
                'limit' => null,
                'null' => false,
            ])
            ->addColumn('info_confirmed_at', 'datetime', [
                'comment' => 'When the member last confirmed their own details; null means they must',
                'default' => null,
                'limit' => null,
                'null' => true,
            ])
            ->addIndex(
                $this->index('login_token')
                    ->setName('login_token')
            )
            ->addIndex(
                $this->index('swim_gender_id')
                    ->setName('fk_users_gender')
            )
            ->create();

        $this->table('club_coaches')
            ->addForeignKey(
                $this->foreignKey('club_coach_role_id')
                    ->setReferencedTable('club_coach_roles')
                    ->setReferencedColumns('id')
                    ->setDelete('SET_NULL')
                    ->setUpdate('RESTRICT')
                    ->setName('fk_club_coaches_club_coach_role')
            )
            ->update();

        $this->table('cms_media_items')
            ->addForeignKey(
                $this->foreignKey('cms_media_item_type_id')
                    ->setReferencedTable('cms_media_item_types')
                    ->setReferencedColumns('id')
                    ->setDelete('RESTRICT')
                    ->setUpdate('CASCADE')
                    ->setName('fk_cms_media_items_type')
            )
            ->update();

        $this->table('cms_widget_templates')
            ->addForeignKey(
                $this->foreignKey('cms_widget_type_id')
                    ->setReferencedTable('cms_widget_types')
                    ->setReferencedColumns('id')
                    ->setDelete('RESTRICT')
                    ->setUpdate('CASCADE')
                    ->setName('fk_cms_widget_templates_cms_widget_type')
            )
            ->update();

        $this->table('cms_widgets')
            ->addForeignKey(
                $this->foreignKey('store_group_order_id')
                    ->setReferencedTable('store_group_orders')
                    ->setReferencedColumns('id')
                    ->setDelete('SET_NULL')
                    ->setUpdate('NO_ACTION')
                    ->setName('fk_cms_widgets_store_group_order')
            )
            ->addForeignKey(
                $this->foreignKey('cms_widget_type_id')
                    ->setReferencedTable('cms_widget_types')
                    ->setReferencedColumns('id')
                    ->setDelete('RESTRICT')
                    ->setUpdate('CASCADE')
                    ->setName('fk_cms_widgets_cms_widget_type')
            )
            ->addForeignKey(
                $this->foreignKey('cms_widget_template_id')
                    ->setReferencedTable('cms_widget_templates')
                    ->setReferencedColumns('id')
                    ->setDelete('RESTRICT')
                    ->setUpdate('CASCADE')
                    ->setName('fk_cms_widgets_cms_widget_template')
            )
            ->addForeignKey(
                $this->foreignKey('meet_id')
                    ->setReferencedTable('meets')
                    ->setReferencedColumns('id')
                    ->setDelete('SET_NULL')
                    ->setUpdate('NO_ACTION')
                    ->setName('cms_widgets_meet_id')
            )
            ->update();

        $this->table('failed_password_attempts')
            ->addForeignKey(
                $this->foreignKey('user_id')
                    ->setReferencedTable('users')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('CASCADE')
                    ->setName('failed_password_attempts?1')
            )
            ->update();

        $this->table('meet_event_combo_items')
            ->addForeignKey(
                $this->foreignKey('meet_session_event_id')
                    ->setReferencedTable('meet_session_events')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('meet_event_combo_items_meet_session_event_id')
            )
            ->addForeignKey(
                $this->foreignKey('combo_id')
                    ->setReferencedTable('meet_event_combos')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('meet_event_combo_items_combo_id')
            )
            ->update();

        $this->table('meet_event_combos')
            ->addForeignKey(
                $this->foreignKey('meet_session_id')
                    ->setReferencedTable('meet_sessions')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('meet_event_combos_meet_session_id')
            )
            ->update();

        $this->table('meet_fees')
            ->addForeignKey(
                $this->foreignKey('meet_id')
                    ->setReferencedTable('meets')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('meet_fees_meet_id')
            )
            ->update();

        $this->table('meet_participants')
            ->addForeignKey(
                $this->foreignKey('user_id')
                    ->setReferencedTable('users')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('fk_mp_user')
            )
            ->addForeignKey(
                $this->foreignKey('meet_id')
                    ->setReferencedTable('meets')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('fk_mp_meet')
            )
            ->update();

        $this->table('meet_registration_events')
            ->addForeignKey(
                $this->foreignKey('meet_session_event_id')
                    ->setReferencedTable('meet_session_events')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('meet_swimmer_events_meet_session_event_id')
            )
            ->update();

        $this->table('meet_relay_team_members')
            ->addForeignKey(
                $this->foreignKey('meet_relay_team_id')
                    ->setReferencedTable('meet_relay_teams')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('CASCADE')
                    ->setName('fk_mrt_members_team')
            )
            ->addForeignKey(
                $this->foreignKey('meet_swimmer_id')
                    ->setReferencedTable('meet_swimmers')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('CASCADE')
                    ->setName('fk_mrt_members_swimmer')
            )
            ->update();

        $this->table('meet_relay_teams')
            ->addForeignKey(
                $this->foreignKey('meet_session_event_id')
                    ->setReferencedTable('meet_session_events')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('CASCADE')
                    ->setName('fk_meet_relay_teams_session_event')
            )
            ->update();

        $this->table('meet_rule_groups')
            ->addForeignKey(
                $this->foreignKey('meet_id')
                    ->setReferencedTable('meets')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('meet_rule_groups_meet_id')
            )
            ->update();

        $this->table('meet_rule_items')
            ->addForeignKey(
                $this->foreignKey('meet_rule_group_id')
                    ->setReferencedTable('meet_rule_groups')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('meet_rule_items_rule_group_id')
            )
            ->update();

        $this->table('meet_session_events')
            ->addForeignKey(
                $this->foreignKey('meet_session_id')
                    ->setReferencedTable('meet_sessions')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('meet_session_events_meet_session_id')
            )
            ->update();

        $this->table('meet_session_role_requirements')
            ->addForeignKey(
                $this->foreignKey('meet_session_id')
                    ->setReferencedTable('meet_sessions')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('meet_session_role_requirements_meet_session_id')
            )
            ->addForeignKey(
                $this->foreignKey('meet_role_id')
                    ->setReferencedTable('meet_roles')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('meet_session_role_requirements_meet_role_id')
            )
            ->update();

        $this->table('meet_sessions')
            ->addForeignKey(
                $this->foreignKey('meet_id')
                    ->setReferencedTable('meets')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('meet_sessions_meet_id')
            )
            ->addForeignKey(
                $this->foreignKey('place_id')
                    ->setReferencedTable('places')
                    ->setReferencedColumns('id')
                    ->setDelete('SET_NULL')
                    ->setUpdate('CASCADE')
                    ->setName('fk_meet_sessions_place_id')
            )
            ->update();

        $this->table('meet_swimmers')
            ->addForeignKey(
                $this->foreignKey('meet_id')
                    ->setReferencedTable('meets')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('meet_swimmers_meet_id')
            )
            ->addForeignKey(
                $this->foreignKey('swim_gender_id')
                    ->setReferencedTable('swim_genders')
                    ->setReferencedColumns('id')
                    ->setDelete('SET_NULL')
                    ->setUpdate('CASCADE')
                    ->setName('fk_meet_swimmers_swim_gender')
            )
            ->update();

        $this->table('meet_volunteer_assignments')
            ->addForeignKey(
                $this->foreignKey('meet_volunteer_id')
                    ->setReferencedTable('meet_volunteers')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('meet_volunteer_assignments_meet_volunteer_id')
            )
            ->addForeignKey(
                $this->foreignKey('meet_session_id')
                    ->setReferencedTable('meet_sessions')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('meet_volunteer_assignments_meet_session_id')
            )
            ->addForeignKey(
                $this->foreignKey('meet_role_id')
                    ->setReferencedTable('meet_roles')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('meet_volunteer_assignments_meet_role_id')
            )
            ->update();

        $this->table('meet_volunteers')
            ->addForeignKey(
                $this->foreignKey('meet_id')
                    ->setReferencedTable('meets')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('meet_volunteers_meet_id')
            )
            ->update();

        $this->table('meets')
            ->addForeignKey(
                $this->foreignKey('swim_course_id')
                    ->setReferencedTable('swim_courses')
                    ->setReferencedColumns('id')
                    ->setDelete('SET_NULL')
                    ->setUpdate('NO_ACTION')
                    ->setName('meets_swim_course_id')
            )
            ->addForeignKey(
                $this->foreignKey('place_type_id')
                    ->setReferencedTable('place_types')
                    ->setReferencedColumns('id')
                    ->setDelete('SET_NULL')
                    ->setUpdate('RESTRICT')
                    ->setName('fk_meets_place_type_id')
            )
            ->addForeignKey(
                $this->foreignKey('place_id')
                    ->setReferencedTable('places')
                    ->setReferencedColumns('id')
                    ->setDelete('SET_NULL')
                    ->setUpdate('RESTRICT')
                    ->setName('fk_meets_place_id')
            )
            ->update();

        $this->table('places')
            ->addForeignKey(
                $this->foreignKey('place_type_id')
                    ->setReferencedTable('place_types')
                    ->setReferencedColumns('id')
                    ->setDelete('SET_NULL')
                    ->setUpdate('RESTRICT')
                    ->setName('fk_places_place_type_id')
            )
            ->update();

        $this->table('places_swim_courses')
            ->addForeignKey(
                $this->foreignKey('place_id')
                    ->setReferencedTable('places')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('RESTRICT')
                    ->setName('fk_places_swim_courses_place_id')
            )
            ->addForeignKey(
                $this->foreignKey('swim_course_id')
                    ->setReferencedTable('swim_courses')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('facilities_swim_courses_swim_course_id')
            )
            ->update();

        $this->table('season_practices')
            ->addForeignKey(
                $this->foreignKey('place_id')
                    ->setReferencedTable('places')
                    ->setReferencedColumns('id')
                    ->setDelete('RESTRICT')
                    ->setUpdate('CASCADE')
                    ->setName('fk_season_practices_place_id')
            )
            ->update();

        $this->table('seasons')
            ->addForeignKey(
                $this->foreignKey('club_governing_body_year_id')
                    ->setReferencedTable('club_governing_body_years')
                    ->setReferencedColumns('id')
                    ->setDelete('SET_NULL')
                    ->setUpdate('NO_ACTION')
                    ->setName('seasons_club_governing_body_year_id')
            )
            ->update();

        $this->table('social_accounts')
            ->addForeignKey(
                $this->foreignKey('user_id')
                    ->setReferencedTable('users')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('CASCADE')
                    ->setName('social_accounts?1')
            )
            ->update();

        $this->table('store_product_entitlements')
            ->addForeignKey(
                $this->foreignKey('store_product_id')
                    ->setReferencedTable('store_products')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('RESTRICT')
                    ->setName('fk_store_product_entitlements_product')
            )
            ->update();

        $this->table('swim_events')
            ->addForeignKey(
                $this->foreignKey('swim_gender_id')
                    ->setReferencedTable('swim_genders')
                    ->setReferencedColumns('id')
                    ->setDelete('RESTRICT')
                    ->setUpdate('CASCADE')
                    ->setName('fk_swim_events_swim_gender')
            )
            ->update();

        $this->table('swim_records')
            ->addForeignKey(
                $this->foreignKey('record_set_id')
                    ->setReferencedTable('swim_record_sets')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('NO_ACTION')
                    ->setName('swim_records_record_set_id')
            )
            ->update();

        $this->table('swim_time_entries')
            ->addForeignKey(
                $this->foreignKey('swim_event_id')
                    ->setReferencedTable('swim_events')
                    ->setReferencedColumns('id')
                    ->setDelete('RESTRICT')
                    ->setUpdate('CASCADE')
                    ->setName('fk_swim_time_entries_swim_event')
            )
            ->addForeignKey(
                $this->foreignKey('practice_id')
                    ->setReferencedTable('season_practices')
                    ->setReferencedColumns('id')
                    ->setDelete('RESTRICT')
                    ->setUpdate('CASCADE')
                    ->setName('fk_swim_time_entries_practice')
            )
            ->addForeignKey(
                $this->foreignKey('meet_id')
                    ->setReferencedTable('meets')
                    ->setReferencedColumns('id')
                    ->setDelete('RESTRICT')
                    ->setUpdate('CASCADE')
                    ->setName('fk_swim_time_entries_meet')
            )
            ->addForeignKey(
                $this->foreignKey('swim_gender_id')
                    ->setReferencedTable('swim_genders')
                    ->setReferencedColumns('id')
                    ->setDelete('RESTRICT')
                    ->setUpdate('CASCADE')
                    ->setName('fk_swim_time_entries_gender')
            )
            ->addForeignKey(
                $this->foreignKey('swim_age_group_id')
                    ->setReferencedTable('swim_age_groups')
                    ->setReferencedColumns('id')
                    ->setDelete('RESTRICT')
                    ->setUpdate('CASCADE')
                    ->setName('fk_swim_time_entries_age_group')
            )
            ->update();

        $this->table('swim_time_entry_splits')
            ->addForeignKey(
                $this->foreignKey('swim_time_entry_id')
                    ->setReferencedTable('swim_time_entries')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('CASCADE')
                    ->setName('fk_swim_time_entry_splits_entry')
            )
            ->update();

        $this->table('swim_time_entry_swimmers')
            ->addForeignKey(
                $this->foreignKey('user_id')
                    ->setReferencedTable('users')
                    ->setReferencedColumns('id')
                    ->setDelete('SET_NULL')
                    ->setUpdate('CASCADE')
                    ->setName('fk_swim_time_entry_swimmers_user')
            )
            ->addForeignKey(
                $this->foreignKey('meet_swimmer_id')
                    ->setReferencedTable('meet_swimmers')
                    ->setReferencedColumns('id')
                    ->setDelete('SET_NULL')
                    ->setUpdate('CASCADE')
                    ->setName('fk_swim_time_entry_swimmers_meet_swimmer')
            )
            ->addForeignKey(
                $this->foreignKey('swim_time_entry_id')
                    ->setReferencedTable('swim_time_entries')
                    ->setReferencedColumns('id')
                    ->setDelete('CASCADE')
                    ->setUpdate('CASCADE')
                    ->setName('fk_swim_time_entry_swimmers_entry')
            )
            ->update();

        $this->table('users')
            ->addForeignKey(
                $this->foreignKey('swim_gender_id')
                    ->setReferencedTable('swim_genders')
                    ->setReferencedColumns('id')
                    ->setDelete('SET_NULL')
                    ->setUpdate('CASCADE')
                    ->setName('fk_users_swim_gender')
            )
            ->update();
    }

    /**
     * Down Method.
     *
     * More information on this method is available here:
     * https://book.cakephp.org/migrations/5/guides/writing-migrations/migration-methods.html#the-down-method
     *
     * @return void
     */
    public function down(): void
    {
        $this->table('club_coaches')
            ->dropForeignKey(
                'club_coach_role_id'
            )->save();

        $this->table('cms_media_items')
            ->dropForeignKey(
                'cms_media_item_type_id'
            )->save();

        $this->table('cms_widget_templates')
            ->dropForeignKey(
                'cms_widget_type_id'
            )->save();

        $this->table('cms_widgets')
            ->dropForeignKey(
                'store_group_order_id'
            )
            ->dropForeignKey(
                'cms_widget_type_id'
            )
            ->dropForeignKey(
                'cms_widget_template_id'
            )
            ->dropForeignKey(
                'meet_id'
            )->save();

        $this->table('failed_password_attempts')
            ->dropForeignKey(
                'user_id'
            )->save();

        $this->table('meet_event_combo_items')
            ->dropForeignKey(
                'meet_session_event_id'
            )
            ->dropForeignKey(
                'combo_id'
            )->save();

        $this->table('meet_event_combos')
            ->dropForeignKey(
                'meet_session_id'
            )->save();

        $this->table('meet_fees')
            ->dropForeignKey(
                'meet_id'
            )->save();

        $this->table('meet_participants')
            ->dropForeignKey(
                'user_id'
            )
            ->dropForeignKey(
                'meet_id'
            )->save();

        $this->table('meet_registration_events')
            ->dropForeignKey(
                'meet_session_event_id'
            )->save();

        $this->table('meet_relay_team_members')
            ->dropForeignKey(
                'meet_relay_team_id'
            )
            ->dropForeignKey(
                'meet_swimmer_id'
            )->save();

        $this->table('meet_relay_teams')
            ->dropForeignKey(
                'meet_session_event_id'
            )->save();

        $this->table('meet_rule_groups')
            ->dropForeignKey(
                'meet_id'
            )->save();

        $this->table('meet_rule_items')
            ->dropForeignKey(
                'meet_rule_group_id'
            )->save();

        $this->table('meet_session_events')
            ->dropForeignKey(
                'meet_session_id'
            )->save();

        $this->table('meet_session_role_requirements')
            ->dropForeignKey(
                'meet_session_id'
            )
            ->dropForeignKey(
                'meet_role_id'
            )->save();

        $this->table('meet_sessions')
            ->dropForeignKey(
                'meet_id'
            )
            ->dropForeignKey(
                'place_id'
            )->save();

        $this->table('meet_swimmers')
            ->dropForeignKey(
                'meet_id'
            )
            ->dropForeignKey(
                'swim_gender_id'
            )->save();

        $this->table('meet_volunteer_assignments')
            ->dropForeignKey(
                'meet_volunteer_id'
            )
            ->dropForeignKey(
                'meet_session_id'
            )
            ->dropForeignKey(
                'meet_role_id'
            )->save();

        $this->table('meet_volunteers')
            ->dropForeignKey(
                'meet_id'
            )->save();

        $this->table('meets')
            ->dropForeignKey(
                'swim_course_id'
            )
            ->dropForeignKey(
                'place_type_id'
            )
            ->dropForeignKey(
                'place_id'
            )->save();

        $this->table('places')
            ->dropForeignKey(
                'place_type_id'
            )->save();

        $this->table('places_swim_courses')
            ->dropForeignKey(
                'place_id'
            )
            ->dropForeignKey(
                'swim_course_id'
            )->save();

        $this->table('season_practices')
            ->dropForeignKey(
                'place_id'
            )->save();

        $this->table('seasons')
            ->dropForeignKey(
                'club_governing_body_year_id'
            )->save();

        $this->table('social_accounts')
            ->dropForeignKey(
                'user_id'
            )->save();

        $this->table('store_product_entitlements')
            ->dropForeignKey(
                'store_product_id'
            )->save();

        $this->table('swim_events')
            ->dropForeignKey(
                'swim_gender_id'
            )->save();

        $this->table('swim_records')
            ->dropForeignKey(
                'record_set_id'
            )->save();

        $this->table('swim_time_entries')
            ->dropForeignKey(
                'swim_event_id'
            )
            ->dropForeignKey(
                'practice_id'
            )
            ->dropForeignKey(
                'meet_id'
            )
            ->dropForeignKey(
                'swim_gender_id'
            )
            ->dropForeignKey(
                'swim_age_group_id'
            )->save();

        $this->table('swim_time_entry_splits')
            ->dropForeignKey(
                'swim_time_entry_id'
            )->save();

        $this->table('swim_time_entry_swimmers')
            ->dropForeignKey(
                'user_id'
            )
            ->dropForeignKey(
                'meet_swimmer_id'
            )
            ->dropForeignKey(
                'swim_time_entry_id'
            )->save();

        $this->table('users')
            ->dropForeignKey(
                'swim_gender_id'
            )->save();

        $this->table('cake_seeds')->drop()->save();
        $this->table('club_assets')->drop()->save();
        $this->table('club_award_recipients')->drop()->save();
        $this->table('club_awards')->drop()->save();
        $this->table('club_bylaw_docs')->drop()->save();
        $this->table('club_coach_roles')->drop()->save();
        $this->table('club_coaches')->drop()->save();
        $this->table('club_coaches_season_practices')->drop()->save();
        $this->table('club_committee_members')->drop()->save();
        $this->table('club_committee_objectives')->drop()->save();
        $this->table('club_committees')->drop()->save();
        $this->table('club_event_participants')->drop()->save();
        $this->table('club_event_types')->drop()->save();
        $this->table('club_events')->drop()->save();
        $this->table('club_executive_roles')->drop()->save();
        $this->table('club_executives')->drop()->save();
        $this->table('club_expense_types')->drop()->save();
        $this->table('club_expenses')->drop()->save();
        $this->table('club_fee_schedules')->drop()->save();
        $this->table('club_fee_types')->drop()->save();
        $this->table('club_governing_bodies')->drop()->save();
        $this->table('club_governing_body_registrations')->drop()->save();
        $this->table('club_governing_body_years')->drop()->save();
        $this->table('club_liability_waivers')->drop()->save();
        $this->table('club_news_articles')->drop()->save();
        $this->table('club_practice_groups')->drop()->save();
        $this->table('club_practice_groups_season_practices')->drop()->save();
        $this->table('club_privacy_policies')->drop()->save();
        $this->table('club_revenue_types')->drop()->save();
        $this->table('club_revenues')->drop()->save();
        $this->table('club_workout_types')->drop()->save();
        $this->table('club_workouts')->drop()->save();
        $this->table('cms_media_item_types')->drop()->save();
        $this->table('cms_media_items')->drop()->save();
        $this->table('cms_menu_items')->drop()->save();
        $this->table('cms_menus')->drop()->save();
        $this->table('cms_pages')->drop()->save();
        $this->table('cms_theme_blocks')->drop()->save();
        $this->table('cms_tokens')->drop()->save();
        $this->table('cms_widget_templates')->drop()->save();
        $this->table('cms_widget_types')->drop()->save();
        $this->table('cms_widgets')->drop()->save();
        $this->table('content_translations')->drop()->save();
        $this->table('email_logs')->drop()->save();
        $this->table('email_templates')->drop()->save();
        $this->table('email_triggers')->drop()->save();
        $this->table('failed_password_attempts')->drop()->save();
        $this->table('groups')->drop()->save();
        $this->table('locations')->drop()->save();
        $this->table('meet_event_combo_items')->drop()->save();
        $this->table('meet_event_combos')->drop()->save();
        $this->table('meet_external_ids')->drop()->save();
        $this->table('meet_fees')->drop()->save();
        $this->table('meet_participants')->drop()->save();
        $this->table('meet_registration_event_combos')->drop()->save();
        $this->table('meet_registration_events')->drop()->save();
        $this->table('meet_relay_team_members')->drop()->save();
        $this->table('meet_relay_teams')->drop()->save();
        $this->table('meet_roles')->drop()->save();
        $this->table('meet_rule_groups')->drop()->save();
        $this->table('meet_rule_items')->drop()->save();
        $this->table('meet_session_events')->drop()->save();
        $this->table('meet_session_role_requirements')->drop()->save();
        $this->table('meet_sessions')->drop()->save();
        $this->table('meet_swimmer_registrations')->drop()->save();
        $this->table('meet_swimmers')->drop()->save();
        $this->table('meet_volunteer_assignments')->drop()->save();
        $this->table('meet_volunteers')->drop()->save();
        $this->table('meets')->drop()->save();
        $this->table('payment_items')->drop()->save();
        $this->table('payment_refund_reasons')->drop()->save();
        $this->table('payment_types')->drop()->save();
        $this->table('payments')->drop()->save();
        $this->table('payments_removed_log')->drop()->save();
        $this->table('place_types')->drop()->save();
        $this->table('places')->drop()->save();
        $this->table('places_swim_courses')->drop()->save();
        $this->table('season_membership_group_history')->drop()->save();
        $this->table('season_membership_package_fees')->drop()->save();
        $this->table('season_membership_package_practice_groups')->drop()->save();
        $this->table('season_membership_packages')->drop()->save();
        $this->table('season_membership_rebates')->drop()->save();
        $this->table('season_memberships')->drop()->save();
        $this->table('season_practice_guests')->drop()->save();
        $this->table('season_practices')->drop()->save();
        $this->table('season_practices_season_memberships')->drop()->save();
        $this->table('season_rebate_rules')->drop()->save();
        $this->table('season_rebate_types')->drop()->save();
        $this->table('seasons')->drop()->save();
        $this->table('site_settings')->drop()->save();
        $this->table('site_styles')->drop()->save();
        $this->table('social_accounts')->drop()->save();
        $this->table('staged_meets')->drop()->save();
        $this->table('staged_swim_time_entries')->drop()->save();
        $this->table('staged_swim_time_entry_splits')->drop()->save();
        $this->table('store_group_order_fulfillments')->drop()->save();
        $this->table('store_group_order_items')->drop()->save();
        $this->table('store_group_order_user_items')->drop()->save();
        $this->table('store_group_orders')->drop()->save();
        $this->table('store_inventory_movement_reasons')->drop()->save();
        $this->table('store_inventory_movements')->drop()->save();
        $this->table('store_order_items')->drop()->save();
        $this->table('store_order_statuses')->drop()->save();
        $this->table('store_orders')->drop()->save();
        $this->table('store_product_entitlements')->drop()->save();
        $this->table('store_product_photos')->drop()->save();
        $this->table('store_product_variants')->drop()->save();
        $this->table('store_products')->drop()->save();
        $this->table('store_products_meets')->drop()->save();
        $this->table('store_products_seasons')->drop()->save();
        $this->table('store_purchase_order_items')->drop()->save();
        $this->table('store_purchase_orders')->drop()->save();
        $this->table('swim_age_groups')->drop()->save();
        $this->table('swim_courses')->drop()->save();
        $this->table('swim_event_definitions')->drop()->save();
        $this->table('swim_event_types')->drop()->save();
        $this->table('swim_events')->drop()->save();
        $this->table('swim_genders')->drop()->save();
        $this->table('swim_record_sets')->drop()->save();
        $this->table('swim_records')->drop()->save();
        $this->table('swim_relay_sizes')->drop()->save();
        $this->table('swim_service_clubs')->drop()->save();
        $this->table('swim_strokes')->drop()->save();
        $this->table('swim_time_entries')->drop()->save();
        $this->table('swim_time_entry_splits')->drop()->save();
        $this->table('swim_time_entry_swimmers')->drop()->save();
        $this->table('user_import_sessions')->drop()->save();
        $this->table('user_swim_services')->drop()->save();
        $this->table('users')->drop()->save();
    }
}
