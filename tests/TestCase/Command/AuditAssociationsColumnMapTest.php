<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use App\Command\AuditAssociationsCommand;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use ReflectionMethod;

/**
 * The column map `audit_associations` checks every foreign and binding key against.
 *
 * It has to be the database as it is now: the audit exists to catch an association that has
 * drifted from the schema, and a column map read from the metadata cache would describe the
 * schema as it was when the cache was warmed.
 */
class AuditAssociationsColumnMapTest extends AppTestCase
{
    private const PROBE = 'fb99_audit_probe';

    protected function setUp(): void
    {
        parent::setUp();
        $conn = ConnectionManager::get('test');
        $conn->execute('DROP TABLE IF EXISTS ' . self::PROBE);
        $conn->execute('CREATE TABLE ' . self::PROBE . ' (id INT PRIMARY KEY, first_col INT)');
    }

    protected function tearDown(): void
    {
        ConnectionManager::get('test')->execute('DROP TABLE IF EXISTS ' . self::PROBE);
        parent::tearDown();
    }

    public function testEveryTableAndColumnIsMapped(): void
    {
        $map = $this->columnMap();

        $expected = ConnectionManager::get('test')->execute(
            'SELECT table_name t, column_name c FROM information_schema.columns
              WHERE table_schema = DATABASE()',
        )->fetchAll('assoc');
        $this->assertSame(count($expected), array_sum(array_map('count', $map)));
        foreach ($expected as $row) {
            $this->assertTrue($map[$row['t']][$row['c']] ?? false, "{$row['t']}.{$row['c']}");
        }
        $this->assertTrue($map['feedback_reports']['fingerprint']);
        $this->assertTrue($map['content_translations']['foreign_key']);
    }

    public function testAColumnAddedAfterTheCacheWasWarmedIsSeen(): void
    {
        $conn = ConnectionManager::get('test');
        // Whatever the metadata cache knows about the probe, it learns it now.
        $conn->getSchemaCollection()->describe(self::PROBE);
        $conn->execute('ALTER TABLE ' . self::PROBE . ' ADD COLUMN later_col INT');

        $this->assertSame(
            ['id' => true, 'first_col' => true, 'later_col' => true],
            $this->columnMap()[self::PROBE],
        );
    }

    /** @return array<string, array<string, true>> */
    private function columnMap(): array
    {
        return (new ReflectionMethod(AuditAssociationsCommand::class, 'columnMap'))
            ->invoke(new AuditAssociationsCommand());
    }
}
