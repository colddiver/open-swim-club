<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Database\Connection;
use Cake\Database\Schema\Collection;
use Cake\Datasource\ConnectionManager;

class DatabaseDumpService
{
    private Connection $connection;

    public function __construct()
    {
        $connection = ConnectionManager::get('default');
        assert($connection instanceof Connection);
        $this->connection = $connection;
    }

    /**
     * Every table in the schema, views included. The dump has to cover tables
     * the application has no Table class for (junctions, phinxlog, cake_seeds),
     * so it asks the database what exists rather than the ORM what is modelled --
     * through an uncached schema collection, so a table added since the metadata
     * cache was last written is not left out of a backup.
     *
     * @return array<int, string>
     */
    public function getTables(): array
    {
        $tables = (new Collection($this->connection))->listTables();
        sort($tables);

        return $tables;
    }

    public function fullDump(): string
    {
        $tables = $this->getTables();
        $modes = array_fill_keys($tables, 'full');
        return $this->generateDump($tables, $modes);
    }

    /**
     * A dump of the named tables only.
     *
     * The names arrive from a request and are spliced into SQL as identifiers, which no binding can
     * protect, so anything that is not a table this database actually has is dropped here, before
     * a single statement is built -- whoever the caller is.
     *
     * @param array<mixed> $tables Table names, in the order to dump them.
     * @param array<string, string> $modes Table name => 'schema' or 'full'.
     */
    public function partialDump(array $tables, array $modes): string
    {
        $tables = array_values(array_intersect(array_filter($tables, 'is_string'), $this->getTables()));

        return $this->generateDump($tables, $modes);
    }

    private function generateDump(array $tables, array $modes): string
    {
        $lines = [];
        $lines[] = '-- SQL Dump';
        $lines[] = '-- Generated: ' . date('Y-m-d H:i:s');
        $lines[] = '-- Tables: ' . implode(', ', $tables);
        $lines[] = '-- ----------------------------------------';
        $lines[] = '';
        $lines[] = 'SET FOREIGN_KEY_CHECKS = 0;';
        $lines[] = 'SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";';
        $lines[] = 'SET NAMES utf8mb4;';
        $lines[] = '';

        foreach ($tables as $table) {
            $includeData = ($modes[$table] ?? 'full') !== 'schema';
            $lines[] = $this->dumpTable($table, $includeData);
        }

        $lines[] = 'SET FOREIGN_KEY_CHECKS = 1;';
        $lines[] = '';

        return implode("\n", $lines);
    }

    private function dumpTable(string $table, bool $includeData): string
    {
        $lines = [];
        $lines[] = '-- ----------------------------------------';
        $lines[] = "-- Table: `{$table}`";
        $lines[] = '-- ----------------------------------------';
        $lines[] = "DROP TABLE IF EXISTS `{$table}`;";

        // SHOW CREATE TABLE reproduces the exact DDL — indexes, engine, charset,
        // FK clauses. The ORM's schema collection describes columns but cannot
        // round-trip a definition a restore can replay verbatim.
        $create = $this->connection->execute("SHOW CREATE TABLE `{$table}`")->fetch('num');
        $lines[] = $create[1] . ';';
        $lines[] = '';

        if ($includeData) {
            // Dumped as raw numeric rows on purpose: hydrating entities would
            // apply type casting, virtual fields and behaviors, so what came back
            // would no longer be a faithful copy of what is stored. $table comes
            // from getTables() (the server), never from user input.
            $rows = $this->connection->execute("SELECT * FROM `{$table}`")->fetchAll('assoc');

            if (!empty($rows)) {
                // The column list is the SELECT *'s own, read off the first row, so it
                // matches the values below by construction.
                $colList = implode(', ', array_map(fn($c) => '`' . $c . '`', array_keys($rows[0])));

                $valueRows = array_map(function (array $row): string {
                    $values = array_map(function ($val): string {
                        if ($val === null) {
                            return 'NULL';
                        }
                        return "'" . str_replace(
                            ["\\", "'", "\n", "\r", "\0"],
                            ["\\\\", "\\'", "\\n", "\\r", "\\0"],
                            (string)$val
                        ) . "'";
                    }, $row);
                    return '(' . implode(', ', $values) . ')';
                }, $rows);

                $lines[] = "INSERT INTO `{$table}` ({$colList}) VALUES";
                $lines[] = implode(",\n", $valueRows) . ';';
                $lines[] = '';
            }
        }

        return implode("\n", $lines);
    }
}
