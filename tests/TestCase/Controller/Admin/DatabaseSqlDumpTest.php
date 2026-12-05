<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Controller\Admin\DatabaseController;
use App\Test\TestCase\AppTestCase;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\Http\ServerRequest;
use ReflectionMethod;
use Throwable;

/**
 * Replaying an uploaded SQL file: a statement that fails must not leave the connection with its
 * foreign-key checks switched off.
 */
class DatabaseSqlDumpTest extends AppTestCase
{
    public function testAFailingStatementStillTurnsForeignKeyChecksBackOn(): void
    {
        $conn = ConnectionManager::get('test');
        assert($conn instanceof Connection);
        $controller = new DatabaseController(new ServerRequest());
        $replay = new ReflectionMethod($controller, 'executeSqlDump');

        $thrown = null;
        try {
            $replay->invoke($controller, "-- a dump\nSELECT 1;\nINSERT INTO no_such_table_9981 VALUES (1);\n");
        } catch (Throwable $e) {
            $thrown = $e;
        } finally {
            if ($conn->inTransaction()) {
                $conn->rollback();
            }
        }

        $this->assertNotNull($thrown, 'The statement against a missing table should have failed.');
        $checks = $conn->execute('SELECT @@SESSION.foreign_key_checks AS c')->fetch('assoc')['c'];
        $conn->execute('SET FOREIGN_KEY_CHECKS = 1');
        $this->assertSame(1, (int)$checks);
    }
}
