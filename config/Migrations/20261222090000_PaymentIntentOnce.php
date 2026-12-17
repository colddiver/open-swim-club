<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * One payment per card payment, held by the database.
 *
 * `provider_transaction_id` cannot be the unique one: it is blank on every cheque, the word
 * `manual` or a typed reference on other payments made by hand, and it changes, the webhook
 * replacing a payment intent's id with its charge's. The intent's id is the one thing every party
 * to a card payment knows from the start, so it has a column of its own. Null for everything that
 * is not a card payment, and for the card payments recorded before this, whose intents are unknown.
 */
class PaymentIntentOnce extends BaseMigration
{
    public function up(): void
    {
        $this->table('payments')
            ->addColumn('provider_payment_intent_id', 'string', [
                'after' => 'provider_transaction_id',
                'limit' => 255,
                'null' => true,
                'default' => null,
                'comment' => 'The card payment this row records: one row each.',
            ])
            ->addIndex(['provider_payment_intent_id'], ['unique' => true, 'name' => 'uq_payments_provider_payment_intent_id'])
            ->update();
    }

    public function down(): void
    {
        $this->table('payments')
            ->removeIndexByName('uq_payments_provider_payment_intent_id')
            ->removeColumn('provider_payment_intent_id')
            ->update();
    }
}
