<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Model\Table\StoreInventoryMovementReasonsTable;
use App\Service\StoreStockService;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\Event\EventInterface;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use RuntimeException;

/**
 * BUG-90: the count on the shelf and the history that explains it are one thing, written together.
 */
class StockMovementsTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ID = 98976;
    private const ADMIN = '9cb76000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->insert('store_inventory_movement_reasons', ['id' => self::ID, 'code' => 'sale']);
        $c->insert('store_inventory_movement_reasons', ['id' => self::ID + 1, 'code' => 'correction']);
        // The real one remembers each code's id for the life of the process.
        TableRegistry::getTableLocator()->set('StoreInventoryMovementReasons', new class ([
            'alias' => 'StoreInventoryMovementReasons', 'table' => 'store_inventory_movement_reasons', 'connection' => $c,
        ]) extends StoreInventoryMovementReasonsTable {
            public function idForCode(string $code): ?int
            {
                return $this->find()->where(['StoreInventoryMovementReasons.code' => $code])->first()?->id;
            }
        });
        $c->insert('store_products', ['id' => self::ID, 'base_price' => 5]);
        $c->insert('store_product_variants', ['id' => self::ID, 'store_product_id' => self::ID, 'quantity' => 3]);
        $c->insert('users', [
            'id' => self::ADMIN, 'username' => 'stock-admin', 'email' => 'stock-admin@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Addie', 'last_name' => 'Stock',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testAMovementThatDidNotHappenIsNotInTheHistory(): void
    {
        $variants = TableRegistry::getTableLocator()->get('StoreProductVariants');
        $refuse = function (EventInterface $event): void {
            throw new RuntimeException('no');
        };
        $variants->getEventManager()->on('Model.beforeSave', $refuse);
        try {
            (new StoreStockService())->recordSale([self::ID => 2]);
        } finally {
            $variants->getEventManager()->off('Model.beforeSave', $refuse);
        }

        $this->assertSame(3, $this->onShelf());
        $this->assertSame([], $this->history());
    }

    /** More left than were counted: the shelf says none, and the history adds up to that. */
    public function testTheHistoryAddsUpToTheCount(): void
    {
        (new StoreStockService())->recordSale([self::ID => 5]);

        $this->assertSame(0, $this->onShelf());
        $this->assertSame([-3], $this->history());
    }

    #[WithoutErrorHandler]
    public function testSoDoesAnAdjustment(): void
    {
        $this->signIn();
        $this->post('/admin/store/inventory-movements/adjust/' . self::ID, [
            'reason_id' => self::ID, 'adjustments' => [self::ID => -5],
        ]);

        $this->assertSame(0, $this->onShelf());
        $this->assertSame([-3], $this->history());
    }

    /** Opened, then one was sold, then saved to change the price: the sale stands. */
    #[WithoutErrorHandler]
    public function testSavingAVariantDoesNotUndoASale(): void
    {
        $this->signIn();
        ConnectionManager::get('test')->update('store_product_variants', ['quantity' => 2], ['id' => self::ID]);

        $this->post('/admin/store/product-variants/edit/' . self::ID, [
            'store_product_id' => self::ID, 'size' => 'M', 'price' => '9.00', 'quantity' => 3, 'quantity_shown' => 3,
        ]);

        $this->assertSame(2, $this->onShelf());
    }

    /** Counted again, and it was one more than the screen said. */
    #[WithoutErrorHandler]
    public function testACorrectedCountIsAppliedToWhatIsThere(): void
    {
        $this->signIn();
        ConnectionManager::get('test')->update('store_product_variants', ['quantity' => 2], ['id' => self::ID]);

        $this->post('/admin/store/product-variants/edit/' . self::ID, [
            'store_product_id' => self::ID, 'size' => 'M', 'price' => '9.00', 'quantity' => 4, 'quantity_shown' => 3,
        ]);

        $this->assertSame(3, $this->onShelf());
        $this->assertSame([1], $this->history());
    }

    private function signIn(): void
    {
        $this->enableCsrfToken();
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    private function onShelf(): int
    {
        return (int)TableRegistry::getTableLocator()->get('StoreProductVariants')->get(self::ID)->quantity;
    }

    /** @return list<int> */
    private function history(): array
    {
        return TableRegistry::getTableLocator()->get('StoreInventoryMovements')->find()
            ->where(['store_product_variant_id' => self::ID])->orderBy(['id'])->all()
            ->map(fn($m): int => (int)$m->change_amount)->toList();
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->delete('store_inventory_movements', ['store_product_variant_id' => self::ID]);
        $c->delete('store_product_variants', ['id' => self::ID]);
        $c->delete('store_products', ['id' => self::ID]);
        $c->delete('store_inventory_movement_reasons', ['id IN' => [self::ID, self::ID + 1]]);
        $c->delete('users', ['id' => self::ADMIN]);
        $c->delete('site_settings', ['setting_key' => 'locales']);
    }
}
