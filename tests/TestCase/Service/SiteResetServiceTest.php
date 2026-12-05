<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\SiteResetService;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use ReflectionMethod;

/**
 * Only the part of the reset that decides what it will drop. Nothing here drops anything.
 */
class SiteResetServiceTest extends AppTestCase
{
    public function testItWouldDropEveryBaseTableAndNoView(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DROP VIEW IF EXISTS v9981_reset_probe');
        $conn->execute('CREATE VIEW v9981_reset_probe AS SELECT 1 AS one');
        try {
            $expected = array_column($conn->execute(
                "SELECT TABLE_NAME AS t FROM information_schema.TABLES
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'",
            )->fetchAll('assoc'), 't');

            $tables = (new ReflectionMethod(SiteResetService::class, 'baseTables'))
                ->invoke(new SiteResetService());
        } finally {
            $conn->execute('DROP VIEW IF EXISTS v9981_reset_probe');
        }

        sort($expected);
        sort($tables);
        $this->assertSame($expected, $tables);
        $this->assertContains('users', $tables);
        $this->assertNotContains('v9981_reset_probe', $tables);
    }
}
