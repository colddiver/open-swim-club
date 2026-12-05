<?php
declare(strict_types=1);

namespace Feedback\Service;

use Cake\Database\Connection;
use Cake\Datasource\EntityInterface;
use Cake\Http\Client;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use Throwable;

/**
 * A report has just been filed — say so, now, and never at the filer's expense.
 *
 * This is the moment the chat hears about a report: {@see \Feedback\Controller\ReportsController}
 * calls it after the save, {@see \Feedback\Error\CrashCapture} after the insert.
 * `bin/cake feedback notify` is the catch-up for whatever this could not deliver, not the other way
 * round.
 *
 * ## Nothing here may cost anybody their report
 *
 * The report is already saved when this runs. Whatever happens next — a relay that has stopped
 * answering, a token somebody rotated, a DNS failure, a `TypeError` in this file — is not the
 * reporter's problem and must not become their error page. So the whole body is wrapped, every
 * outcome is a `bool` and a log line, and the send is given a **short** timeout: four seconds is
 * already long to add to a page, and Telegram answers in a fraction of that when it answers at all.
 *
 * `CrashCapture` is the harder half of that promise, because there the request is *already*
 * failing: an exception thrown here would be an exception raised while handling an exception, which
 * renders as a white screen rather than as the error page the user was about to get. It passes its
 * own connection for the same reason it writes through one — the default connection may be holding
 * a transaction that is about to be rolled back, and a stamp written into it would be written and
 * then silently discarded, leaving the row to be announced a second time by the catch-up run.
 *
 * ## `notified_at` is still the record
 *
 * Stamped on a send that worked, left alone on one that did not. Everything the column bought
 * before it had an inline caller it still buys: nothing is sent twice however many paths lead here,
 * a failed send is retried by simply running the command again, and with Telegram switched off the
 * rows are stamped unsent so that turning it on later announces what happens next rather than the
 * whole archive.
 */
class ReportAnnouncer
{
    /**
     * Seconds to wait on Telegram from inside a request.
     *
     * Deliberately shorter than the command's, and deliberately not configurable: the command has
     * a terminal to itself and can afford to wait, while this one is standing between somebody and
     * the page that tells them their report number.
     */
    public const TIMEOUT = 4;

    /**
     * Announce one report. True when Telegram accepted it.
     *
     * @param \Cake\Datasource\EntityInterface $report The report as it was just saved — it needs an
     *   `id`, and everything {@see \Feedback\Service\TelegramNotifier::message()} reads.
     * @param \Cake\Database\Connection|null $connection Write the stamp through this connection
     *   rather than through the ORM. For `CrashCapture`, whose own connection is the only one it
     *   knows is safe to write on.
     */
    public static function announce(EntityInterface $report, ?Connection $connection = null): bool
    {
        try {
            $id = (int)$report->get('id');
            if ($id <= 0 || $report->get('notified_at') !== null) {
                // No row to stamp, or somebody has already been told. Either way there is nothing
                // to do, and doing it anyway would mean a second message for one report.
                return false;
            }

            if (!TelegramNotifier::enabled()) {
                self::claim($id, $connection);

                return false;
            }

            /*
             * Stamp first, send second.
             *
             * The catch-up command cannot tell a report whose send failed from one whose send is
             * still in flight — both are `notified_at IS NULL` — so a run that starts while this
             * request is waiting on Telegram would announce the same report a second time. Taking
             * the stamp before sending closes that: whoever writes it owns the send, and the other
             * finds the row already spoken for.
             *
             * The cost is the opposite failure: a process killed between here and the response
             * leaves a report stamped and unannounced. In a chat two people read, a message that
             * never arrives is a smaller fault than the same message twice.
             */
            if (!self::claim($id, $connection)) {
                return false;
            }

            $notifier = new TelegramNotifier(new Client(['timeout' => self::TIMEOUT]));
            if (!$notifier->send($report)) {
                // Put it back in the outbox: `bin/cake feedback notify` is exactly the retry, and
                // the notifier has already written why to the log.
                self::release($id, $connection);

                return false;
            }

            self::recordEvent($id, $connection);

            return true;
        } catch (Throwable $e) {
            // No 'scope' key: both log engines are configured `scopes => null`, which means
            // unscoped only, and a scoped message is discarded without a word.
            Log::error(
                '[Feedback] The report was saved; announcing it in the chat failed: ' . $e->getMessage(),
                ['exception' => $e],
            );

            return false;
        }
    }

    /**
     * Take the report: stamp it, but only if nobody else has.
     *
     * True when this caller now owns the send. False means the row was already stamped — announced
     * a moment ago, announced months ago, or being announced right now by somebody else — and the
     * only correct thing to do with it is nothing.
     *
     * `updateAll()` rather than `save()`, and it matters: the Timestamp behaviour would move
     * `modified`, which is what `findBoard()` sorts the shared board by — so every report would
     * jump to the top of the board at the moment it was announced, as though somebody had worked on
     * it. Sending a notification is not a change to the report.
     *
     * The value is a **UTC string built here** rather than a `Cake\I18n\DateTime` left to the
     * driver. `notified_at` is an instant (see the host's `$instantColumns`), and the raw path
     * below binds without a type map: a `DateTime` would go in as `__toString()` gives it, which is
     * *locale* formatted. MariaDB refused '9/12/26, 4:27 PM' once already and 1,656 crash reports
     * went to a log file instead of the board.
     */
    public static function claim(int $id, ?Connection $connection = null): bool
    {
        $now = (new DateTime())->setTimezone('UTC')->format('Y-m-d H:i:s');

        if ($connection !== null) {
            $statement = $connection->updateQuery()
                ->update('feedback_reports')
                ->set(['notified_at' => $now], ['notified_at' => 'string'])
                ->where(['id' => $id, 'notified_at IS' => null], ['id' => 'integer'])
                ->execute();

            return $statement->rowCount() > 0;
        }

        return TableRegistry::getTableLocator()->get('Feedback.FeedbackReports')
            ->updateAll(['notified_at' => $now], ['id' => $id, 'notified_at IS' => null]) > 0;
    }

    /**
     * Put it back in the outbox.
     *
     * The other half of claiming it: a send that failed after the stamp was taken has to look
     * exactly like one that was never tried, or the catch-up run will pass it over for good.
     */
    public static function release(int $id, ?Connection $connection = null): void
    {
        if ($connection !== null) {
            $connection->updateQuery()
                ->update('feedback_reports')
                ->set(['notified_at' => null])
                ->where(['id' => $id], ['id' => 'integer'])
                ->execute();

            return;
        }

        TableRegistry::getTableLocator()->get('Feedback.FeedbackReports')
            ->updateAll(['notified_at' => null], ['id' => $id]);
    }

    /**
     * Put the send on the report's own timeline.
     *
     * `event_type` is a free string with no constraint on it, so this needs no schema change and
     * shows up in triage beside the status changes — which is where somebody asking "did anyone
     * hear about this" will look. Internal: the reporter has no interest in our chat arrangements.
     *
     * The note is **not** translated, and that is the point. A stored note is frozen in whichever
     * locale the request that wrote it happened to be in, so translating a machine-written one
     * means the timeline reads half in French and half in English depending on who tripped over
     * the bug. The reporter's own words are worth that; a line of bookkeeping is not.
     */
    public static function recordEvent(int $id, ?Connection $connection = null): void
    {
        $note = 'Announced in the team chat.';

        if ($connection !== null) {
            // Types stated, for the same reason as the stamp above: this path has no table behind
            // it to supply them.
            $connection->insertQuery()
                ->insert(
                    ['report_id', 'event_type', 'note', 'is_visible_to_reporter', 'created'],
                    [
                        'report_id' => 'integer',
                        'event_type' => 'string',
                        'note' => 'string',
                        'is_visible_to_reporter' => 'boolean',
                        'created' => 'string',
                    ],
                )
                ->into('feedback_report_events')
                ->values([
                    'report_id' => $id,
                    'event_type' => 'telegram_notified',
                    'note' => $note,
                    'is_visible_to_reporter' => false,
                    'created' => (new DateTime())->setTimezone('UTC')->format('Y-m-d H:i:s'),
                ])
                ->execute();

            return;
        }

        $events = TableRegistry::getTableLocator()->get('Feedback.FeedbackReportEvents');
        $events->save($events->newEntity([
            'report_id' => $id,
            'event_type' => 'telegram_notified',
            'note' => $note,
            'is_visible_to_reporter' => false,
        ]));
    }
}
