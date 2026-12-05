<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Holds the whole schema on one collation: utf8mb4_uca1400_ai_ci.
 *
 * This runs before the schema itself, so ALTER DATABASE lands first and every table the
 * baseline creates inherits the right collation — on an empty database the table loop below
 * then finds nothing to do. It is kept as a migration rather than written into the baseline
 * because a snapshot does not record collation: it inherits whatever the server defaults to,
 * and a host defaulting to utf8mb4_general_ci (MariaDB 10.x) or utf8mb4_0900_ai_ci (MySQL 8)
 * would otherwise build the entire schema on the wrong one, silently.
 *
 * It is also what brings an older database up to date. The schema here was created as
 * utf8mb4_unicode_ci — UCA 4.0.0, which MariaDB keeps only for compatibility — while the
 * server defaults to uca1400 (UCA 14.0.0) on 11.4, so every table sat on the old collation
 * while every connection ran on the new one. Both are accent- and case-insensitive, which is
 * why nothing broke, but two collations in one schema is a trap: the day a query compares
 * two columns from different ones, MariaDB raises "Illegal mix of collations".
 *
 * Accent-insensitivity is what the app needs either way — a member searching "Lefevre"
 * finds "Lefèvre" — and UCA 14.0.0 gets that right across more scripts than 4.0.0 did.
 *
 * Two stragglers are fixed on the way through: users.photo and users.photo_dir were
 * utf8mb3, which cannot store a 4-byte character at all. They hold Proffer filenames, so
 * the day someone uploads a photo whose name carries an emoji, the write fails.
 *
 * The database default is converted too, so tables created after this land here without
 * anyone having to remember.
 *
 * Every UUID key here is a char(36), so both ends of those foreign keys are character
 * columns — and MariaDB will not re-collate a column under a foreign key at all (error
 * 1832), with the constraint disabled or the copy algorithm forced. They are dropped,
 * the tables converted, and then restored with the same names, columns and referential
 * rules, read back out of information_schema rather than written down here.
 *
 * Restoring them is done in a finally block and skips any that already exist, so a
 * conversion that throws part-way still gives the constraints back. Should that happen the
 * migration is not recorded, and re-running converts only what is still on the old
 * collation.
 *
 * One cosmetic difference survives: a restored ON UPDATE RESTRICT is reported afterwards as
 * NO ACTION. InnoDB stores no distinction between them — the rest of this schema's
 * non-cascading keys already read NO ACTION — and the restored constraints were checked to
 * still reject an orphaning update.
 */
class SetSchemaCollation extends BaseMigration
{
    private const CHARSET   = 'utf8mb4';
    private const COLLATION = 'utf8mb4_uca1400_ai_ci';

    /** Where a rollback puts it: what this schema was on before the standardisation. */
    private const PREVIOUS_COLLATION = 'utf8mb4_unicode_ci';

    public function up(): void
    {
        $this->convertEverythingTo(self::COLLATION);
    }

    /**
     * Back to utf8mb4_unicode_ci.
     *
     * users.photo and photo_dir stay utf8mb4 rather than returning to utf8mb3: a
     * table-level convert cannot single out two columns, and narrowing a character set is
     * the one direction that can fail on real data.
     */
    public function down(): void
    {
        $this->convertEverythingTo(self::PREVIOUS_COLLATION);
    }

    private function convertEverythingTo(string $collation): void
    {
        $schema = $this->currentSchema();

        // The default first, so anything created later inherits it even if a table
        // conversion below fails and the migration stops.
        $this->execute(sprintf(
            'ALTER DATABASE `%s` CHARACTER SET %s COLLATE %s',
            $schema,
            self::CHARSET,
            $collation
        ));

        $foreignKeys = $this->characterColumnForeignKeys($schema);

        // Off for the duration: a constraint cannot be restored while the check is live if
        // any row on either side is orphaned, and this migration is not the place to
        // discover that. Nothing here touches a row, so no write slips past.
        $this->execute('SET FOREIGN_KEY_CHECKS = 0');

        try {
            foreach ($foreignKeys as $fk) {
                $this->execute(sprintf(
                    'ALTER TABLE `%s` DROP FOREIGN KEY `%s`',
                    $fk['table'],
                    $fk['name']
                ));
            }

            foreach ($this->tablesNotOn($schema, $collation) as $tableName) {
                // CONVERT TO also rewrites every character column, which is the point: a
                // table-level collation nobody's columns use would be cosmetic.
                $this->execute(sprintf(
                    'ALTER TABLE `%s` CONVERT TO CHARACTER SET %s COLLATE %s',
                    $tableName,
                    self::CHARSET,
                    $collation
                ));
            }
        } finally {
            $this->restoreForeignKeys($schema, $foreignKeys);
            $this->execute('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /**
     * Re-adds the constraints, skipping any still in place.
     *
     * Runs even when the conversion threw, so the schema is never left without its
     * constraints. A failure to restore is reported with the constraint named — that is
     * the one outcome someone has to act on by hand.
     *
     * @param array<int, array{name: string, table: string, columns: string, ref_table: string, ref_columns: string, update_rule: string, delete_rule: string}> $foreignKeys
     */
    private function restoreForeignKeys(string $schema, array $foreignKeys): void
    {
        $existing = $this->existingConstraintNames($schema);
        $failed   = [];

        foreach ($foreignKeys as $fk) {
            if (isset($existing[$fk['name']])) {
                continue;
            }

            try {
                $this->execute(sprintf(
                    'ALTER TABLE `%s` ADD CONSTRAINT `%s` FOREIGN KEY (%s)
                         REFERENCES `%s` (%s) ON UPDATE %s ON DELETE %s',
                    $fk['table'],
                    $fk['name'],
                    $this->quoteColumns($fk['columns']),
                    $fk['ref_table'],
                    $this->quoteColumns($fk['ref_columns']),
                    $fk['update_rule'],
                    $fk['delete_rule']
                ));
            } catch (\Throwable $e) {
                $failed[] = $fk['name'] . ' on ' . $fk['table'] . ' (' . $e->getMessage() . ')';
            }
        }

        if ($failed) {
            throw new \RuntimeException(
                'Collation conversion could not restore these foreign keys: ' . implode('; ', $failed)
            );
        }
    }

    /**
     * Foreign keys with a character column on either end — the ones that block a convert.
     *
     * Read from information_schema so the list is whatever this database actually has,
     * including constraint names the ORM generated.
     *
     * @return array<int, array{name: string, table: string, columns: string, ref_table: string, ref_columns: string, update_rule: string, delete_rule: string}>
     */
    private function characterColumnForeignKeys(string $schema): array
    {
        $rows = $this->fetchAll(sprintf(
            "SELECT rc.CONSTRAINT_NAME                                                AS name,
                    k.TABLE_NAME                                                      AS tbl,
                    GROUP_CONCAT(k.COLUMN_NAME ORDER BY k.ORDINAL_POSITION)           AS cols,
                    k.REFERENCED_TABLE_NAME                                           AS ref_table,
                    GROUP_CONCAT(k.REFERENCED_COLUMN_NAME ORDER BY k.ORDINAL_POSITION) AS ref_cols,
                    rc.UPDATE_RULE                                                    AS update_rule,
                    rc.DELETE_RULE                                                    AS delete_rule
               FROM information_schema.REFERENTIAL_CONSTRAINTS rc
               JOIN information_schema.KEY_COLUMN_USAGE k
                    ON k.CONSTRAINT_SCHEMA = rc.CONSTRAINT_SCHEMA
                   AND k.CONSTRAINT_NAME = rc.CONSTRAINT_NAME
                   AND k.TABLE_NAME = rc.TABLE_NAME
               JOIN information_schema.COLUMNS c
                    ON c.TABLE_SCHEMA = k.TABLE_SCHEMA
                   AND c.TABLE_NAME = k.TABLE_NAME
                   AND c.COLUMN_NAME = k.COLUMN_NAME
              WHERE rc.CONSTRAINT_SCHEMA = '%s'
                AND c.COLLATION_NAME IS NOT NULL
              GROUP BY rc.CONSTRAINT_NAME, k.TABLE_NAME, k.REFERENCED_TABLE_NAME,
                       rc.UPDATE_RULE, rc.DELETE_RULE
              ORDER BY k.TABLE_NAME, rc.CONSTRAINT_NAME",
            $this->escape($schema)
        ));

        return array_map(fn($row) => [
            'name'        => (string)$row['name'],
            'table'       => (string)$row['tbl'],
            'columns'     => (string)$row['cols'],
            'ref_table'   => (string)$row['ref_table'],
            'ref_columns' => (string)$row['ref_cols'],
            'update_rule' => (string)$row['update_rule'],
            'delete_rule' => (string)$row['delete_rule'],
        ], $rows);
    }

    /**
     * @return array<string, true>
     */
    private function existingConstraintNames(string $schema): array
    {
        $rows = $this->fetchAll(sprintf(
            "SELECT CONSTRAINT_NAME AS name
               FROM information_schema.REFERENTIAL_CONSTRAINTS
              WHERE CONSTRAINT_SCHEMA = '%s'",
            $this->escape($schema)
        ));

        $names = [];
        foreach ($rows as $row) {
            $names[(string)$row['name']] = true;
        }

        return $names;
    }

    /**
     * Base tables with anything still off the target collation, the migration log last.
     *
     * A table's own collation is not enough to go on: a column can carry its own, so both
     * are checked and the whole table is converted if either disagrees. Views have no
     * collation and would fail the ALTER. cake_migrations goes last only because this
     * migration is about to write its own row into it — there is no reason to convert it
     * mid-run and then immediately depend on it. phinxlog is named too, for a database old
     * enough to still carry the previous tracker.
     *
     * @return array<int, string>
     */
    private function tablesNotOn(string $schema, string $collation): array
    {
        $rows = $this->fetchAll(sprintf(
            "SELECT t.TABLE_NAME AS name
               FROM information_schema.TABLES t
              WHERE t.TABLE_SCHEMA = '%1\$s'
                AND t.TABLE_TYPE = 'BASE TABLE'
                AND (t.TABLE_COLLATION IS NULL
                     OR t.TABLE_COLLATION <> '%2\$s'
                     OR EXISTS (SELECT 1
                                  FROM information_schema.COLUMNS c
                                 WHERE c.TABLE_SCHEMA = t.TABLE_SCHEMA
                                   AND c.TABLE_NAME = t.TABLE_NAME
                                   AND c.COLLATION_NAME IS NOT NULL
                                   AND c.COLLATION_NAME <> '%2\$s'))
              ORDER BY t.TABLE_NAME IN ('cake_migrations', 'phinxlog'), t.TABLE_NAME",
            $this->escape($schema),
            $this->escape($collation)
        ));

        return array_map(fn($row) => (string)$row['name'], $rows);
    }

    /** `a`, `b` from "a,b" — column lists come back from information_schema comma-joined. */
    private function quoteColumns(string $commaSeparated): string
    {
        $columns = array_map(
            fn($column) => '`' . trim($column) . '`',
            explode(',', $commaSeparated)
        );

        return implode(', ', $columns);
    }

    private function currentSchema(): string
    {
        $row = $this->fetchRow('SELECT DATABASE() AS db');

        return (string)$row['db'];
    }

    private function escape(string $value): string
    {
        return str_replace(["\\", "'"], ["\\\\", "\\'"], $value);
    }
}
