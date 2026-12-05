<?php
declare(strict_types=1);

namespace Feedback\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\I18n\DateTime;
use Cake\ORM\TableRegistry;
use Feedback\Model\Table\FeedbackReportsTable;
use Feedback\Service\ScreenshotStore;

/**
 * Retention.
 *
 * Three clocks, shortest first, because the parts age differently. A screenshot has served its
 * purpose once the bug is fixed and is the part of the record most likely to hold something nobody
 * meant to keep. The fortieth occurrence of a resolved crash has no evidentiary value. The report
 * itself is the institutional memory and outlives both.
 *
 *     bin/cake feedback purge --dry-run
 *     bin/cake feedback purge --force
 *
 * **Nothing is deleted without `--force`.** A retention command that runs destructively by default
 * is one somebody eventually runs by accident while reading its help.
 */
class FeedbackPurgeCommand extends Command
{
    public static function defaultName(): string
    {
        return 'feedback purge';
    }

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Delete old screenshots, occurrences and closed reports.')
            ->addOption('force', ['boolean' => true, 'help' => 'Actually delete. Without it, nothing is removed.'])
            ->addOption('screenshots-months', [
                'default' => '6',
                'help' => 'Screenshot age, in months, after a report closes.',
            ])
            ->addOption('occurrences-months', ['default' => '12', 'help' => 'Occurrence age in months.'])
            ->addOption('reports-months', ['default' => '18', 'help' => 'Closed report age in months.']);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $force = (bool)$args->getOption('force');
        $reports = TableRegistry::getTableLocator()->get('Feedback.FeedbackReports');
        $shots = TableRegistry::getTableLocator()->get('Feedback.FeedbackScreenshots');
        $occurrences = TableRegistry::getTableLocator()->get('Feedback.FeedbackReportOccurrences');

        $closed = FeedbackReportsTable::CLOSED_STATUSES;
        // DateTimes, so each binds in the zone of the column it meets: `modified` and `occurred_at`
        // are UTC instants, and a date() string in club time was compared with them as it stood.
        $before = fn(string $option): DateTime => DateTime::now()->subMonths((int)$args->getOption($option));

        // Screenshots on reports that closed long enough ago.
        $oldShots = $shots->find()
            ->innerJoinWith('FeedbackReports', fn($q) => $q->where([
                'FeedbackReports.status IN' => $closed,
                'FeedbackReports.modified <' => $before('screenshots-months'),
            ]))
            ->all()
            ->toList();

        $io->out(sprintf('Screenshots to remove: %d', count($oldShots)));
        if ($force) {
            foreach ($oldShots as $shot) {
                // The file first: a row without its file is a broken thumbnail, a file without its
                // row is an orphan nothing will ever clean up.
                ScreenshotStore::delete((string)$shot->filename);
                $shots->delete($shot);
            }
        }

        $oldOccurrences = $occurrences->find()
            ->where(['occurred_at <' => $before('occurrences-months')])
            ->all()
            ->toList();

        $io->out(sprintf('Occurrences to remove: %d', count($oldOccurrences)));
        if ($force) {
            foreach ($oldOccurrences as $occurrence) {
                $occurrences->delete($occurrence);
            }
        }

        // Only closed reports, ever. An open one is open however old it is — and an eighteen-month-old
        // report nobody has answered is a fact about the team, not rubbish to sweep up.
        // With their screenshots: the rows go with the report, and without `contain` their files did not.
        $oldReports = $reports->find()
            ->contain(['FeedbackScreenshots'])
            ->where([
                'status IN' => $closed,
                'modified <' => $before('reports-months'),
            ])
            ->all()
            ->toList();

        $io->out(sprintf('Closed reports to remove: %d', count($oldReports)));
        if ($force) {
            foreach ($oldReports as $report) {
                foreach ($report->feedback_screenshots ?? [] as $shot) {
                    ScreenshotStore::delete((string)$shot->filename);
                }
                $reports->delete($report);
            }
        }

        if (!$force) {
            $io->out('');
            $io->warning('Nothing was deleted. Re-run with --force to apply.');
        } else {
            $io->success('Purge complete.');
        }

        return self::CODE_SUCCESS;
    }
}
