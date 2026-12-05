<?php
declare(strict_types=1);

namespace Feedback\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Datasource\EntityInterface;
use Cake\I18n\DateTime;
use DateTimeZone;
use Feedback\Service\AutoReportRules;
use Feedback\Service\Notifier;
use Feedback\Service\Roles;
use Throwable;

/**
 * Replays reports the capture could not write at the time.
 *
 * `CrashCapture` falls back to `logs/feedback-capture.log` when the database cannot take the write
 * — because the exception escaped a transaction that was about to be discarded, because the table
 * is not migrated yet, or because the database is the thing that broke. That last one is the case
 * that matters: an outage is exactly when you most want the record, and it is exactly when the
 * record cannot be stored.
 *
 *     bin/cake feedback ingest [--keep]
 *
 * Folds each line into an existing report by fingerprint, by the same rules as a live capture
 * (`Service\AutoReportRules`), so a replayed outage does not become a hundred separate reports of
 * one failure, and a fix that came undone during it is reopened rather than counted onto the
 * closed report. The file is truncated
 * afterwards unless `--keep` is given.
 */
class FeedbackIngestCommand extends Command
{
    /** The columns of a logged line that hold a time. */
    private const TIMES = ['first_seen_at', 'last_seen_at', 'occurred_at', 'created', 'modified'];

    public static function defaultName(): string
    {
        return 'feedback ingest';
    }

    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->setDescription('Replay crash reports that could not be written when they happened.')
            ->addOption('keep', [
                'boolean' => true,
                'help' => 'Leave the log in place instead of truncating it.',
            ])
            ->addOption('file', ['help' => 'Read somewhere other than logs/feedback-capture.log.']);
    }

    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $path = (string)($args->getOption('file') ?: LOGS . 'feedback-capture.log');

        if (!is_file($path)) {
            $io->out('<info>Nothing to ingest</info> — no capture log at ' . $path);

            return self::CODE_SUCCESS;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        if (!$lines) {
            $io->out('<info>Nothing to ingest</info> — the capture log is empty.');

            return self::CODE_SUCCESS;
        }

        $inserted = $folded = $skipped = 0;

        foreach ($lines as $number => $line) {
            $decoded = json_decode($line, true);
            if (!is_array($decoded) || !isset($decoded['report']['fingerprint'])) {
                // A truncated final line is the normal way this file ends when a process was killed
                // mid-write. Counted and stepped over rather than treated as a failure.
                $skipped++;
                continue;
            }

            try {
                $report = $this->normaliseTimes($decoded['report']);
                $occurrence = $this->normaliseTimes($decoded['occurrence'] ?? []);
                // The capture wrote these through Roles already; a file is still a file.
                if (array_key_exists('reporter_roles', $report)) {
                    $report['reporter_roles'] = Roles::normalise($report['reporter_roles']);
                }
                if (array_key_exists('user_roles', $occurrence)) {
                    $occurrence['user_roles'] = Roles::normalise($occurrence['user_roles']);
                }
                $result = $this->store($report, $occurrence);
                $result === 'inserted' ? $inserted++ : $folded++;
            } catch (Throwable $e) {
                $io->err(sprintf('<warning>line %d could not be stored:</warning> %s', $number + 1, $e->getMessage()));
                $skipped++;
            }
        }

        $io->out(sprintf(
            '<info>Ingested</info> %d new report(s), %d folded into existing ones, %d skipped.',
            $inserted,
            $folded,
            $skipped,
        ));

        if ($skipped > 0 && !$args->getOption('keep')) {
            // Truncating would throw away the lines that failed, which are the ones worth keeping.
            $io->out('<warning>Log kept</warning> because some lines could not be stored.');

            return self::CODE_SUCCESS;
        }

        if (!$args->getOption('keep')) {
            file_put_contents($path, '');
            $io->out('Capture log cleared.');
        }

        return self::CODE_SUCCESS;
    }

    /**
     * Turn every timestamp in a logged row back into a time.
     *
     * The log is JSON, and a Cake\I18n\DateTime serialises to ISO-8601 with an offset --
     * `2026-09-12T16:26:42-03:00`. Handed straight back to the driver that is an invalid datetime
     * and the row is refused, so the lines this command exists to rescue were exactly the lines it
     * could not store.
     *
     * What CrashCapture writes today is already UTC, as a string with no offset. So a string is
     * *read* as UTC too: parsed in PHP's default timezone -- the club's -- and then converted, every
     * replayed time moved by the club's offset. A string that carries its own offset still has it
     * honoured, since an explicit offset overrides the zone it is parsed in.
     *
     * The result is a UTC `DateTime` object, and it is *assigned* to the entity rather than
     * marshalled: marshalling moves a time into PHP's default timezone, and unless the host has
     * typed these columns as UTC (Open Swim Club does; the plugin cannot count on it) that is the same
     * mistake one step later. Assigned, it is written in its own zone, which is UTC.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function normaliseTimes(array $row): array
    {
        foreach (self::TIMES as $field) {
            $value = $row[$field] ?? null;
            if (!is_string($value) || $value === '') {
                continue;
            }
            try {
                $row[$field] = (new DateTime($value, new DateTimeZone('UTC')))->setTimezone('UTC');
            } catch (Throwable) {
                unset($row[$field]);
            }
        }

        return $row;
    }

    /**
     * Fold one logged line in, by the rules a live capture follows (AutoReportRules).
     *
     * Through the Tables rather than the connection: none of CrashCapture's reasons for avoiding
     * them -- exception handling, a request already failing, a database that may be what broke --
     * apply to a command somebody runs afterwards. The report and its occurrence are one
     * transaction, so a line that fails is not half-stored and can be replayed again.
     *
     * Two of the capture's limits are left out on purpose. The per-account and broken-link caps
     * bound a live flood against "the last hour" *now*; applied to a replay they would measure the
     * wrong hour. The per-minute occurrence limit is kept, measured from the line's own time,
     * because a request that retried through an outage logged every retry.
     *
     * Nothing is announced: a report this opens has no `notified_at`, which is exactly what
     * `bin/cake feedback notify` sends.
     *
     * @param array<string, mixed> $report
     * @param array<string, mixed> $occurrence
     * @return string `inserted` or `folded`.
     */
    private function store(array $report, array $occurrence): string
    {
        $reports = $this->fetchTable('Feedback.FeedbackReports');

        return $reports->getConnection()->transactional(function () use ($reports, $report, $occurrence): string {
            $at = $occurrence['occurred_at'] ?? $report['last_seen_at'] ?? DateTime::now('UTC');

            /** @var \Feedback\Model\Entity\FeedbackReport|null $existing */
            $existing = $reports->find()
                ->select(['id', 'status', 'occurrence_count', 'affected_users', 'modified'])
                ->where(['fingerprint' => (string)$report['fingerprint'], 'source' => 'auto'])
                ->orderBy(['id' => 'DESC'])
                ->first();

            $decision = AutoReportRules::decide(
                $existing?->status,
                isset($report['auto_class']) ? (string)$report['auto_class'] : null,
            );

            if ($decision === AutoReportRules::SILENCED) {
                return 'folded';
            }

            if ($existing !== null && $decision === AutoReportRules::FOLD) {
                $userId = $occurrence['user_id'] ?? null;
                if ($occurrence && $this->occurredWithinWindow($existing->id, $userId, $at)) {
                    return 'folded';
                }

                $existing->occurrence_count = $existing->occurrence_count + 1;
                $existing->affected_users = AutoReportRules::affectedUsers(
                    $existing->affected_users,
                    !$occurrence || $this->seenBefore($existing->id, $userId),
                );
                // A replayed line can be older than what the report has seen since, in which case
                // last seen stays where it is. Compared in SQL, so the stored value is never read
                // back through a type that might not know it is UTC (see normaliseTimes()).
                $seenLater = $reports->exists(['id' => $existing->id, 'last_seen_at >' => $at]);
                if (!$seenLater) {
                    $existing->last_seen_at = $at;
                    $existing->modified = $at;
                } else {
                    // Left as it was, rather than moved to now by the Timestamp behaviour: the
                    // report has not been seen any later than it already said. (Read and written
                    // back through the same type, so the round trip is exact.)
                    $existing->setDirty('modified', true);
                }
                $reports->saveOrFail($existing, ['validate' => false]);
                $this->addOccurrence($existing->id, $occurrence);

                return 'folded';
            }

            /*
             * A new report. The log line is machine-written, but it is still a file, so only the
             * columns an automatic report is written with are taken from it -- never `id`. The
             * reporter's form validation does not apply: an automatic report has no form.
             */
            $entity = $reports->newEntity(array_diff_key($report, array_flip(self::TIMES)), [
                'accessibleFields' => array_fill_keys(array_keys(AutoReportRules::REPORT_COLUMNS), true),
                'validate' => false,
            ]);
            $this->assignTimes($entity, $report);
            if ($existing !== null) {
                $entity->duplicate_of_id = $existing->id;
                $entity->title = AutoReportRules::regressionTitle((string)$entity->title);
            }
            $reports->saveOrFail($entity, ['validate' => false]);

            if ($existing !== null) {
                Notifier::regressionDetected($entity, $existing->id);
            }
            $this->addOccurrence($entity->id, $occurrence);

            return 'inserted';
        });
    }

    /** Whether this user already has an occurrence on this report within the window before `$at`. */
    private function occurredWithinWindow(int $reportId, ?string $userId, DateTime $at): bool
    {
        return $this->fetchTable('Feedback.FeedbackReportOccurrences')->exists([
            'report_id' => $reportId,
            'user_id IS' => $userId,
            'occurred_at >=' => $at->modify(AutoReportRules::OCCURRENCE_WINDOW),
            'occurred_at <=' => $at,
        ]);
    }

    private function seenBefore(int $reportId, ?string $userId): bool
    {
        return $this->fetchTable('Feedback.FeedbackReportOccurrences')->exists([
            'report_id' => $reportId,
            'user_id IS' => $userId,
        ]);
    }

    /**
     * @param array<string, mixed> $occurrence
     */
    private function addOccurrence(int $reportId, array $occurrence): void
    {
        if (!$occurrence) {
            return;
        }

        $occurrences = $this->fetchTable('Feedback.FeedbackReportOccurrences');
        // `created` is the line's own time, as the capture would have written it, rather than now.
        $entity = $occurrences->newEntity(
            ['report_id' => $reportId] + array_diff_key($occurrence, array_flip(self::TIMES)),
            ['accessibleFields' => array_fill_keys(array_keys(AutoReportRules::OCCURRENCE_COLUMNS), true)],
        );
        $this->assignTimes($entity, $occurrence);
        $occurrences->saveOrFail($entity);
    }

    /**
     * The line's UTC times, set on the entity as they are; see normaliseTimes() for why they are
     * not marshalled. Only columns the row is written with.
     *
     * @param array<string, mixed> $line
     */
    private function assignTimes(EntityInterface $entity, array $line): void
    {
        foreach (self::TIMES as $field) {
            if (($line[$field] ?? null) instanceof DateTime) {
                $entity->set($field, $line[$field]);
            }
        }
    }
}
