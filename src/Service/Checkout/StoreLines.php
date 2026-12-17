<?php
declare(strict_types=1);

namespace App\Service\Checkout;

use App\Service\WizardStore;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Merchandise as priced lines, and the store orders made of them.
 *
 * A line keeps the price it was agreed at. Everything that charges, records or refunds reads it from
 * the line, so the amounts cannot disagree when a price changes in between.
 */
final class StoreLines
{
    use LocatorAwareTrait;

    /**
     * A wizard's selection, at today's prices.
     *
     * @param array<mixed> $selection [product id => [variant id => quantity]], or the older [product id => variant id]
     * @return list<array{variant_id: int, qty: int, unit_price: float, line_total: float, name: string, size: ?string}>
     */
    public function priced(array $selection): array
    {
        $chosen = WizardStore::flatten($selection);
        if ($chosen === []) {
            return [];
        }
        $variants = $this->fetchTable('StoreProductVariants')->find()
            ->contain(['StoreProducts'])
            ->where(['StoreProductVariants.id IN' => array_keys($chosen)])
            ->all()
            ->indexBy('id')
            ->toArray();

        $lines = [];
        foreach ($chosen as $variantId => $quantity) {
            $variant = $variants[$variantId] ?? null;
            if ($variant === null) {
                continue;
            }
            $price = (float)($variant->get('effective_price') ?? 0);
            $lines[] = [
                'variant_id' => $variantId,
                'qty' => $quantity,
                'unit_price' => $price,
                'line_total' => $price * $quantity,
                'name' => (string)($variant->get('store_product')->name ?? __('Store item')),
                'size' => $variant->get('variant_name'),
            ];
        }

        return $lines;
    }

    /**
     * @param array<array{qty: int, unit_price: float}> $lines
     */
    public static function total(array $lines): float
    {
        return round(array_sum(array_map(fn(array $l): float => (float)$l['unit_price'] * (int)$l['qty'], $lines)), 2);
    }

    /**
     * Place a store order.
     *
     * Stock does not move here. The club still has the goods until it hands them over, and the order
     * reserves them in the meantime: see StoreStockService.
     *
     * @param array<string, mixed> $owner Its season, its user, and the registration it was bought with.
     * @param list<array{variant_id: int, qty: int, unit_price: float}> $lines
     */
    public function order(array $owner, array $lines, string $status, ?string $actorId): EntityInterface
    {
        $orders = $this->fetchTable('StoreOrders');
        $items = $this->fetchTable('StoreOrderItems');
        $by = fn(EntityInterface $entity): EntityInterface => $entity->patch(
            ['created_by' => $actorId, 'modified_by' => $actorId],
            ['guard' => false],
        );
        $order = $by($orders->newEntity($owner + [
            'store_order_status_id' => $this->fetchTable('StoreOrderStatuses')->idForCode($status),
            'total' => self::total($lines),
        ]));
        $orders->saveOrFail($order);
        foreach ($lines as $line) {
            $items->saveOrFail($by($items->newEntity([
                'store_order_id' => $order->get('id'),
                'store_product_variant_id' => $line['variant_id'],
                'quantity' => $line['qty'],
                'unit_price' => $line['unit_price'],
            ])));
        }

        return $order;
    }

    /**
     * Place the order of a registration, in place of any it had: going through the wizard again, or
     * paying by card after saying it would be a cheque, changes the order rather than adding one.
     *
     * @param array<string, string> $registration The column naming it, and its id.
     * @param array<string, mixed> $owner
     * @param list<array{variant_id: int, qty: int, unit_price: float}> $lines None, and it has no order.
     */
    public function orderOf(
        array $registration,
        array $owner,
        array $lines,
        string $status,
        ?string $actorId,
    ): ?EntityInterface {
        $orders = $this->fetchTable('StoreOrders');
        foreach ($orders->find()->where($registration)->all() as $prior) {
            // Change History has the order being deleted.
            $this->fetchTable('StoreOrderItems')->deleteAll(['store_order_id' => $prior->get('id')]);
            $orders->deleteOrFail($prior);
        }

        return $lines === [] ? null : $this->order($registration + $owner, $lines, $status, $actorId);
    }
}
