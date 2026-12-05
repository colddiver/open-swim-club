<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use App\Command\SmokeTestCommand;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use ReflectionMethod;

/**
 * The two places the smoke test reads the database for itself rather than through a request.
 *
 * `rowCounts()` is how it proves a pass of GETs wrote nothing: a physical count of every base
 * table before and after, join tables included. `idsFor()` finds real ids for detail pages, and
 * must not ask a table that does not exist -- a guessed alias like `Products` resolves to a
 * generic Table over a `products` table there is none of.
 */
class SmokeTestCommandTablesTest extends AppTestCase
{
    private const PRODUCTS = [99951, 99952];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        foreach (self::PRODUCTS as $id) {
            ConnectionManager::get('test')->insert('store_products', ['id' => $id, 'base_price' => 1]);
        }
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testRowCountsCountEveryBaseTablePhysically(): void
    {
        $conn = ConnectionManager::get('test');
        $counts = $this->call('rowCounts', $conn);

        $expected = array_column(
            $conn->execute(
                "SELECT table_name t FROM information_schema.tables
                  WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'",
            )->fetchAll('assoc'),
            't',
        );
        sort($expected);
        $tables = array_keys($counts);
        sort($tables);
        $this->assertSame($expected, $tables, 'every base table, and nothing else');

        foreach (['store_products', 'content_translations', 'store_product_entitlements'] as $table) {
            $this->assertSame(
                (int)$conn->execute("SELECT COUNT(*) c FROM `{$table}`")->fetch('assoc')['c'],
                $counts[$table],
                $table,
            );
        }
        $this->assertGreaterThanOrEqual(2, $counts['store_products']);
    }

    public function testIdsComeFromTheFirstAliasWhoseTableExists(): void
    {
        // `Products` has no table; `StoreProducts` is the next guess, and has rows.
        $ids = $this->call('idsFor', 'Products');

        $this->assertNotSame(['1'], $ids);
        $this->assertLessThanOrEqual(3, count($ids));
        $this->assertContainsOnlyString($ids);
    }

    public function testNoTableAtAllFallsBackToOne(): void
    {
        $this->assertSame(['1'], $this->call('idsFor', 'NoSuchThingsAnywhere'));
    }

    private function call(string $method, mixed ...$args): mixed
    {
        $reflection = new ReflectionMethod(SmokeTestCommand::class, $method);

        return $reflection->invoke(new SmokeTestCommand(), ...$args);
    }

    private function wipe(): void
    {
        ConnectionManager::get('test')->execute(
            'DELETE FROM store_products WHERE id IN (' . implode(',', self::PRODUCTS) . ')',
        );
    }
}
