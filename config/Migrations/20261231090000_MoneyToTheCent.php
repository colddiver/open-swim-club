<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Five amounts were kept in single-precision floats, which hold about seven digits: 123456.78 came
 * back as 123457, and a sum of many small ones drifted. Every other amount is already a decimal.
 * MariaDB rounds each to the cent as it converts it, which is what was typed.
 */
class MoneyToTheCent extends BaseMigration
{
    /** @var list<array{string, string, bool}> table, column, whether it may be empty */
    private const COLUMNS = [
        ['payments', 'amount', false],
        ['payments', 'fee', true],
        ['store_products', 'base_price', false],
        ['club_assets', 'unit_purchase_price', true],
        ['club_events', 'cost', true],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as [$table, $column, $null]) {
            $this->table($table)
                ->changeColumn($column, 'decimal', ['precision' => 10, 'scale' => 2, 'null' => $null, 'default' => null])
                ->update();
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as [$table, $column, $null]) {
            $this->table($table)
                ->changeColumn($column, 'float', ['null' => $null, 'default' => null])
                ->update();
        }
    }
}
