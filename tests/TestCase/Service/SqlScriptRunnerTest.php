<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\SqlScriptFailedException;
use App\Service\SqlScriptRunner;
use App\Test\TestCase\AppTestCase;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;

/**
 * Running an SQL file: a statement that fails must not leave the connection with its foreign-key
 * checks switched off, nor in a transaction.
 */
class SqlScriptRunnerTest extends AppTestCase
{
    public function testAFailingStatementStillTurnsForeignKeyChecksBackOn(): void
    {
        $conn = ConnectionManager::get('test');
        assert($conn instanceof Connection);
        $stream = fopen('php://memory', 'w+b');
        assert($stream !== false);
        fwrite($stream, "-- a dump\nSELECT 1;\nINSERT INTO no_such_table_9981 VALUES (1);\n");
        rewind($stream);

        $thrown = null;
        try {
            (new SqlScriptRunner())->run($stream);
        } catch (SqlScriptFailedException $e) {
            $thrown = $e;
        }

        $checks = $conn->execute('SELECT @@SESSION.foreign_key_checks AS c')->fetch('assoc')['c'];
        $conn->execute('SET FOREIGN_KEY_CHECKS = 1');
        $this->assertNotNull($thrown, 'The statement against a missing table should have failed.');
        $this->assertFalse($thrown->changed);
        $this->assertFalse($conn->inTransaction());
        $this->assertSame(1, (int)$checks);
    }
}
