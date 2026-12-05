<?php
declare(strict_types=1);

namespace App\Command;

use App\Lib\SwimTime;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;

/**
 * Reports which unit each stored meet seed time is in. Writes nothing.
 *
 * Written to be read before the SeedTimesInCentiseconds migration converted the seeds, and kept as
 * the check afterwards: once that has run every row should read as centiseconds, and one that does
 * not is either a seed that was undecidable then or one something has written wrongly since.
 *
 *   bin/cake time_units_report        # counts, and every row it cannot place
 *   bin/cake time_units_report -v     # every row
 *
 * Every time column holds centiseconds (see App\Lib\SwimTime). Two held milliseconds and were
 * divided by ten (`meet_relay_teams.seed_time_ms`, `swim_records.time_ms`); one held **both**:
 * `meet_registration_events.seed_time`, where the public registration wizard wrote milliseconds and
 * the admin screens centiseconds, and a row does not record which one made it.
 *
 * So each seed is read both ways and judged by the pace it implies for its event's distance. A club
 * seed falls between 45 seconds and 5:50 per 100 m — national-level sprinting at one end, a child's
 * first 25 breaststroke at the other — and the two readings differ by exactly ten, so at most one of
 * them lands inside that range. The range is a little narrower than a tenfold span on purpose: a row
 * near its edges could be either, and lands in neither, which lists it for a person to look at
 * rather than guessing.
 *
 * Production had no seeds when the conversion was written (2026-10-22), so this is now the check
 * that nothing writes milliseconds again.
 */
class TimeUnitsReportCommand extends Command
{
    /** Seconds per 100 m: what a club seed time can plausibly be. */
    public const FASTEST_PACE = 45;
    public const SLOWEST_PACE = 350;

    public const CENTISECONDS = 'centiseconds';
    public const MILLISECONDS = 'milliseconds';
    public const UNKNOWN      = 'unknown';

    public static function defaultName(): string
    {
        return 'time_units_report';
    }

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->setDescription(
            'Report the unit of every stored seed time and record, before they are all converted to '
            . 'centiseconds. Writes nothing.',
        );
    }

    /**
     * Which unit a stored value must be in, for a swim of this many metres.
     */
    public static function classify(int $value, float $metres): string
    {
        if ($value <= 0 || $metres <= 0) {
            return self::UNKNOWN;
        }
        $per100 = 100 / $metres;
        $asCentiseconds = $value / 100 * $per100;
        $asMilliseconds = $value / 1000 * $per100;

        return match (true) {
            self::plausible($asCentiseconds) => self::CENTISECONDS,
            self::plausible($asMilliseconds) => self::MILLISECONDS,
            default => self::UNKNOWN,
        };
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $io->out('<info>meet_registration_events.seed_time</info> — mixed units, judged row by row');
        $rows = $this->seeds();
        $counts = [self::CENTISECONDS => 0, self::MILLISECONDS => 0, self::UNKNOWN => 0];
        $unknown = [];

        foreach ($rows as $row) {
            $unit = self::classify((int)$row['seed_time'], (float)$row['metres']);
            $counts[$unit]++;
            $line = sprintf(
                '  #%d  meet %d  %sm  stored %d  → as centiseconds %s, as milliseconds %s  [%s]',
                $row['id'],
                $row['meet_id'],
                rtrim(rtrim(number_format((float)$row['metres'], 2, '.', ''), '0'), '.'),
                $row['seed_time'],
                SwimTime::format((int)$row['seed_time']),
                SwimTime::format(intdiv((int)$row['seed_time'], 10)),
                $unit,
            );
            if ($unit === self::UNKNOWN) {
                $unknown[] = $line;
            } else {
                $io->verbose($line);
            }
        }

        $io->out(sprintf(
            '  %d seed time(s): %d already in centiseconds, %d in milliseconds (to divide by 10), %d undecided.',
            count($rows),
            $counts[self::CENTISECONDS],
            $counts[self::MILLISECONDS],
            $counts[self::UNKNOWN],
        ));
        if ($unknown) {
            $io->out('');
            $io->warning('Neither reading is a plausible swim for these — check them by hand:');
            foreach ($unknown as $line) {
                $io->out($line);
            }
        }


        $io->out('');
        $io->out('<comment>Report only — nothing written.</comment>');

        return static::CODE_SUCCESS;
    }

    private static function plausible(float $secondsPer100): bool
    {
        return $secondsPer100 >= self::FASTEST_PACE && $secondsPer100 <= self::SLOWEST_PACE;
    }

    /**
     * Every seed time with the distance of its event — the custom distance where an event has one.
     *
     * @return list<array<string, mixed>>
     */
    private function seeds(): array
    {
        $query = $this->fetchTable('MeetRegistrationEvents')->unhydratedFind();

        return $query
            ->select([
                'id'        => 'MeetRegistrationEvents.id',
                'seed_time' => 'MeetRegistrationEvents.seed_time',
                'meet_id'   => 'MeetSessions.meet_id',
                'metres'    => $query->func()->coalesce([
                    'SwimEvents.custom_distance_in_metres' => 'identifier',
                    'SwimEventDefinitions.distance' => 'identifier',
                ]),
            ])
            ->innerJoinWith('MeetSessionEvents.MeetSessions')
            ->innerJoinWith('MeetSessionEvents.SwimEvents.SwimEventDefinitions')
            ->where(['MeetRegistrationEvents.seed_time IS NOT' => null])
            ->orderBy(['MeetRegistrationEvents.id' => 'ASC'])
            ->all()
            ->toList();
    }
}
