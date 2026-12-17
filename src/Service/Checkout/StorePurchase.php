<?php
declare(strict_types=1);

namespace App\Service\Checkout;

use App\Service\Email\EmailDispatcher;
use App\Service\Email\EmailTokenBuilder;
use App\Service\PaymentLedgerService;
use Cake\Datasource\EntityInterface;
use Cake\I18n\Number;
use Cake\Log\Log;
use Throwable;

/**
 * A cart from the store. Payload: `season_id`, and the cart as `regular` lines.
 */
final class StorePurchase extends Purchase
{
    public const KIND = 'store';

    private ?EntityInterface $order = null;

    /**
     * @inheritDoc
     */
    public function metadata(): array
    {
        return ['kind' => 'store_order', 'user_id' => (string)$this->checkout->user_id];
    }

    public function due(object $intent): float
    {
        return StoreLines::total($this->lines('regular'));
    }

    /**
     * @inheritDoc
     */
    public function deliver(array $payment): string
    {
        $userId = $this->checkout->user_id;
        $this->order = (new StoreLines())->order(
            ['season_id' => $this->checkout->payload['season_id'], 'user_id' => $userId],
            $this->lines('regular'),
            'paid',
            $userId,
        );
        $id = (string)$this->order->get('id');
        (new PaymentLedgerService())->record($payment + [
            'userId' => $userId,
            'items' => [['model' => 'StoreOrders', 'foreign_key' => $id, 'amount' => $payment['amount']]],
        ]);

        return $id;
    }

    public function announce(): void
    {
        if ($this->order !== null) {
            self::thank('store_order.purchased', $this->order, $this->buyer(), $this->lines('regular'));
        }
    }

    /**
     * @param list<array{variant_id: int, qty: int, unit_price: float, name?: string, size?: ?string}> $lines
     */
    public static function thank(string $event, EntityInterface $subject, ?EntityInterface $buyer, array $lines): void
    {
        if ($buyer === null) {
            return;
        }
        $items = array_map(fn(array $line): array => [
            'product' => $line['name'] ?? '—',
            'variant' => (string)($line['size'] ?? ''),
            'qty' => $line['qty'],
            'variant_id' => $line['variant_id'],
        ], $lines);
        try {
            (new EmailDispatcher())->dispatch($event, $subject, [
                'subject' => [
                    'email' => $buyer->get('email'),
                    'name' => (string)$buyer->get('first_name'),
                    'locale' => $buyer->get('preferred_language'),
                ],
                'tokens' => fn(): array => [
                    'user.first_name' => (string)$buyer->get('first_name'),
                    'order.items' => EmailTokenBuilder::itemsHtml($items),
                    'order.total' => Number::currency(StoreLines::total($lines)),
                ],
            ]);
        } catch (Throwable $e) {
            Log::error('[Store] purchase email dispatch failed: ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}
