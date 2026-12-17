<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * A membership or a practice is cancelled or it is not. The column allowed neither, which some screens
 * read as "not cancelled" and others as "cancelled": a practice on the schedule that its coach could
 * not be paid for, somebody practising who was not a member. Unset was never a cancellation, so it
 * becomes "not cancelled".
 */
class CancelledIsYesOrNo extends BaseMigration
{
    private const TABLES = ['season_memberships', 'season_practices'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            $this->getUpdateBuilder()->update($table)->set(['is_cancelled' => 0])->where(['is_cancelled IS' => null])->execute();
            $this->table($table)->changeColumn('is_cancelled', 'boolean', ['default' => false, 'null' => false])->update();
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            $this->table($table)->changeColumn('is_cancelled', 'boolean', ['default' => false, 'null' => true])->update();
        }
    }
}
