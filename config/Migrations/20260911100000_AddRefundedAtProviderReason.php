<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * A reason for money the provider sent back without being asked from here.
 *
 * Every other reason describes a decision the club made. This one describes finding out after the
 * fact: somebody refunded a charge in the provider's own dashboard, and the site has to be told so
 * its books agree with the bank. Keeping it distinct means a glance at the ledger says which
 * refunds the club issued and which it merely recorded.
 *
 * `provider_reason` stays null on purpose -- this reason is never sent to a provider, because by
 * the time it is used the provider has already acted.
 *
 * The seed covers a fresh install; every reason seed skips a database that already has rows, so
 * existing installs need this.
 */
class AddRefundedAtProviderReason extends BaseMigration
{
    private const CODE = 'refunded_at_provider';

    public function up(): void
    {
        $existing = $this->fetchRow(
            "SELECT id FROM payment_refund_reasons WHERE code = '" . self::CODE . "'",
        );
        if ($existing) {
            return;
        }

        $this->table('payment_refund_reasons')->insert([
            ['code' => self::CODE, 'provider_reason' => null, 'is_active' => 1],
        ])->saveData();

        $row = $this->fetchRow("SELECT id FROM payment_refund_reasons WHERE code = '" . self::CODE . "'");
        if (!$row) {
            return;
        }

        // Names live in content_translations, like every other reason's.
        foreach (['en' => 'Refunded outside the site', 'fr' => 'Remboursé hors du site'] as $locale => $name) {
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
