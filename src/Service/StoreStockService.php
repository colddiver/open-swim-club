<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Datasource\EntityInterface;
use Cake\Log\Log;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * What is on the shelf, what is spoken for, and what is left to sell.
 *
 * A variant's `quantity` is what the club physically holds. It goes up when a
 * restock arrives and down when goods are handed over -- not when an order is
 * placed, because between those two moments the club still has the item and
 * still owes it to somebody. That gap is what this reads:
 *
 *   reserved  = everything owed to a buyer -- regular orders that are not
 *               finished, cancelled or refunded, plus group order items the
 *               member has not received yet
 *   available = on hand - reserved, floored at zero
 *
 * Available is what the shop offers. Without it, a group order's goods land in
 * inventory looking sellable and get sold a second time to somebody browsing
 * the shop, leaving the member who ordered them empty-handed.
 */
class StoreStockService
{
    use LocatorAwareTrait;

    /**
     * Order statuses that still owe the buyer something.
     *
     * Deliberately the complement of finished/cancelled/refunded rather than a
     * list of its own, so a status added later reserves stock by default -- the
     * safe way to be wrong.
     */
    public const CLOSED_CODES = ['fulfilled', 'cancelled', 'refunded'];

    /**
     * How much of each variant is spoken for.
     *
     * @param list<int>|null $variantIds Limit to these variants, or all of them.
     * @return array<int, int> variant id => reserved quantity
     */
    public function reservedByVariant(?array $variantIds = null): array
    {
        $reserved = [];
        foreach ($this->claimsByVariant($variantIds) as $variantId => $claims) {
            $reserved[$variantId] = array_sum(array_column($claims, 'quantity'));
        }

        return $reserved;
    }

    /**
     * Who is waiting for what, so the club can see whose order it is holding.
     *
     * Each claim carries the buyer, the quantity, where it came from and -- the
     * part that decides whether it can be handed over -- whether it has been
     * paid for.
     *
     * @param list<int>|null $variantIds Limit to these variants, or all of them.
     * @return array<int, list<array<string, mixed>>> variant id => claims
     */
    public function claimsByVariant(?array $variantIds = null): array
    {
        $claims = [];
        foreach ([...$this->orderClaims($variantIds), ...$this->groupClaims($variantIds)] as $claim) {
            $claims[$claim['variant_id']][] = $claim;
        }

        foreach ($claims as &$list) {
            usort($list, fn($a, $b) => ($a['when']?->getTimestamp() ?? 0) <=> ($b['when']?->getTimestamp() ?? 0));
        }

        return $claims;
    }

    /**
     * On hand, reserved and available for one variant.
     *
     * @return array{on_hand: int, reserved: int, available: int}
     */
    public function stockFor(int $variantId, ?int $onHand = null): array
    {
        $onHand ??= (int)($this->fetchTable('StoreProductVariants')->find()
            ->select(['quantity'])
            ->where(['StoreProductVariants.id' => $variantId])
            ->first()?->quantity ?? 0);
        $reserved = (int)($this->reservedByVariant([$variantId])[$variantId] ?? 0);

        return [
            'on_hand'   => $onHand,
            'reserved'  => $reserved,
            'available' => max(0, $onHand - $reserved),
        ];
    }

    /**
     * How many of each variant the shop may still sell.
     *
     * @param array<int, int> $onHandByVariant variant id => quantity on hand
     * @return array<int, int> variant id => available quantity
     */
    public function availableByVariant(array $onHandByVariant): array
    {
        $reserved  = $this->reservedByVariant(array_map('intval', array_keys($onHandByVariant)));
        $available = [];
        foreach ($onHandByVariant as $variantId => $onHand) {
            $available[(int)$variantId] = max(0, (int)$onHand - (int)($reserved[(int)$variantId] ?? 0));
        }

        return $available;
    }

    /** How many of one variant the shop may still sell. */
    public function availableFor(int $variantId, ?int $onHand = null): int
    {
        return $this->stockFor($variantId, $onHand)['available'];
    }

    /**
     * Available quantities for a set of variant entities, keyed by variant id.
     *
     * @param iterable<EntityInterface> $variants
     * @return array<int, int>
     */
    public function availableForVariants(iterable $variants): array
    {
        $onHand = [];
        foreach ($variants as $variant) {
            $onHand[(int)$variant->id] = (int)($variant->quantity ?? 0);
        }

        return $this->availableByVariant($onHand);
    }

    /**
     * Take goods off the shelf because they were handed over.
     *
     * Called on fulfilment rather than at checkout: until the buyer has the item
     * the club still holds it, and the count should say so.
     *
     * @param array<int, int> $lines variant id => quantity
     */
    public function recordSale(array $lines, ?string $actorId = null): void
    {
        $this->move($lines, 'sale', -1, $actorId);
    }

    /** Put goods back on the shelf after a return or a cancelled hand-over. */
    public function returnToStock(array $lines, ?string $actorId = null): void
    {
        $this->move($lines, 'customer_return', 1, $actorId);
    }

    /**
     * What a store order still owes its buyer, by variant.
     *
     * @return array<int, int> variant id => quantity
     */
    public function linesForOrder(EntityInterface $order): array
    {
        $lines = [];
        foreach ($order->get('store_order_items') ?? [] as $item) {
            $variantId = (int)($item->store_product_variant_id ?? 0);
            $qty       = (int)$item->quantity_outstanding;
            if ($variantId > 0 && $qty > 0) {
                $lines[$variantId] = ($lines[$variantId] ?? 0) + $qty;
            }
        }

        return $lines;
    }

    /**
     * Hand a whole order over: count the lines received and move the stock.
     *
     * @return array<int, int> what left the shelf, by variant
     */
    public function handOver(EntityInterface $order, ?string $actorId = null): array
    {
        $items = $this->fetchTable('StoreOrderItems');
        $sold  = $this->linesForOrder($order);

        foreach ($order->get('store_order_items') ?? [] as $item) {
            $outstanding = (int)$item->quantity_outstanding;
            if ($outstanding > 0) {
                $item->set('quantity_received', (int)$item->quantity_received + $outstanding);
                $items->save($item);
            }
        }

        $this->recordSale($sold, $actorId);

        return $sold;
    }

    /**
     * Write off what an order still owes, without moving stock.
     *
     * Used when an order is cancelled or refunded before it was handed over:
     * the goods never left, so nothing goes back on the shelf -- the
     * reservation simply ends.
     */
    public function releaseOutstanding(EntityInterface $order): void
    {
        $items = $this->fetchTable('StoreOrderItems');

        foreach ($order->get('store_order_items') ?? [] as $item) {
            $outstanding = (int)$item->quantity_outstanding;
            if ($outstanding > 0) {
                $item->set('quantity_cancelled', (int)$item->quantity_cancelled + $outstanding);
                $items->save($item);
            }
        }
    }

    // ── Claims ───────────────────────────────────────────────────────────────

    /**
     * Claims from regular store orders that are still open.
     *
     * @return list<array<string, mixed>>
     */
    private function orderClaims(?array $variantIds): array
    {
        $statuses = $this->fetchTable('StoreOrderStatuses');
        $closed   = array_values(array_filter(array_map(
            fn(string $code) => $statuses->idForCode($code),
            self::CLOSED_CODES
        )));

        $where = [];
        if ($closed) {
            $where['StoreOrders.store_order_status_id NOT IN'] = $closed;
        }
        if ($variantIds !== null) {
            if (!$variantIds) {
                return [];
            }
            $where['StoreOrderItems.store_product_variant_id IN'] = $variantIds;
        }

        $items = $this->fetchTable('StoreOrderItems')->find()
            ->contain(['StoreOrders' => [
                'Users',
                'StoreOrderStatuses',
                'MeetSwimmerRegistrations' => ['MeetSwimmers' => ['Meets']],
            ]])
            ->where($where)
            ->all()
            ->toList();

        $orders = [];
        foreach ($items as $item) {
            if ($item->store_order) {
                $orders[(string)$item->store_order->id] = $item->store_order;
            }
        }
        $payment = $this->paymentStateForOrders($orders);

        $claims = [];
        foreach ($items as $item) {
            $order = $item->store_order;
            // Only what is still owed: the rest has been handed over or
            // cancelled, and is no longer the club's to hold.
            $outstanding = (int)$item->quantity_outstanding;
            if (!$order || $outstanding <= 0) {
                continue;
            }
            $registration = $order->meet_swimmer_registration;
            $swimmer      = $registration?->meet_swimmer;
            $state = $payment[(string)$order->id] ?? ['paid' => false, 'label' => __('Unpaid')];
            $claims[] = [
                'source'        => $registration ? 'meet' : 'order',
                'variant_id'    => (int)$item->store_product_variant_id,
                'quantity'      => $outstanding,
                'who'           => $this->personName($order->user ?? $swimmer),
                'when'          => $order->created,
                'reference'     => (string)$order->id,
                'item_id'       => null,
                'context'       => $swimmer?->meet?->name
                    ? (string)$swimmer->meet->name
                    : (string)__('Store order'),
                'status_label'  => (string)($order->store_order_status?->name ?? ''),
                'paid'          => $state['paid'],
                'payment_label' => $state['label'],
                'url'           => $swimmer?->meet_id
                    ? ['prefix' => 'Admin/Meet', 'controller' => 'Meets', 'action' => 'storeOrders', (int)$swimmer->meet_id]
                    : ['prefix' => 'Admin/Store', 'controller' => 'Orders', 'action' => 'view', (string)$order->id],
            ];
        }

        return $claims;
    }

    /**
     * Claims from group orders: ordered by a member, not yet in their hands.
     *
     * A group order reserves from the moment it is placed. The goods may not
     * have arrived yet, in which case available simply floors at zero -- which
     * is the answer that keeps the shop from selling somebody else's shirt off
     * the same shelf when it does arrive.
     *
     * @return list<array<string, mixed>>
     */
    private function groupClaims(?array $variantIds): array
    {
        $statuses = $this->fetchTable('StoreOrderStatuses');
        $closed   = array_values(array_filter(array_map(
            fn(string $code) => $statuses->idForCode($code),
            ['cancelled', 'refunded']
        )));

        $where = [
            'StoreGroupOrderUserItems.status'      => 'active',
            'StoreGroupOrderUserItems.is_received' => false,
        ];
        if ($closed) {
            $where['StoreGroupOrders.store_order_status_id NOT IN'] = $closed;
        }
        if ($variantIds !== null) {
            if (!$variantIds) {
                return [];
            }
            $where['StoreGroupOrderUserItems.store_product_variant_id IN'] = $variantIds;
        }

        $items = $this->fetchTable('StoreGroupOrderUserItems')->find()
            ->contain([
                'Users',
                'MeetSwimmerRegistrations' => ['MeetSwimmers'],
                'StoreGroupOrders' => ['Meets', 'Seasons'],
            ])
            ->where($where)
            ->all()
            ->toList();

        $claims = [];
        foreach ($items as $item) {
            if ((int)$item->quantity <= 0) {
                continue;
            }
            $swimmer = $item->meet_swimmer_registration?->meet_swimmer;
            $claims[] = [
                'source'        => 'group',
                'variant_id'    => (int)$item->store_product_variant_id,
                'quantity'      => (int)$item->quantity,
                'who'           => $swimmer ? $this->personName($swimmer) : $this->personName($item->user),
                'when'          => $item->created,
                'reference'     => (string)$item->store_group_order_id,
                'item_id'       => (int)$item->id,
                'context'       => $item->store_group_order?->meet?->name
                    ?? $item->store_group_order?->season?->name
                    ?? (string)__('Group order'),
                'status_label'  => (string)__('Group order'),
                'paid'          => (bool)$item->is_paid,
                'payment_label' => $item->is_paid ? (string)__('Paid') : (string)__('Unpaid'),
                'url'           => ['prefix' => 'Admin/Store', 'controller' => 'GroupOrders', 'action' => 'view',
                                    (string)$item->store_group_order_id],
            ];
        }

        return $claims;
    }

    /**
     * Whether each order has been paid for, and how to say so.
     *
     * Three ways an order can be paid: money recorded against the order itself,
     * money recorded against the registration it was ordered with -- swag chosen
     * during sign-up is charged with the membership, not separately -- or an
     * operator having moved it to a paid status by hand.
     *
     * @param array<string, EntityInterface> $orders keyed by id
     * @return array<string, array{paid: bool, label: string}>
     */
    public function paymentStateForOrders(array $orders): array
    {
        if (!$orders) {
            return [];
        }

        $direct      = $this->netPaidByOrder(array_map('strval', array_keys($orders)));
        $memberships = $this->membershipBalances($orders);

        $state = [];
        foreach ($orders as $id => $order) {
            $id    = (string)$id;
            $total = round((float)($order->total ?? 0), 2);
            $paid  = round($direct[$id] ?? 0.0, 2);

            if ($total > 0 && $paid >= $total) {
                $state[$id] = ['paid' => true, 'label' => (string)__('Paid')];
                continue;
            }
            if ($paid > 0) {
                $state[$id] = ['paid' => false, 'label' => (string)__('Partly paid')];
                continue;
            }

            $registration = $order->meet_swimmer_registration;
            if ($registration) {
                $entryPaid = in_array($registration->payment_status, ['paid', 'not_required'], true);
                $state[$id] = $entryPaid
                    ? ['paid' => true,  'label' => (string)__('Paid with the entry')]
                    : ['paid' => false, 'label' => (string)__('Entry unpaid')];
                continue;
            }

            $membershipId = (string)($order->season_membership_id ?? '');
            if ($membershipId !== '' && array_key_exists($membershipId, $memberships)) {
                $state[$id] = $memberships[$membershipId] <= 0
                    ? ['paid' => true,  'label' => (string)__('Paid with registration')]
                    : ['paid' => false, 'label' => (string)__('Registration unpaid')];
                continue;
            }

            $code = $order->store_order_status?->code;
            $state[$id] = in_array($code, ['paid', 'ready'], true)
                ? ['paid' => true,  'label' => (string)__('Paid')]
                : ['paid' => false, 'label' => (string)__('Unpaid')];
        }

        return $state;
    }

    /**
     * Money settled against each order, refunds taken off.
     *
     * @param list<string> $orderIds
     * @return array<string, float>
     */
    private function netPaidByOrder(array $orderIds): array
    {
        /** @var \App\Model\Table\PaymentItemsTable $items */
        $items = $this->fetchTable('PaymentItems');

        return $items->netPaidFor('StoreOrders', $orderIds);
    }

    /**
     * What each membership behind these orders still owes.
     *
     * @param array<string, EntityInterface> $orders
     * @return array<string, float> membership id => outstanding balance
     */
    private function membershipBalances(array $orders): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            fn($order) => (string)($order->season_membership_id ?? ''),
            $orders
        ))));
        if (!$ids) {
            return [];
        }

        $memberships = $this->fetchTable('SeasonMemberships');
        $rows = $memberships->find()
            ->select(['id', 'total_cost'])
            ->where(['SeasonMemberships.id IN' => $ids])
            ->all();
        $paid = $memberships->amountPaidForMany($ids);

        $balances = [];
        foreach ($rows as $row) {
            $balances[(string)$row->id] = round((float)($row->total_cost ?? 0) - (float)($paid[(string)$row->id] ?? 0), 2);
        }

        return $balances;
    }

    // ── Movements ────────────────────────────────────────────────────────────

    /**
     * Move stock and say why, one movement row per variant.
     *
     * A count that will not move is a discrepancy to reconcile, not a reason to
     * fail whatever the caller was doing -- the goods have changed hands either
     * way -- so failures are logged and the rest of the lines still run.
     *
     * @param array<int, int> $lines variant id => quantity (always positive)
     */
    private function move(array $lines, string $reasonCode, int $sign, ?string $actorId): void
    {
        $lines = array_filter($lines, fn($qty) => (int)$qty > 0);
        if (!$lines) {
            return;
        }

        $movements = $this->fetchTable('StoreInventoryMovements');
        $variants  = $this->fetchTable('StoreProductVariants');
        $reasonId  = $this->fetchTable('StoreInventoryMovementReasons')->idForCode($reasonCode);

        foreach ($lines as $variantId => $qty) {
            $qty = (int)$qty;
            try {
                $movements->saveOrFail($movements->newEntity([
                    'store_product_variant_id'           => (int)$variantId,
                    'change_amount'                      => $sign * $qty,
                    'store_inventory_movement_reason_id' => $reasonId,
                ]));

                $variant = $variants->get($variantId);
                $variant->set('quantity', max(0, (int)$variant->quantity + $sign * $qty));
                if ($actorId !== null) {
                    $variant->set('modified_by', $actorId, ['guard' => false]);
                }
                $variants->saveOrFail($variant);
            } catch (\Throwable $e) {
                Log::error(sprintf(
                    '[Store] stock did not move for variant %d (%s %d): %s',
                    (int)$variantId,
                    $reasonCode,
                    $sign * $qty,
                    $e->getMessage()
                ));
            }
        }
    }

    /** A person's name for a list, however the record happens to hold it. */
    private function personName(?EntityInterface $person): string
    {
        if (!$person) {
            return (string)__('Unknown');
        }

        $name = trim(sprintf('%s %s', $person->get('first_name') ?? '', $person->get('last_name') ?? ''));

        return $name !== '' ? $name : (string)($person->get('email') ?? __('Unknown'));
    }
}
