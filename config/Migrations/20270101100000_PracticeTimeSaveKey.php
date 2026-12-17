<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Which press of Save a practice time came from, so that pressing again after a lost answer does not
 * write it twice (PracticeTimeRecorder). Null for every other time.
 */
class PracticeTimeSaveKey extends BaseMigration
{
    public function up(): void
    {
        $table = $this->table('swim_time_entries');
        if (!$table->hasColumn('save_key')) {
            $table->addColumn('save_key', 'string', ['limit' => 64, 'null' => true, 'default' => null])
                ->addIndex(['save_key'], ['name' => 'idx_save_key', 'unique' => true])
                ->update();
        }
    }

    public function down(): void
    {
        $this->table('swim_time_entries')->removeIndexByName('idx_save_key')->removeColumn('save_key')->update();
    }
}
