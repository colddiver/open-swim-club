<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * What each card payment is for, kept from the moment it is asked for.
 *
 * It was kept in the member's session, so only their own browser coming back could deliver what
 * they had paid for: a closed tab, or a bank's app that opened another browser, and the club had the
 * money while nothing said so. Here the processor's own message can deliver it as well. The row
 * also holds the goods for a few minutes, so that two people cannot both pay for the last one.
 *
 * Not a `pending` row in `payments`: most payments that are started are never made, and no figure
 * should have to leave them out.
 */
class CardCheckouts extends BaseMigration
{
    public function up(): void
    {
        $this->table('card_checkouts')
            ->addColumn('payment_intent_id', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('kind', 'string', [
                'limit' => 20,
                'null' => false,
                'comment' => 'store, group_order, season or meet.',
            ])
            ->addColumn('user_id', 'uuid', ['null' => true, 'default' => null])
            ->addColumn('foreign_key', 'string', [
                'limit' => 36,
                'null' => true,
                'default' => null,
                'comment' => 'The group order, season membership or meet registration paid for.',
            ])
            ->addColumn('payload', 'json', ['null' => false, 'comment' => 'What was agreed to: lines and their prices.'])
            ->addColumn('locale', 'string', ['limit' => 10, 'null' => true, 'default' => null])
            ->addColumn('held_until', 'datetime', [
                'null' => true,
                'default' => null,
                'comment' => 'Its goods are not sold to anybody else before this. UTC.',
            ])
            ->addColumn('settled_at', 'datetime', [
                'null' => true,
                'default' => null,
                'comment' => 'When it was paid for and delivered. UTC.',
            ])
            ->addColumn('result_key', 'string', [
                'limit' => 36,
                'null' => true,
                'default' => null,
                'comment' => 'What settling it made: the store order.',
            ])
            ->addColumn('created', 'datetime', ['null' => false])
            ->addIndex(['payment_intent_id'], ['unique' => true, 'name' => 'uq_card_checkouts_payment_intent_id'])
            ->addIndex(['held_until'], ['name' => 'idx_card_checkouts_held_until'])
            ->addIndex(['created'], ['name' => 'idx_card_checkouts_created'])
            ->create();
    }

    public function down(): void
    {
        $this->table('card_checkouts')->drop()->save();
    }
}
