<?php
declare(strict_types=1);

namespace App\Test\TestCase\Model\Table;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * `StoreProductsTable::findPurchasable()`: what the storefront offers whom.
 *
 * Active, not discontinued, something in stock, and -- when the product is restricted -- the
 * shopper in at least one of its audiences.
 */
class StoreProductsPurchasableTest extends AppTestCase
{
    private const OPEN = 99941;
    private const SOLD_OUT = 99942;
    private const INACTIVE = 99943;
    private const DISCONTINUED = 99944;
    private const COACHES = 99945;
    private const COACHES_OR_EXECUTIVE = 99946;

    private const ALL = [
        self::OPEN, self::SOLD_OUT, self::INACTIVE, self::DISCONTINUED, self::COACHES, self::COACHES_OR_EXECUTIVE,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        $products = [
            // id, is_active, is_discontinued, in-stock quantities, audiences
            [self::OPEN, 1, 0, [0, 3], []],
            [self::SOLD_OUT, 1, 0, [0, 0], []],
            [self::INACTIVE, 0, 0, [5], []],
            [self::DISCONTINUED, 1, 1, [5], []],
            [self::COACHES, 1, 0, [2], ['coach']],
            [self::COACHES_OR_EXECUTIVE, 1, 0, [2], ['coach', 'executive']],
        ];
        $variant = self::OPEN * 10;
        foreach ($products as [$id, $active, $discontinued, $quantities, $audiences]) {
            $conn->insert('store_products', [
                'id' => $id, 'base_price' => 10, 'is_active' => $active, 'is_discontinued' => $discontinued,
            ]);
            foreach ($quantities as $quantity) {
                $conn->insert('store_product_variants', [
                    'id' => $variant++, 'store_product_id' => $id, 'size' => 'M', 'quantity' => $quantity,
                ]);
            }
            foreach ($audiences as $audience) {
                $conn->insert('store_product_entitlements', ['store_product_id' => $id, 'audience' => $audience]);
            }
        }
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /**
     * @return array<string, array{list<string>, list<int>}>
     */
    public static function shoppers(): array
    {
        return [
            'nobody in particular' => [[], [self::OPEN]],
            'a member' => [['member'], [self::OPEN]],
            'a coach' => [['coach'], [self::OPEN, self::COACHES, self::COACHES_OR_EXECUTIVE]],
            'an executive' => [['executive'], [self::OPEN, self::COACHES_OR_EXECUTIVE]],
            'a member who coaches' => [['member', 'coach'], [self::OPEN, self::COACHES, self::COACHES_OR_EXECUTIVE]],
            // Not an audience: dropped before the query, never spliced into it.
            'an invented audience' => [["coach') OR ('1'='1"], [self::OPEN]],
        ];
    }

    /**
     * @param list<string> $audiences
     * @param list<int> $expected
     */
    #[DataProvider('shoppers')]
    public function testWhatIsOffered(array $audiences, array $expected): void
    {
        $ids = TableRegistry::getTableLocator()->get('StoreProducts')
            ->find('purchasable', audiences: $audiences)
            ->where(['StoreProducts.id IN' => self::ALL])
            ->all()
            ->extract('id')
            ->map(fn($id) => (int)$id)
            ->toList();
        sort($ids);

        $this->assertSame($expected, $ids);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $in = implode(',', self::ALL);
        $conn->execute("DELETE FROM store_product_entitlements WHERE store_product_id IN ({$in})");
        $conn->execute("DELETE FROM store_product_variants WHERE store_product_id IN ({$in})");
        $conn->execute("DELETE FROM store_products WHERE id IN ({$in})");
    }
}
