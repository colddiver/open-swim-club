<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Meet seed times in centiseconds, like every other time in the application.
 *
 * Two places were out of line, and an entry file -- which carries a seed for every swim, in or out --
 * cannot be written or read until they agree:
 *
 * - `meet_registration_events.seed_time` held **both** units. The public registration wizard wrote
 *   milliseconds and the admin screens centiseconds, and a row does not say which made it. Each row
 *   is judged by the pace it implies for its event's distance, exactly as `bin/cake
 *   time_units_report` judges it: the two readings differ tenfold, so at most one is a plausible
 *   swim. A row neither reading makes plausible is **left alone** and listed, for a person to look at.
 * - `meet_relay_teams.seed_time_ms` held milliseconds throughout. It becomes `seed_time`, divided by
 *   ten.
 *
 * Saved heat sheets (`meet_sessions.heat_sheet_json`) carry copies of both, so their lanes are
 * converted by the same rules and stamped `meta.seed_unit = cs`; a sheet regenerated afterwards is
 * written that way from the start.
 *
 * The judging is copied here rather than called from the command: a migration has to keep meaning
 * what it meant on the day it ran, whatever happens to the code around it later.
 */
class SeedTimesInCentiseconds extends BaseMigration
{
    /** Seconds per 100 m a club seed can plausibly be; see TimeUnitsReportCommand. */
    private const FASTEST_PACE = 45;
    private const SLOWEST_PACE = 350;

    public function up(): void
    {
        $metresByEvent = $this->metresBySessionEvent();

        // ── Individual seeds ─────────────────────────────────────────────────
        $rows = $this->getSelectBuilder()
            ->select(['id', 'meet_session_event_id', 'seed_time'])
            ->from('meet_registration_events')
            ->where(['seed_time IS NOT' => null])
            ->execute()
            ->fetchAll('assoc');

        $converted = 0;
        $undecided = [];
        foreach ($rows as $row) {
            $metres = $metresByEvent[(int)$row['meet_session_event_id']] ?? 0.0;
            $unit = self::classify((int)$row['seed_time'], $metres);
            if ($unit === 'ms') {
                $this->getUpdateBuilder()
                    ->update('meet_registration_events')
                    ->set(['seed_time' => intdiv((int)$row['seed_time'], 10)], ['seed_time' => 'integer'])
                    ->where(['id' => (int)$row['id']], ['id' => 'integer'])
                    ->execute();
                $converted++;
            } elseif ($unit === 'unknown') {
                $undecided[] = sprintf('#%d (%d, %sm)', $row['id'], $row['seed_time'], $metres);
            }
        }

        // ── Relay seeds ──────────────────────────────────────────────────────
        $this->table('meet_relay_teams')
            ->addColumn('seed_time', 'integer', [
                'null' => true,
                'default' => null,
                'after' => 'seed_time_ms',
                'comment' => 'Seed time in centiseconds; null = NT',
            ])
            ->update();
        $teams = $this->getSelectBuilder()
            ->select(['id', 'seed_time_ms'])
            ->from('meet_relay_teams')
            ->where(['seed_time_ms IS NOT' => null])
            ->execute()
            ->fetchAll('assoc');
        foreach ($teams as $team) {
            $this->getUpdateBuilder()
                ->update('meet_relay_teams')
                ->set(['seed_time' => intdiv((int)$team['seed_time_ms'], 10)], ['seed_time' => 'integer'])
                ->where(['id' => (int)$team['id']], ['id' => 'integer'])
                ->execute();
        }
        $this->table('meet_relay_teams')->removeColumn('seed_time_ms')->update();

        // ── Saved heat sheets ────────────────────────────────────────────────
        $sheets = $this->getSelectBuilder()
            ->select(['id', 'heat_sheet_json'])
            ->from('meet_sessions')
            ->where(['heat_sheet_json IS NOT' => null])
            ->execute()
            ->fetchAll('assoc');
        foreach ($sheets as $sheet) {
            $data = json_decode((string)$sheet['heat_sheet_json'], true);
            if (!is_array($data) || ($data['meta']['seed_unit'] ?? null) === 'cs') {
                continue;
            }
            foreach ($data['events'] ?? [] as $e => $event) {
                $metres = $metresByEvent[(int)($event['id'] ?? 0)] ?? 0.0;
                foreach ($event['heats'] ?? [] as $h => $heat) {
                    foreach ($heat['lanes'] ?? [] as $l => $lane) {
                        $seed = $lane['seed_time'] ?? null;
                        if ($seed === null) {
                            continue;
                        }
                        // A relay lane came from the relay column: milliseconds, always.
                        $isRelay = !empty($event['is_relay']);
                        if ($isRelay || self::classify((int)$seed, $metres) === 'ms') {
                            $data['events'][$e]['heats'][$h]['lanes'][$l]['seed_time'] = intdiv((int)$seed, 10);
                        }
                    }
                }
            }
            $data['meta']['seed_unit'] = 'cs';
            $this->getUpdateBuilder()
                ->update('meet_sessions')
                ->set(['heat_sheet_json' => json_encode($data)], ['heat_sheet_json' => 'string'])
                ->where(['id' => (int)$sheet['id']], ['id' => 'integer'])
                ->execute();
        }

        $this->getIo()?->out(sprintf(
            '<info>Seed times: %d individual seed(s) converted from milliseconds, %d relay seed(s) converted.</info>',
            $converted,
            count($teams),
        ));
        if ($undecided) {
            $this->getIo()?->out(
                '<comment>Left as they were -- neither reading is a plausible swim, check them by hand: '
                . implode(', ', $undecided) . '</comment>',
            );
        }
    }

    public function down(): void
    {
        // The individual seeds cannot go back: which rows were milliseconds is exactly what was
        // lost. The relay column can.
        $this->table('meet_relay_teams')
            ->addColumn('seed_time_ms', 'integer', ['null' => true, 'default' => null, 'after' => 'seed_time'])
            ->update();
        $teams = $this->getSelectBuilder()
            ->select(['id', 'seed_time'])
            ->from('meet_relay_teams')
            ->where(['seed_time IS NOT' => null])
            ->execute()
            ->fetchAll('assoc');
        foreach ($teams as $team) {
            $this->getUpdateBuilder()
                ->update('meet_relay_teams')
                ->set(['seed_time_ms' => (int)$team['seed_time'] * 10], ['seed_time_ms' => 'integer'])
                ->where(['id' => (int)$team['id']], ['id' => 'integer'])
                ->execute();
        }
        $this->table('meet_relay_teams')->removeColumn('seed_time')->update();
    }

    /**
     * The distance of every meet session event, in metres -- the custom distance where it has one.
     *
     * @return array<int, float>
     */
    private function metresBySessionEvent(): array
    {
        $rows = $this->getSelectBuilder()
            ->select([
                'id' => 'mse.id',
                'custom' => 'se.custom_distance_in_metres',
                'distance' => 'sed.distance',
            ])
            ->from(['mse' => 'meet_session_events'])
            ->innerJoin(['se' => 'swim_events'], ['se.id = mse.swim_event_id'])
            ->innerJoin(['sed' => 'swim_event_definitions'], ['sed.id = se.swim_event_definition_id'])
            ->execute()
            ->fetchAll('assoc');

        $out = [];
        foreach ($rows as $row) {
            $out[(int)$row['id']] = (float)($row['custom'] ?? $row['distance'] ?? 0);
        }

        return $out;
    }

    /** 'cs', 'ms' or 'unknown', by the pace each reading implies. */
    private static function classify(int $value, float $metres): string
    {
        if ($value <= 0 || $metres <= 0) {
            return 'unknown';
        }
        $per100 = 100 / $metres;
        $plausible = fn(float $s): bool => $s >= self::FASTEST_PACE && $s <= self::SLOWEST_PACE;

        return match (true) {
            $plausible($value / 100 * $per100) => 'cs',
            $plausible($value / 1000 * $per100) => 'ms',
            default => 'unknown',
        };
    }
}
