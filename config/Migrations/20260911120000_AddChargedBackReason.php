<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * A reason for money the cardholder's bank took back.
 *
 * Every other reason describes something the club decided, including "refunded outside the site" --
 * somebody still chose to refund it. A chargeback is the one movement nobody at the club set in
 * motion: the bank reverses the payment and the provider charges a fee on top, both immediately.
 *
 * Kept distinct because the difference changes what anyone reading the ledger should do. A refund
 * is settled. A chargeback can still be contested, and if the club wins the money comes back.
 */
class AddChargedBackReason extends BaseMigration
{
    private const CODE = 'charged_back';

    public function up(): void
    {
        if ($this->fetchRow("SELECT id FROM payment_refund_reasons WHERE code = '" . self::CODE . "'")) {
            return;
        }

        $this->table('payment_refund_reasons')->insert([
            ['code' => self::CODE, 'provider_reason' => null, 'is_active' => 1],
        ])->saveData();

        $row = $this->fetchRow("SELECT id FROM payment_refund_reasons WHERE code = '" . self::CODE . "'");
        if (!$row) {
            return;
        }

        foreach (['en' => 'Charged back by the bank', 'fr' => 'Rétrofacturé par la banque'] as $locale => $name) {
            $this->table('content_translations')->insert([[
                'model' => 'PaymentRefundReasons',
                'foreign_key' => $row['id'],
                'locale' => $locale,
                'field' => 'name',
                'content' => $name,
            ]])->saveData();
        }
    }

    public function down(): void
    {
        $row = $this->fetchRow("SELECT id FROM payment_refund_reasons WHERE code = '" . self::CODE . "'");
        if (!$row) {
            return;
        }

        $this->execute(
            "DELETE FROM content_translations WHERE model = 'PaymentRefundReasons' AND foreign_key = " . (int)$row['id'],
        );
        $this->execute('DELETE FROM payment_refund_reasons WHERE id = ' . (int)$row['id']);
    }
}
