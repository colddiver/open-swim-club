<?php
declare(strict_types=1);

namespace Feedback\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\ORM\TableRegistry;
use Feedback\Service\ReportAnnouncer;
use Feedback\Service\TelegramNotifier;

/**
 * The catch-up: reports nobody has been told about yet.
 *
 *     bin/cake feedback notify [--limit 20]
 *
 * **This is the fallback, not the trigger.** A report announces itself the moment it is filed —
 * {@see \Feedback\Service\ReportAnnouncer}, called from the controller that saves it and from the
 * crash capture that writes one. What lands here is what that could not deliver: Telegram was
 * down, the token was wrong, the container had no route out. Run it after a relay comes back, from
 * whatever scheduler the deployment already has, or by hand.
 *
 * Three properties fall out of the column rather than out of code:
 *
 * - **Retry is "run again".** A send that failed leaves the row unstamped; the next run picks it up
 *   with everything else. There is no queue, no backoff table and nothing to drain.
 * - **Nothing is ever sent twice**, however many times this is run, and however it raced with the
 *   inline attempt that already tried — the stamp is the receipt, and it is checked in both places.
 * - **Turning Telegram on is not a flood.** With it off the rows are stamped anyway, unsent, so
 *   the day somebody sets the two environment variables the chat gets what happens next rather
 *   than the whole archive.
 *
 * The per-run cap is the other half of that: a morning spent with the relay unreachable produces a
 * steady trickle of messages when it comes back rather than two hundred at once.
 */
class FeedbackNotifyCommand extends Command
{
    /**
     * Reports per run.
     *
     * Telegram's own limit for one chat is about twenty messages a minute, so a full run is
     * already at the edge of what the API will take politely. A 429 stops the run anyway.
     */
    public const PER_RUN = 20;

    public static function defaultName(): string
    {
        return 'feedback notify';
    }

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Announce new feedback reports in the team chat.')
            ->addOption('limit', [
                'default' => (string)self::PER_RUN,
                'help' => 'How many reports to send in this run.',
            ]);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $limit = max((int)$args->getOption('limit'), 1);
        $reports = TableRegistry::getTableLocator()->get('Feedback.FeedbackReports');

        $pending = $reports->find()
            ->where(['FeedbackReports.notified_at IS' => null])
            // Oldest first, so a backlog drains in the order it happened.
            ->orderByAsc('FeedbackReports.id')
            ->limit($limit)
            ->all()
            ->toList();

        if (!$pending) {
            $io->out('<info>Nothing to notify.</info>');

            return self::CODE_SUCCESS;
        }

        if (!TelegramNotifier::enabled()) {
            foreach ($pending as $report) {
                ReportAnnouncer::claim((int)$report->get('id'));
            }
            $io->out(sprintf(
                '<info>Telegram is off</info> — %d report(s) marked as notified and not sent.',
                count($pending),
            ));

            return self::CODE_SUCCESS;
        }

        $notifier = new TelegramNotifier();
        $sent = $failed = 0;

        foreach ($pending as $report) {
            $id = (int)$report->get('id');

            // Stamp first, send second, put it back if the send failed — the same order the inline
            // announcement takes, and for the same reason: between the query above and this line,
            // a report can have been announced by the request that filed it.
            if (!ReportAnnouncer::claim($id)) {
                continue;
            }

            if ($notifier->send($report)) {
                ReportAnnouncer::recordEvent($id);
                $sent++;
                continue;
            }

            ReportAnnouncer::release($id);

            $wait = $notifier->retryAfter();
            if ($wait !== null) {
                // Stop rather than sleep: the rest are still in the outbox and the next run picks
                // up exactly where this one left off. Sitting in a sleep holds a process open for
                // no gain, and nothing here is urgent — every one of these rows is already a
                // second attempt.
                $io->warning(sprintf(
                    'Telegram asked for %d second(s) before the next message. Stopping; '
                        . 'the rest are still unnotified and the next run will take them.',
                    $wait,
                ));
                break;
            }

            // Back in the outbox, by the release above. The detail is in logs/cli-error.log,
            // written by the notifier itself; here it is a count, because a run that prints a
            // stack trace every time teaches people to stop reading it.
            $failed++;
        }

        $io->out(sprintf('<info>Sent</info> %d report(s); %d could not be sent.', $sent, $failed));

        return self::CODE_SUCCESS;
    }
}
