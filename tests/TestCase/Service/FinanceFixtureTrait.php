<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use Cake\Datasource\ConnectionManager;
use Cake\I18n\I18n;

/**
 * Row helpers for the finance tests: a payment, its items, the club's timezone.
 *
 * The finance services read across a dozen tables, so their tests build small ledgers by hand.
 * Every class using this picks its own block of ids and removes exactly those rows again: the test
 * database is shared with the rest of the suite and is not truncated between classes.
 */
trait FinanceFixtureTrait
{
    private ?string $localeBefore = null;

    /**
     * The club runs on Atlantic time, three or four hours behind the UTC its `created` columns are
     * stored in -- the gap a payment taken in the evening falls into.
     */
    private function useClubTimezone(string $timezone = 'America/Halifax'): void
    {
        $conn = ConnectionManager::get('test');
        $conn->delete('site_settings', ['setting_key' => 'timezone']);
        $conn->insert('site_settings', ['setting_key' => 'timezone', 'setting_value' => $timezone]);
    }

    private function forgetClubTimezone(): void
    {
        ConnectionManager::get('test')->delete('site_settings', ['setting_key' => 'timezone']);
    }

    private function useLocale(string $locale): void
    {
        $this->localeBefore ??= I18n::getLocale();
        I18n::setLocale($locale);
    }

    private function restoreLocale(): void
    {
        if ($this->localeBefore !== null) {
            I18n::setLocale($this->localeBefore);
            $this->localeBefore = null;
        }
    }

    /**
     * @param string $createdUtc When the payment was taken, as stored: UTC.
     * @param array<string, mixed> $extra
     */
    private function payment(
        string $id,
        string $direction,
        float $amount,
        ?float $fee,
        string $createdUtc,
        array $extra = [],
    ): void {
        ConnectionManager::get('test')->insert('payments', $extra + [
            'id' => $id,
            'payment_type_id' => 4,
            'direction' => $direction,
            'amount' => $amount,
            'fee' => $fee,
            'provider' => 'test',
            'provider_transaction_id' => 'test',
            'status' => 'succeeded',
            'created' => $createdUtc,
        ]);
    }

    private function item(string $paymentId, string $model, string $foreignKey, float $amount): void
    {
        ConnectionManager::get('test')->insert('payment_items', [
            'payment_id' => $paymentId,
            'model' => $model,
            'foreign_key' => $foreignKey,
            'amount' => $amount,
        ]);
    }

    /**
     * Remove every payment, and its items, whose id starts with the prefix.
     */
    private function wipePayments(string $prefix): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM payment_items WHERE payment_id LIKE ?', [$prefix . '%']);
        $conn->execute('DELETE FROM payments WHERE id LIKE ?', [$prefix . '%']);
    }
}
