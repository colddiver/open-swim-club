<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use App\Model\Entity\StoreProduct;
use App\Model\Entity\StoreProductVariant;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Money is kept to the cent (BUG-20). Five columns were single-precision, which holds about seven
 * digits: 123456.78 came back as 123457, and adding many small ones up drifted.
 */
class MoneyColumnsTest extends AppTestCase
{
    /** @return array<string, array{string, string}> */
    public static function columns(): array
    {
        return [
            'what was paid' => ['payments', 'amount'],
            'what the processor kept' => ['payments', 'fee'],
            'a product' => ['store_products', 'base_price'],
            'an asset' => ['club_assets', 'unit_purchase_price'],
            'an event' => ['club_events', 'cost'],
        ];
    }

    #[DataProvider('columns')]
    public function testEveryCentIsKept(string $table, string $column): void
    {
        $type = ConnectionManager::get('test')->getSchemaCollection()->describe($table)->getColumn($column);

        $this->assertSame(['decimal', 10, 2], [$type['type'], $type['length'], $type['precision']]);
    }

    public function testNoMoneyIsKeptInAFloat(): void
    {
        $schema = ConnectionManager::get('test')->getSchemaCollection();
        $floats = [];
        foreach ($schema->listTablesWithoutViews() as $table) {
            $described = $schema->describe($table);
            foreach ($described->columns() as $column) {
                if ($described->getColumnType($column) === 'float') {
                    $floats[] = $table . '.' . $column;
                }
            }
        }

        $this->assertSame([], $floats);
    }

    /** A decimal is read as text, and "0.00" is not an empty one. */
    public function testAPriceOfNothingIsStillNothing(): void
    {
        $price = fn(?string $own, string $base): ?float => (new StoreProductVariant([
            'price' => $own, 'store_product' => new StoreProduct(['base_price' => $base]),
        ]))->get('effective_price');

        $this->assertNull($price(null, '0.00'), 'the product has no price');
        $this->assertSame(0.0, $price('0.00', '20.00'), 'this one is free');
        $this->assertSame(20.0, $price(null, '20.00'));
    }

    public function testALargePriceComesBackAsItWasTyped(): void
    {
        $products = TableRegistry::getTableLocator()->get('StoreProducts');
        $product = $products->newEmptyEntity()->patch(['base_price' => 123456.78], ['guard' => false]);
        $products->saveOrFail($product, ['checkRules' => false]);
        try {
            $this->assertSame(123456.78, (float)$products->get($product->get('id'))->base_price);
        } finally {
            $products->deleteAll(['id' => $product->get('id')]);
        }
    }
}
