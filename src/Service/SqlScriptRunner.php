<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\SqlStatements;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Throwable;

/**
 * Runs an SQL script against the database: a backup's dump, or a file an administrator uploads.
 *
 * Every statement here is raw by definition. The script is DDL and INSERTs replayed verbatim, so
 * that a restore is faithful to what was stored. Foreign keys are not checked meanwhile, because a
 * dump's table order does not respect them.
 *
 * All of it, or none of it, as far as the server allows: what is uploaded is not always a whole
 * dump, and a file of INSERTs that stops halfway would otherwise leave the first ones written. But
 * the server commits by itself whenever a table is created or dropped, so a dump cannot be undone.
 * The exception says which of the two it was.
 */
class SqlScriptRunner
{
    /**
     * @param resource $stream
     * @throws \App\Service\SqlScriptFailedException
     */
    public function run($stream): void
    {
        $connection = ConnectionManager::get('default');
        assert($connection instanceof Connection);

        $committed = false;
        $connection->begin();
        $connection->execute('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach (SqlStatements::from($stream) as $statement) {
                $connection->execute($statement);
                $committed = $committed || !$connection->getDriver()->inTransaction();
            }
            $connection->commit();
        } catch (Throwable $e) {
            throw new SqlScriptFailedException($this->undo($connection) || $committed, $e);
        } finally {
            // A session setting, outside the transaction: without this the connection would carry on
            // with foreign keys unchecked. If the connection is lost, so is the setting.
            try {
                $connection->execute('SET FOREIGN_KEY_CHECKS = 1');
            } catch (Throwable) {
            }
        }
    }

    /**
     * @return bool Whether there was no transaction left to undo: the statement that failed had
     *   already ended it, which the driver is not told of when a statement fails.
     */
    private function undo(Connection $connection): bool
    {
        try {
            // A server variable, which no query builder reads.
            $open = (bool)$connection->execute('SELECT @@in_transaction')->fetchColumn(0);
            $connection->rollback();

            return !$open;
        } catch (Throwable) {
            return false; // The connection is lost, and the server undoes an open transaction itself.
        }
    }
}
