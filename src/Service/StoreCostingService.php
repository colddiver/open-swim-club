<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Table\PaymentItemsTable;
use Cake\Core\Configure;
use Cake\Database\Expression\QueryExpression;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;
use DateTimeImmutable;

/**
 * What a product really costs the club, and whether its price covers that.
 *
 * Three numbers stand between a supplier's invoice and a profitable sale, and
 * the store only ever knew the first of them: the price on the invoice, the
 * order's tax and shipping shared across everything in it, and the cut the
 * payment processor takes when the item is finally sold. A jacket bought at $40
 * and sold at $45 looks like a $5 margin and can easily be a loss.
 *
 * Tax and shipping are shared out by value, as the club asked: a line's share is
 * its share of the order's goods total. Written out, a line's landed unit cost is
 *
 *     unit_cost + ((line_total / goods_total) * (tax + shipping)) / quantity
 *
 * which simplifies -- the quantity cancels -- to every line carrying the same
 * proportional uplift:
 *
 *     unit_cost * (1 + (tax + shipping) / goods_total)
 *
 * Both forms are the same arithmetic; the second is what the code uses, and the
 * first is what the screen explains.
 */
class StoreCostingService
{
    /**
     * The processor's cut, used only to warn about prices that cannot cover it.
     * A rough estimate on purpose: the real fee is known after the sale, from the
     * settlement, and is recorded on the payment itself.
     */
    private const DEFAULT_RATE  = 0.029;
    private const DEFAULT_FIXED = 0.30;

    /**
     * Landed cost per line of an order.
     *
     * @return array<int, array{
     *   item: object, line_total: float, allocated: float,
     *   landed_unit: float, landed_total: float
     * }>
     */
    public function landedCosts(object $order): array
    {
        $items = $order->store_purchase_order_items ?? [];
        if (empty($items)) {
            return [];
        }

        $goodsTotal = 0.0;
        foreach ($items as $item) {
            $goodsTotal += (float)$item->unit_cost * (int)$item->quantity;
        }

        $overhead = round((float)($order->tax_amount ?? 0) + (float)($order->shipping_amount ?? 0), 2);
        // An order of free samples has nothing to share the overhead against.
        $uplift   = $goodsTotal > 0 ? $overhead / $goodsTotal : 0.0;

        $out = [];
        foreach ($items as $item) {
            $qty       = max(1, (int)$item->quantity);
            $unit      = (float)$item->unit_cost;
            $lineTotal = round($unit * $qty, 2);

            $out[] = [
                'item'         => $item,
                'line_total'   => $lineTotal,
                'allocated'    => round($lineTotal * $uplift, 2),
                'landed_unit'  => round($unit * (1 + $uplift), 2),
                'landed_total' => round($lineTotal * (1 + $uplift), 2),
            ];
        }

        return $out;
    }

    /** Goods, overhead and the whole order's cost. */
    public function orderTotals(object $order): array
    {
        $goods = 0.0;
        foreach ($order->store_purchase_order_items ?? [] as $item) {
            $goods += (float)$item->unit_cost * (int)$item->quantity;
        }
        $tax      = round((float)($order->tax_amount ?? 0), 2);
        $shipping = round((float)($order->shipping_amount ?? 0), 2);

        return [
            'goods'    => round($goods, 2),
            'tax'      => $tax,
            'shipping' => $shipping,
            'total'    => round($goods + $tax + $shipping, 2),
        ];
    }

    /**
     * What the club would keep on one sale at this price, and whether that is
     * enough. `verdict` is loss | thin | profit, which the screens colour.
     *
     * @return array{price: float, cost: float, processing: float, margin: float, verdict: string}
     */
    public function marginAt(float $price, float $landedUnit): array
    {
        $processing = $this->estimatedProcessingFee($price);
        $cost       = round($landedUnit + $processing, 2);
        $margin     = round($price - $cost, 2);

        // "Thin" is within a tenth of cost either side of breaking even: close
        // enough that a price rise elsewhere, or a card that costs more than the
        // usual rate, turns it into a loss.
        $band = max(0.5, $cost * 0.10);

        return [
            'price'      => round($price, 2),
            'cost'       => $cost,
            'processing' => $processing,
            'margin'     => $margin,
            'verdict'    => $margin < 0 ? 'loss' : ($margin < $band ? 'thin' : 'profit'),
        ];
    }

    /**
     * A rough guess at what the processor will keep on a sale of this size.
     * Overridable in configuration, because rates differ by processor and by the
     * deal a club negotiates.
     */
    public function estimatedProcessingFee(float $price): float
    {
        $rate  = (float)Configure::read('Store.processingRate', self::DEFAULT_RATE);
        $fixed = (float)Configure::read('Store.processingFixed', self::DEFAULT_FIXED);

        return round($price * $rate + $fixed, 2);
    }

    /**
     * The most recent landed cost recorded for each variant.
     *
     * Only restocks that have actually been received count: an order still on
     * its way says what the club expects to pay, not what its stock cost. A
     * variant the club has never restocked through this screen has no landed
     * cost at all, and the margin screens say so rather than guessing one.
     *
     * @return array<int, array{landed_unit: float, ordered_on: string}>
     */
    public function latestLandedCostByVariant(): array
    {
        $orders = TableRegistry::getTableLocator()->get('StorePurchaseOrders')->find()
            ->where(['StorePurchaseOrders.received_on IS NOT' => null])
            ->contain(['StorePurchaseOrderItems'])
            ->orderBy(['StorePurchaseOrders.ordered_on' => 'ASC'])
            ->all();

        // Ascending, so a later order simply overwrites an earlier one and the
        // most recent price is what remains.
        $out = [];
        foreach ($orders as $order) {
            foreach ($this->landedCosts($order) as $line) {
                $out[(int)$line['item']->store_product_variant_id] = [
                    'landed_unit' => $line['landed_unit'],
                    'ordered_on'  => $order->ordered_on?->format('Y-m-d') ?? '',
                ];
            }
        }

        return $out;
    }

    /**
     * How the store did over a period: what it sold, what the processor kept,
     * and what it spent restocking.
     *
     * The store is not owned by a season -- it sells all year -- so the period
     * is whatever the caller asks for rather than a season link.
     *
     * The period is the club's days. Expenses and revenues are dated in them;
     * a payment's `created` is an instant stored in UTC, so it is compared with
     * the instants the first day begins and the last day ends at in the club's
     * timezone. Comparing its UTC date put a sale made at 23:30 on the last
     * evening of a period into the next one.
     *
     * @return array{sales: float, fees: float, expenses: float, manual_revenue: float, net: float}
     */
    public function periodTotals(?string $from, ?string $to): array
    {
        $locator = TableRegistry::getTableLocator();
        $range   = $from !== null && $to !== null;
        $days    = $range ? [new Date($from), new Date($to)] : null;

        // Sales, net of anything refunded, and the processor's share of the
        // payments that carried them.
        /** @var \App\Model\Table\PaymentItemsTable $items */
        $items = $locator->get('PaymentItems');
        $query = $items->unhydratedFind();
        $query
            ->select([
                'sales' => $query->func()->sum($items->signedAmount($query)),
                'fees'  => $query->func()->sum($query->expr()->case()
                    ->when(['p.direction' => 'inbound', 'p.fee IS NOT' => null])
                    ->then($items->feeShare($query))
                    ->else(0, 'integer')),
            ])
            ->innerJoin(['p' => 'payments'], [
                'p.id' => $query->identifier('PaymentItems.payment_id'),
                'p.status' => 'succeeded',
            ])
            ->innerJoin(['t' => $items->unhydratedFind('itemTotals')], [
                't.payment_id' => $query->identifier('PaymentItems.payment_id'),
            ])
            ->where(['PaymentItems.model IN' => PaymentItemsTable::STORE_MODELS]);
        if ($days !== null) {
            $timezone = $locator->get('SiteSettings')->timezone();
            $query->where([
                'p.created >=' => new DateTimeImmutable($days[0]->format('Y-m-d'), $timezone),
                'p.created <'  => new DateTimeImmutable($days[1]->format('Y-m-d') . ' +1 day', $timezone),
            ], ['p.created' => 'datetimeutc']);
        }
        $money = $query->first() ?? [];

        // What the store spent restocking, and anything it took in by hand.
        $owned = function (string $tableName) use ($locator, $days): float {
            $table = $locator->get($tableName);
            $query = $table->unhydratedFind();
            $query
                ->select(['total' => $query->func()->sum($table->aliasField('amount'))])
                ->where([$table->aliasField('model') => 'Store']);
            if ($days !== null) {
                $query->where(fn(QueryExpression $exp) => $exp->between(
                    $table->aliasField('date'),
                    $days[0],
                    $days[1],
                    'date',
                ));
            }

            return round((float)($query->first()['total'] ?? 0), 2);
        };

        $sales    = round((float)($money['sales'] ?? 0), 2);
        $fees     = round((float)($money['fees'] ?? 0), 2);
        $expenses = $owned('ClubExpenses');
        $manual   = $owned('ClubRevenues');

        return [
            'sales'          => $sales,
            'fees'           => $fees,
            'expenses'       => $expenses,
            'manual_revenue' => $manual,
            'net'            => round($sales + $manual - $fees - $expenses, 2),
        ];
    }

    /**
     * Receive an order: move the stock in, and book what it cost.
     *
     * Both happen once. An order already received keeps the expense it already
     * has rather than booking a second one, so a double-click cannot cost the
     * club twice as much on paper as it did in life.
     *
     * Stock moves by what arrived, not by what was ordered. The expense stays
     * what the supplier charged: a short delivery is a conversation with them,
     * not a smaller invoice, and pretending otherwise would hide the discrepancy
     * rather than surface it.
     *
     * @param array<int, int> $receivedByItem item id => quantity that arrived.
     */
    public function receive(object $order, ?string $actorId = null, array $receivedByItem = []): bool
    {
        if ($order->received_on !== null) {
            return false;
        }

        $locator   = TableRegistry::getTableLocator();
        $orders    = $locator->get('StorePurchaseOrders');
        $movements = $locator->get('StoreInventoryMovements');
        $variants  = $locator->get('StoreProductVariants');
        $expenses  = $locator->get('ClubExpenses');

        $totals = $this->orderTotals($order);

        $itemsTable = $locator->get('StorePurchaseOrderItems');
        $reasonId   = $locator->get('StoreInventoryMovementReasons')->idForCode('restock_received');

        foreach ($order->store_purchase_order_items ?? [] as $item) {
            // What the boxes actually held. Defaults to what was ordered, which
            // is usually right and is what the form pre-fills.
            $received = array_key_exists($item->id, $receivedByItem)
                ? max(0, (int)$receivedByItem[$item->id])
                : (int)$item->quantity;

            $item->set('quantity_received', $received);
            $itemsTable->saveOrFail($item);

            if ($received === 0) {
                continue;
            }

            $movements->saveOrFail($movements->newEntity([
                'store_product_variant_id'           => $item->store_product_variant_id,
                'change_amount'                      => $received,
                'store_inventory_movement_reason_id' => $reasonId,
            ]));

            $variant = $variants->get($item->store_product_variant_id);
            $variant->set('quantity', (int)$variant->quantity + $received);
            $variants->saveOrFail($variant);
        }

        // The whole order is one expense the club actually paid, owned by the
        // store rather than by any one season -- the season's books pick it up
        // from its date.
        $expense = $expenses->newEmptyEntity();
        $expense->set('model', 'Store');
        $expense->set('foreign_key', (string)$order->id);
        $expense->set('club_expense_type_id', $locator->get('ClubExpenseTypes')->idForCode('merchandise'));
        $expense->set('amount', $totals['total']);
        $expense->set('date', new Date(date('Y-m-d')));
        $expense->set('created_by', $actorId, ['guard' => false]);
        $expense->set('modified_by', $actorId, ['guard' => false]);
        $expenses->saveOrFail($expense);

        $order->set('received_on', new Date(date('Y-m-d')));
        $order->set('club_expense_id', $expense->id, ['guard' => false]);
        $order->set('modified_by', $actorId, ['guard' => false]);
        $orders->saveOrFail($order);

        return true;
    }
}
