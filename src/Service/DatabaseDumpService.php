<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Database\Connection;
use Cake\Database\Schema\Collection;
use Cake\Datasource\ConnectionManager;
use Generator;
use RuntimeException;

class DatabaseDumpService
{
    /**
     * The most that goes in one INSERT, in bytes: the server refuses a statement over
     * `max_allowed_packet`, 16 MB by default. (One row larger than this gets its own.)
     */
    private const MAX_INSERT = 1024 * 1024;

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

    /**
     * A dump of everything, written as it is read: held in memory, it takes several times its size.
     *
     * @param resource $stream
     */
    public function writeFullDump($stream): void
    {
        $this->write($stream, $this->generateDump($this->getTables(), []));
    }

    /**
     * A dump of the named tables only.
     *
     * The names arrive from a request and are spliced into SQL as identifiers, which no binding can
     * protect, so anything that is not a table this database actually has is dropped here, before
     * a single statement is built -- whoever the caller is.
     *
     * @param resource $stream
     * @param array<mixed> $tables Table names, in the order to dump them.
     * @param array<string, string> $modes Table name => 'schema' or 'full'.
     */
    public function writePartialDump($stream, array $tables, array $modes): void
    {
        $tables = array_values(array_intersect(array_filter($tables, 'is_string'), $this->getTables()));

        $this->write($stream, $this->generateDump($tables, $modes));
    }

    /**
     * @param resource $stream
     * @param \Generator<int, string> $dump
     */
    private function write($stream, Generator $dump): void
    {
        foreach ($dump as $part) {
            if (fwrite($stream, $part) !== strlen($part)) {
                // Thrown from inside the dump, which lets go of the table it was reading.
                $dump->throw(new RuntimeException('Could not write the database dump. Is the disk full?'));
            }
        }
    }

    /**
     * @param array<int, string> $tables
     * @param array<string, string> $modes
     * @return \Generator<int, string>
     */
    private function generateDump(array $tables, array $modes): Generator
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
        yield implode("\n", $lines) . "\n\n";

        foreach ($tables as $table) {
            $includeData = ($modes[$table] ?? 'full') !== 'schema';
            yield from $this->dumpTable($table, $includeData);
        }

        yield "SET FOREIGN_KEY_CHECKS = 1;\n";
    }

    /**
     * @return \Generator<int, string>
     */
    private function dumpTable(string $table, bool $includeData): Generator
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
        yield implode("\n", $lines) . "\n\n";

        if ($includeData) {
            // Dumped as raw numeric rows on purpose: hydrating entities would
            // apply type casting, virtual fields and behaviors, so what came back
            // would no longer be a faithful copy of what is stored. $table comes
            // from getTables() (the server), never from user input.
            //
            // Unbuffered: the driver otherwise fetches the whole table before the first row is read.
            // Nothing else can be asked of the connection until the rows are read or let go.
            $rows = $this->connection->selectQuery('*', "`{$table}`")->disableBufferedResults()->execute();
            $insert = '';
            $batch = [];
            $size = 0;
            try {
                while (($row = $rows->fetch('assoc')) !== false) {
                    // The column list is the SELECT *'s own, read off the first row, so it matches the
                    // values by construction.
                    $columns = implode('`, `', array_keys($row));
                    $insert = $insert ?: "INSERT INTO `{$table}` (`{$columns}`) VALUES\n";
                    $values = $this->values($row);
                    if ($batch !== [] && $size + strlen($values) > self::MAX_INSERT) {
                        yield $insert . implode(",\n", $batch) . ";\n";
                        $batch = [];
                        $size = 0;
                    }
                    $batch[] = $values;
                    $size += strlen($values);
                }
            } finally {
                $rows->closeCursor();
            }
            if ($batch !== []) {
                yield $insert . implode(",\n", $batch) . ";\n\n";
            }
        }
    }

    /**
     * @param array<string, mixed> $row
     */
    private function values(array $row): string
    {
        return '(' . implode(', ', array_map(fn($value): string => $value === null ? 'NULL' : "'" . str_replace(
            ['\\', "'", "\n", "\r", "\0"],
            ['\\\\', "\\'", '\\n', '\\r', '\\0'],
            (string)$value,
        ) . "'", $row)) . ')';
    }
}
