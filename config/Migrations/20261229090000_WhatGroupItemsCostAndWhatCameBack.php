<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Two things a refund has to know, and nothing had written down.
 *
 * What a group order item was sold for: it was refunded at the product's price on the day of the
 * refund. Items already ordered take today's price, the nearest thing recorded, so that a later
 * change of price no longer moves it. And how many of an order's goods are back on the shelf:
 * without it a second refund, or cancelling after one, put the same goods back again.
 */
class WhatGroupItemsCostAndWhatCameBack extends BaseMigration
{
    public function up(): void
    {
        $this->table('store_group_order_user_items')
            ->addColumn('unit_price', 'decimal', [
                'default' => null,
                'null' => true,
                'precision' => 10,
                'scale' => 2,
                'after' => 'quantity',
                'comment' => 'What each was sold for.',
            ])
            ->update();
        $this->table('store_order_items')
            ->addColumn('quantity_returned', 'integer', [
                'default' => 0,
                'null' => false,
                'after' => 'quantity_cancelled',
                'comment' => 'Of those received, how many are back on the shelf.',
            ])
            ->update();

        $prices = $this->getSelectBuilder()
            ->select(['id' => 'v.id', 'price' => 'v.price', 'base_price' => 'p.base_price'])
            ->from(['v' => 'store_product_variants'])
            ->innerJoin(['p' => 'store_products'], ['p.id = v.store_product_id'])
            ->execute()
            ->fetchAll('assoc');
        foreach ($prices as $row) {
            $this->getUpdateBuilder()
                ->update('store_group_order_user_items')
                ->set('unit_price', $row['price'] ?? $row['base_price'])
                ->where(['store_product_variant_id' => $row['id']])
                ->execute();
        }
    }

    public function down(): void
    {
        $this->table('store_group_order_user_items')->removeColumn('unit_price')->update();
        $this->table('store_order_items')->removeColumn('quantity_returned')->update();
    }
}
