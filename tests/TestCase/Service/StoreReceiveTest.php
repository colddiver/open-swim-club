<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Model\Table\ClubExpenseTypesTable;
use App\Model\Table\StoreInventoryMovementReasonsTable;
use App\Service\StoreCostingService;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\Event\EventInterface;
use Cake\ORM\TableRegistry;
use RuntimeException;

/**
 * BUG-17: a delivery is received whole. The stock was moved line by line and the expense booked last,
 * so a failure in between left goods counted that nothing had paid for, and an order still waiting to
 * be received, which counted them again.
 */
class StoreReceiveTest extends AppTestCase
{
    private const ID = 98966;
    private const ORDER = '9cb66000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('club_expense_types', ['id' => self::ID, 'code' => 'merchandise']);
        $c->insert('store_inventory_movement_reasons', ['id' => self::ID, 'code' => 'restock_received']);
        // The real ones remember each code's id for the life of the process.
        $locator = TableRegistry::getTableLocator();
        $locator->set('ClubExpenseTypes', new class (['alias' => 'ClubExpenseTypes', 'connection' => $c]) extends ClubExpenseTypesTable {
            public function idForCode(string $code): ?int
            {
                return $this->find()->where(['ClubExpenseTypes.code' => $code])->first()?->id;
            }
        });
        $locator->set('StoreInventoryMovementReasons', new class ([
            'alias' => 'StoreInventoryMovementReasons', 'connection' => $c,
        ]) extends StoreInventoryMovementReasonsTable {
            public function idForCode(string $code): ?int
            {
                return $this->find()->where(['StoreInventoryMovementReasons.code' => $code])->first()?->id;
            }
        });
        $c->insert('store_products', ['id' => self::ID, 'base_price' => 5]);
        $c->insert('store_product_variants', ['id' => self::ID, 'store_product_id' => self::ID, 'quantity' => 1]);
        $c->insert('store_purchase_orders', ['id' => self::ORDER, 'ordered_on' => '2026-01-01']);
        $c->insert('store_purchase_order_items', [
            'id' => self::ID, 'store_purchase_order_id' => self::ORDER, 'store_product_variant_id' => self::ID,
            'quantity' => 4, 'unit_cost' => 2,
        ]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testAFailureHalfWayLeavesNothingReceived(): void
    {
        $expenses = TableRegistry::getTableLocator()->get('ClubExpenses');
        $refuse = function (EventInterface $event): void {
            throw new RuntimeException('no');
        };
        $expenses->getEventManager()->on('Model.beforeSave', $refuse);
        try {
            (new StoreCostingService())->receive($this->order());
            $this->fail('the expense cannot be booked');
        } catch (RuntimeException) {
            $this->assertSame(1, $this->onHand());
        } finally {
            $expenses->getEventManager()->off('Model.beforeSave', $refuse);
        }
    }

    /** A double click: two requests, each with the order as it was before either. */
    public function testADeliveryIsReceivedOnce(): void
    {
        [$first, $second] = [$this->order(), $this->order()];

        $this->assertTrue((new StoreCostingService())->receive($first));
        $this->assertFalse((new StoreCostingService())->receive($second));

        $this->assertSame(5, $this->onHand());
    }

    private function order(): object
    {
        return TableRegistry::getTableLocator()->get('StorePurchaseOrders')
            ->get(self::ORDER, contain: ['StorePurchaseOrderItems']);
    }

    private function onHand(): int
    {
        return (int)TableRegistry::getTableLocator()->get('StoreProductVariants')->get(self::ID)->get('quantity');
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->delete('store_inventory_movements', ['store_product_variant_id' => self::ID]);
        $c->delete('store_inventory_movement_reasons', ['id' => self::ID]);
        $c->delete('store_purchase_order_items', ['store_purchase_order_id' => self::ORDER]);
        $c->delete('store_purchase_orders', ['id' => self::ORDER]);
        $c->delete('club_expenses', ['model' => 'Store', 'foreign_key' => self::ORDER]);
        $c->delete('store_product_variants', ['id' => self::ID]);
        $c->delete('store_products', ['id' => self::ID]);
        $c->delete('club_expense_types', ['id' => self::ID]);
    }
}
