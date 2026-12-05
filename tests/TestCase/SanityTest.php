<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use Cake\Datasource\ConnectionManager;

class SanityTest extends AppTestCase
{
    public function testTheTestDatabaseIsBuiltFromTheMigrations(): void
    {
        $tables = ConnectionManager::get('test')->getSchemaCollection()->listTables();
        $this->assertContains('payments', $tables);
        $this->assertContains('club_expenses', $tables);
    }
}
