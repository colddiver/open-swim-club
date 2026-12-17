<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The slot a practice had before somebody moved it.
 *
 * Regenerating a season's schedule keeps a moved practice, and has to know which usual one it stands
 * in for, or both would be there. Null for a practice that was never moved. The upcoming ones moved
 * before this are filled in from Change History.
 */
class PracticeRegularSlot extends BaseMigration
{
    private const FIELDS = ['date', 'start_time', 'end_time', 'place_id'];

    public function up(): void
    {
        $this->table('season_practices')
            ->addColumn('regular_date', 'date', ['null' => true, 'default' => null, 'comment' => 'Where it was before it was moved by hand; null when it was not.'])
            ->addColumn('regular_start_time', 'time', ['null' => true, 'default' => null])
            ->addColumn('regular_end_time', 'time', ['null' => true, 'default' => null])
            ->addColumn('regular_place_id', 'integer', ['null' => true, 'default' => null, 'signed' => false])
            ->update();

        $practices = $this->getSelectBuilder()
            ->select(['id', ...self::FIELDS])
            ->from('season_practices')
            ->where(['date >=' => date('Y-m-d')])
            ->execute()
            ->fetchAll('assoc');
        foreach ($practices as $practice) {
            $was = $this->firstSlot($practice);
            if ($was === null) {
                continue;
            }
            $this->getUpdateBuilder()
                ->update('season_practices')
                ->set([
                    'regular_date' => $was['date'],
                    'regular_start_time' => $was['start_time'],
                    'regular_end_time' => $was['end_time'],
                    'regular_place_id' => $was['place_id'],
                ])
                ->where(['id' => $practice['id']])
                ->execute();
        }
    }

    public function down(): void
    {
        $this->table('season_practices')
            ->removeColumn('regular_date')
            ->removeColumn('regular_start_time')
            ->removeColumn('regular_end_time')
            ->removeColumn('regular_place_id')
            ->update();
    }

    /**
     * The slot Change History first had this practice in, or null when that is where it still is.
     *
     * @param array<string, mixed> $practice
     * @return array<string, mixed>|null
     */
    private function firstSlot(array $practice): ?array
    {
        $now = $this->slot($practice);
        $was = $now;
        // Newest first, so that the oldest value is the one left.
        $changes = $this->getSelectBuilder()
            ->select(['original'])
            ->from('audit_logs')
            ->where(['source' => 'season_practices', 'primary_key' => (string)$practice['id'], 'type' => 'update'])
            ->orderBy(['id' => 'DESC'])
            ->execute()
            ->fetchAll('assoc');
        foreach ($changes as $change) {
            $original = json_decode((string)$change['original'], true);
            $original = is_array($original) ? array_intersect_key($original, $was) : [];
            $was = $this->slot($original + $was);
        }

        return $was === $now || $was['date'] === null ? null : $was;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function slot(array $row): array
    {
        $date = strtotime((string)$row['date']);

        return [
            'date' => $date === false ? null : date('Y-m-d', $date),
            'start_time' => $this->time($row['start_time']),
            'end_time' => $this->time($row['end_time']),
            'place_id' => $row['place_id'] === null ? null : (int)$row['place_id'],
        ];
    }

    private function time(mixed $value): ?string
    {
        $time = $value === null ? false : strtotime((string)$value);

        return $time === false ? null : date('H:i:s', $time);
    }
}
