<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\StoreOrderItem;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use Throwable;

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
 *               member has not received yet, and, for a few minutes, what
 *               somebody is paying for right now (see CardCheckouts)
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
     * @var list<string>
     */
    private array $buyer;

    /**
     * @param string|null ...$buyer Who is asking, by their account and their registration: what they
     *     are paying for themselves is not kept from them.
     */
    public function __construct(?string ...$buyer)
    {
        $this->buyer = array_values(array_filter($buyer));
    }

    /**
     * How much of each variant is spoken for.
     *
     * @param list<int>|null $variantIds Limit to these variants, or all of them.
     * @return array<int, int> variant id => reserved quantity
     */
    public function reservedByVariant(?array $variantIds = null): array
    {
        $reserved = [];
        $items = [
            ...($this->openOrderItems($variantIds)?->all()->toList() ?? []),
            ...($this->openGroupItems($variantIds)?->all()->toList() ?? []),
        ];
        foreach ($items as $item) {
            // An order's line is owed what is left of it; a group order's, all of it.
            $quantity = (int)$item->get($item instanceof StoreOrderItem ? 'quantity_outstanding' : 'quantity');
            if ($quantity > 0) {
                $variantId = (int)$item->get('store_product_variant_id');
                $reserved[$variantId] = ($reserved[$variantId] ?? 0) + $quantity;
            }
        }
        foreach ($this->beingPaidFor($variantIds) as $variantId => $quantity) {
            $reserved[$variantId] = ($reserved[$variantId] ?? 0) + $quantity;
        }

        return $reserved;
    }

    /**
     * What others are paying for right now.
     *
     * @param list<int>|null $variantIds
     * @return array<int, int> variant id => quantity
     */
    private function beingPaidFor(?array $variantIds): array
    {
        $held = [];
        $checkouts = $this->fetchTable('CardCheckouts')->find()
            ->where(['held_until >' => DateTime::now(), 'settled_at IS' => null])
            ->all();
        foreach ($checkouts as $checkout) {
            if (array_intersect([$checkout->get('user_id'), $checkout->get('foreign_key')], $this->buyer) !== []) {
                continue;
            }
            foreach ($checkout->get('payload')['regular'] ?? [] as $line) {
                $variantId = (int)$line['variant_id'];
                if ($variantIds === null || in_array($variantId, $variantIds, true)) {
                    $held[$variantId] = ($held[$variantId] ?? 0) + (int)$line['qty'];
                }
            }
        }

        return $held;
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
     * Put back on the shelf what an order's buyer had received, each piece once.
     *
     * An order can be refunded in parts, and cancelled after that, with its goods coming back at
     * any of them. What has come back is counted on the line.
     */
    public function takeBack(EntityInterface $order, ?string $actorId = null): void
    {
        $items = $this->fetchTable('StoreOrderItems');
        $back = [];
        foreach ($order->get('store_order_items') ?? [] as $item) {
            $quantity = (int)$item->quantity_received - (int)$item->quantity_returned;
            if ($quantity <= 0) {
                continue;
            }
            $item->set('quantity_returned', (int)$item->quantity_received);
            $items->saveOrFail($item);
            $variantId = (int)$item->store_product_variant_id;
            $back[$variantId] = ($back[$variantId] ?? 0) + $quantity;
        }

        $this->returnToStock($back, $actorId);
    }

    /** A member has picked up their group order item: it is theirs, and off the shelf. */
    public function handOverGroupItem(EntityInterface $item, ?string $actorId = null): bool
    {
        return $this->markGroupItem($item, true, $actorId);
    }

    /** It was marked picked up by mistake, or brought back. */
    public function takeBackGroupItem(EntityInterface $item, ?string $actorId = null): bool
    {
        return $this->markGroupItem($item, false, $actorId);
    }

    private function markGroupItem(EntityInterface $item, bool $received, ?string $actorId): bool
    {
        if ((bool)$item->get('is_received') === $received) {
            return true;
        }
        $item->set('is_received', $received);
        $item->set('received_at', $received ? DateTime::now() : null);
        if (!$this->fetchTable('StoreGroupOrderUserItems')->save($item)) {
            Log::error(sprintf(
                '[Store] Group order item %s could not be marked as %s: %s',
                $item->get('id'),
                $received ? 'picked up' : 'not picked up',
                json_encode($item->getErrors()),
            ));

            return false;
        }
        $lines = [(int)$item->get('store_product_variant_id') => (int)$item->get('quantity')];
        $received ? $this->recordSale($lines, $actorId) : $this->returnToStock($lines, $actorId);

        return true;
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
        $items = $this->openOrderItems($variantIds)
            ?->contain(['StoreOrders' => [
                'Users',
                'StoreOrderStatuses',
                'MeetSwimmerRegistrations' => ['MeetSwimmers' => ['Meets']],
            ]])
            ->all()
            ->toList() ?? [];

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
        $items = $this->openGroupItems($variantIds)
            ?->contain([
                'Users',
                'MeetSwimmerRegistrations' => ['MeetSwimmers'],
                'StoreGroupOrders' => ['Meets', 'Seasons'],
            ])
            ->all()
            ->toList() ?? [];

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
     * The lines of store orders that are still open, or null when asked about no variant at all.
     *
     * @param list<int>|null $variantIds
     * @return \Cake\ORM\Query\SelectQuery<\App\Model\Entity\StoreOrderItem>|null
     */
    private function openOrderItems(?array $variantIds): ?SelectQuery
    {
        return $this->ofVariants(
            $this->fetchTable('StoreOrderItems')->find()->contain(['StoreOrders']),
            $variantIds,
            self::CLOSED_CODES,
            'StoreOrders',
        );
    }

    /**
     * The same for group orders: ordered, and not yet picked up.
     *
     * @param list<int>|null $variantIds
     * @return \Cake\ORM\Query\SelectQuery<\App\Model\Entity\StoreGroupOrderUserItem>|null
     */
    private function openGroupItems(?array $variantIds): ?SelectQuery
    {
        return $this->ofVariants(
            $this->fetchTable('StoreGroupOrderUserItems')->find()->contain(['StoreGroupOrders'])->where([
                'StoreGroupOrderUserItems.status' => 'active',
                'StoreGroupOrderUserItems.is_received' => false,
            ]),
            $variantIds,
            ['cancelled', 'refunded'],
            'StoreGroupOrders',
        );
    }

    /**
     * @param list<int>|null $variantIds
     * @param list<string> $closedCodes
     */
    private function ofVariants(
        SelectQuery $items,
        ?array $variantIds,
        array $closedCodes,
        string $orders,
    ): ?SelectQuery {
        if ($variantIds === []) {
            return null;
        }
        $statuses = $this->fetchTable('StoreOrderStatuses');
        $closed = array_values(array_filter(array_map($statuses->idForCode(...), $closedCodes)));
        if ($closed) {
            $items->where([$orders . '.store_order_status_id NOT IN' => $closed]);
        }
        if ($variantIds !== null) {
            $items->where([$items->getRepository()->getAlias() . '.store_product_variant_id IN' => $variantIds]);
        }

        return $items;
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

        $reasonId = $this->fetchTable('StoreInventoryMovementReasons')->idForCode($reasonCode);
        // One order for everybody, so that two of these cannot each wait for the other.
        ksort($lines);

        foreach ($lines as $variantId => $qty) {
            try {
                $moved = $this->adjust((int)$variantId, $sign * (int)$qty, $reasonId, $actorId);
                if ($moved !== $sign * (int)$qty) {
                    Log::warning(sprintf(
                        '[Store] variant %d: %d to move (%s), and the count allowed %d',
                        (int)$variantId,
                        $sign * (int)$qty,
                        $reasonCode,
                        $moved,
                    ));
                }
            } catch (Throwable $e) {
                Log::error(sprintf(
                    '[Store] stock did not move for variant %d (%s %d): %s',
                    (int)$variantId,
                    $reasonCode,
                    $sign * (int)$qty,
                    $e->getMessage()
                ));
            }
        }
    }

    /**
     * Change the count of one variant, and say why in its history: both or neither.
     *
     * The only thing that changes a count. The row is locked first, so two sales at the same moment
     * take two off and not one. A count stops at zero, and the history says what it really moved by,
     * so that the one always adds up to the other.
     *
     * @return int What the count moved by.
     */
    public function adjust(int $variantId, int $change, ?int $reasonId, ?string $actorId = null): int
    {
        $variants = $this->fetchTable('StoreProductVariants');
        $movements = $this->fetchTable('StoreInventoryMovements');

        return $variants->getConnection()->transactional(function () use (
            $variants,
            $movements,
            $variantId,
            $change,
            $reasonId,
            $actorId,
        ): int {
            $variant = $variants->find()
                ->where(['StoreProductVariants.id' => $variantId])
                ->epilog('FOR UPDATE')
                ->firstOrFail();
            $before = (int)$variant->get('quantity');
            $after = max(0, $before + $change);
            if ($after === $before) {
                return 0;
            }

            $movements->saveOrFail($movements->newEntity([
                'store_product_variant_id' => $variantId,
                'change_amount' => $after - $before,
                'store_inventory_movement_reason_id' => $reasonId,
            ]));
            $variant->set('quantity', $after);
            if ($actorId !== null) {
                $variant->set('modified_by', $actorId, ['guard' => false]);
            }
            $variants->saveOrFail($variant);

            return $after - $before;
        });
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
