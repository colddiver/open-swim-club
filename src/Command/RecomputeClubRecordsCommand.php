<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * Re-derives which time entries count towards club records.
 *
 * The importer resolves this per entry as it writes, so this is for after the
 * answer changes: a club code added to or removed from the own-club list, or a
 * batch of entries whose club_code was corrected by hand. The admin screen for
 * own-club codes runs the same pass on save, so this is mainly for the CLI and for
 * checking with --dry-run before committing to a change.
 *
 *   bin/cake recompute_club_records            # apply
 *   bin/cake recompute_club_records --dry-run  # report what would change
 *
 * Entries with club_records_locked set are skipped — that flag exists so an admin
 * decision survives this command.
 */
class RecomputeClubRecordsCommand extends Command
{
    use LocatorAwareTrait;

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser->setDescription('Re-derive club-record eligibility from each entry\'s club code.');
        $parser->addOption('dry-run', [
            'boolean' => true,
            'help'    => 'Report the changes without writing them.',
        ]);

        return $parser;
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $dryRun   = (bool)$args->getOption('dry-run');
        $ownCodes = $this->fetchTable('SwimServiceClubs')->ownClubCodes();

        if (!$ownCodes) {
            $io->warning('No club code is flagged as our own, so every entry counts towards club records.');
            $io->out('Add one under Admin → Swim → Service Clubs, then run this again.');

            return static::CODE_SUCCESS;
        }
        $io->out(sprintf('Own club code(s): <info>%s</info>', implode(', ', $ownCodes)));

        $result = $this->fetchTable('SwimTimeEntries')->recomputeClubRecordEligibility($dryRun);

        $this->report($io, 'Counts towards club records', $result['eligible']);
        $this->report($io, 'Excluded — swum for another club', $result['excluded']);

        $total = $result['to_eligible'] + $result['to_excluded'];
        $io->out('');

        if ($total === 0) {
            $io->success('Every entry already carries the right flag.');
        } else {
            $io->out(sprintf(
                '%d entr%s %s: %d → counting, %d → excluded.',
                $total,
                $total === 1 ? 'y' : 'ies',
                $dryRun ? 'would change' : 'changed',
                $result['to_eligible'],
                $result['to_excluded']
            ));
            $dryRun
                ? $io->out('<comment>Dry run — nothing written.</comment>')
                : $io->success('Done.');
        }

        if ($result['locked'] > 0) {
            $io->out(sprintf(
                '<comment>%d entr%s skipped — eligibility set by hand.</comment>',
                $result['locked'],
                $result['locked'] === 1 ? 'y' : 'ies'
            ));
        }

        return static::CODE_SUCCESS;
    }

    /** @param array<string, int> $counts */
    private function report(ConsoleIo $io, string $heading, array $counts): void
    {
        $io->out('');
        $io->out($heading . ':');
        if (!$counts) {
            $io->out('  none');

            return;
        }
        arsort($counts);
        foreach ($counts as $code => $n) {
            $io->out(sprintf('  %-10s %d', $code, $n));
        }
    }
}
