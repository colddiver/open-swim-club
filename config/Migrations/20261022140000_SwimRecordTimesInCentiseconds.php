<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Governing-body records in centiseconds, the last time column that was not.
 *
 * `swim_records.time_ms` held milliseconds, consistently -- the records service parsed a time to
 * centiseconds and multiplied by ten to store it -- so converting is a division by ten, with no row
 * to judge. It becomes `time`, as `swim_time_entries.time` is. Production held no records when this
 * was written (`bin/cake time_units_report`, 2026-10-22).
 */
class SwimRecordTimesInCentiseconds extends BaseMigration
{
    public function up(): void
    {
        $this->table('swim_records')
            ->addColumn('time', 'integer', [
                'null' => true,
                'default' => null,
                'signed' => false,
                'after' => 'time_ms',
                'comment' => 'Record time in centiseconds',
            ])
            ->update();
        $this->copy('time_ms', 'time', fn(int $ms): int => intdiv($ms, 10));
        $this->table('swim_records')
            ->removeColumn('time_ms')
            ->changeColumn('time', 'integer', ['null' => false, 'signed' => false, 'comment' => 'Record time in centiseconds'])
            ->update();
    }

    public function down(): void
    {
        $this->table('swim_records')
            ->addColumn('time_ms', 'integer', ['null' => true, 'default' => null, 'signed' => false, 'after' => 'time'])
            ->update();
        $this->copy('time', 'time_ms', fn(int $cs): int => $cs * 10);
        $this->table('swim_records')
            ->removeColumn('time')
            ->changeColumn('time_ms', 'integer', ['null' => false, 'signed' => false])
            ->update();
    }

    /** Each row's value from one column to the other, through the conversion given. */
    private function copy(string $from, string $to, callable $convert): void
    {
        $rows = $this->getSelectBuilder()
            ->select(['id', $from])
            ->from('swim_records')
            ->where([$from . ' IS NOT' => null])
            ->execute()
            ->fetchAll('assoc');
        foreach ($rows as $row) {
            $this->getUpdateBuilder()
                ->update('swim_records')
                ->set([$to => $convert((int)$row[$from])], [$to => 'integer'])
                ->where(['id' => (int)$row['id']], ['id' => 'integer'])
                ->execute();
        }
    }
}
