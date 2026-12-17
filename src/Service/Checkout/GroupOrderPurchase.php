<?php
declare(strict_types=1);

namespace App\Service\Checkout;

use App\Service\PaymentLedgerService;

/**
 * Somebody's part of a group order, which is the checkout's foreign key. Payload: `group` lines.
 */
final class GroupOrderPurchase extends Purchase
{
    public const KIND = 'group_order';

    /**
     * @inheritDoc
     */
    public function metadata(): array
    {
        return [
            'kind' => 'group_order',
            'store_group_order_id' => (string)$this->checkout->foreign_key,
            'user_id' => (string)$this->checkout->user_id,
        ];
    }

    public function due(object $intent): float
    {
        return StoreLines::total($this->lines('group'));
    }

    /**
     * @inheritDoc
     */
    public function deliver(array $payment): string
    {
        $groupOrderId = (string)$this->checkout->foreign_key;
        $items = $this->fetchTable('StoreGroupOrderUserItems');
        foreach ($this->lines('group') as $line) {
            $items->saveOrFail($items->newEntity([
                'store_group_order_id' => $groupOrderId,
                'user_id' => $this->checkout->user_id,
                'store_product_variant_id' => $line['variant_id'],
                'quantity' => $line['qty'],
                'unit_price' => $line['unit_price'],
                'is_paid' => true,
                'status' => 'active',
            ]));
        }
        (new PaymentLedgerService())->record($payment + [
            'userId' => $this->checkout->user_id,
            'items' => [[
                'model' => 'StoreGroupOrders',
                'foreign_key' => $groupOrderId,
                'amount' => $payment['amount'],
            ]],
        ]);

        return $groupOrderId;
    }

    public function announce(): void
    {
        StorePurchase::thank(
            'group_order.purchased',
            $this->fetchTable('StoreGroupOrders')->get($this->checkout->foreign_key),
            $this->buyer(),
            $this->lines('group'),
        );
    }
}
