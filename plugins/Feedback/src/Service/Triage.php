<?php
declare(strict_types=1);

namespace Feedback\Service;

use Cake\ORM\Locator\LocatorAwareTrait;
use Feedback\Model\Entity\FeedbackReport;
use Feedback\Model\Table\FeedbackReportsTable;

/**
 * The one place a report changes.
 *
 * ## Why this is not in the controller any more
 *
 * `TriageController::answer()` answers one report and `::release()` closes out a whole deployment,
 * and each carried its own copy of the same four steps: check the status is one we know, refuse a
 * closing status with no sentence, write the change, write the trail. The copies had already
 * parted company — `answer()` knows about `decline_reason`, priority and publishing, `release()`
 * knows only about status — so a bulk release left a subtly different trail behind than releasing
 * the same report by hand.
 *
 * Status transitions are exactly the rule that must not have two spellings. A second copy is not
 * wrong on the day it is written; it is wrong the first time somebody adds a status to one list.
 * The list of statuses that need a reason used to be spelled inline in `answer()` and now lives on
 * the table beside the others, so the page and the rule read the same thing.
 *
 * ## What it refuses, and why those are not exceptions
 *
 * Four of the six outcomes are refusals a person can act on — an unknown status, an unknown decline
 * reason, a close with no reason, a change that was not a change. The caller renders them; see TriageOutcome.
 */
class Triage
{
    use LocatorAwareTrait;

    /**
     * The fields a caller may ask to change.
     *
     * Named rather than taken wholesale: everything else on a report is either the reporter's own
     * words, which triage does not rewrite, or capture data, which is evidence.
     */
    public const FIELDS = ['status', 'priority', 'decline_reason', 'public_title', 'is_public', 'resolution'];

    /**
     * Apply a set of changes, write the trail, and tell the reporter.
     *
     * Only keys actually present in `$changes` are considered, so a caller that knows about one
     * field cannot blank the rest by omission.
     *
     * @param \Feedback\Model\Entity\FeedbackReport $report The report to change.
     * @param array<string, mixed> $changes Any of self::FIELDS, and `release_version` alongside a
     *   change to released.
     * @param string $note The sentence that goes with it. Required by closing statuses.
     * @param bool $internal True to keep the note from the reporter.
     * @param string|null $actor Who is doing this, for the trail.
     * @return \Feedback\Service\TriageOutcome
     */
    public function apply(
        FeedbackReport $report,
        array $changes,
        string $note = '',
        bool $internal = false,
        ?string $actor = null,
    ): TriageOutcome {
        $note = trim($note);
        $events = [];

        // Asked before anything is changed, and whatever the status: a reason that is not on the list
        // is the caller's mistake, and the database would refuse a long one with a 500 (FB-0052).
        $reason = (string)($changes['decline_reason'] ?? '');
        if ($reason !== '' && !in_array($reason, FeedbackReportsTable::DECLINE_REASONS, true)) {
            return new TriageOutcome(TriageOutcome::UNKNOWN_DECLINE_REASON, __d(
                'feedback',
                'That is not a decline reason this tool knows. Use one of: {0}.',
                implode(', ', FeedbackReportsTable::DECLINE_REASONS),
            ));
        }

        if (array_key_exists('status', $changes)) {
            $status = (string)$changes['status'];

            if ($status !== '' && $status !== $report->status) {
                if (!in_array($status, FeedbackReportsTable::STATUSES, true)) {
                    return new TriageOutcome(
                        TriageOutcome::UNKNOWN_STATUS,
                        __d('feedback', 'That is not a status this tool knows.'),
                    );
                }

                if (self::needsReason($status) && $note === '') {
                    return new TriageOutcome(TriageOutcome::NEEDS_REASON, self::reasonRequired());
                }

                $events[] = ['event_type' => 'status', 'from_value' => $report->status, 'to_value' => $status];
                $report->status = $status;

                // Which version carried a release, when the caller says (the API's `version`).
                $version = mb_substr(trim((string)($changes['release_version'] ?? '')), 0, 50);
                if ($status === 'released' && $version !== '') {
                    $events[] = ['event_type' => 'version', 'to_value' => $version];
                }

                // A report that is no longer declined has no decline reason. Left behind it would
                // show on the report's own page as a justification for a status it no longer holds,
                // which reads as the application contradicting itself.
                // A good one sent with another status is left out, not refused: the triage form posts
                // the field with every save.
                $report->decline_reason = $status === 'declined' && $reason !== '' ? $reason : null;
            }
        }

        if (array_key_exists('priority', $changes)) {
            $priority = (string)$changes['priority'];
            if ($priority !== '' && $priority !== (string)$report->priority) {
                $events[] = ['event_type' => 'priority', 'from_value' => $report->priority, 'to_value' => $priority];
                $report->priority = $priority;
            }
        }

        if (array_key_exists('public_title', $changes)) {
            $publicTitle = trim((string)$changes['public_title']);
            if ($publicTitle !== (string)($report->public_title ?? '')) {
                $events[] = [
                    'event_type' => 'publish',
                    'to_value' => $publicTitle === '' ? 'original title' : 'retitled',
                ];
                $report->public_title = $publicTitle === '' ? null : $publicTitle;
            }
        }

        if (array_key_exists('is_public', $changes)) {
            $isPublic = (bool)$changes['is_public'];
            if ($isPublic !== (bool)$report->is_public) {
                $events[] = ['event_type' => 'publish', 'to_value' => $isPublic ? 'listed' : 'withheld'];
                $report->is_public = $isPublic;
            }
        }

        if (array_key_exists('resolution', $changes)) {
            $resolution = trim((string)$changes['resolution']);
            if ($resolution !== (string)($report->resolution ?? '')) {
                // No from/to: a resolution is a paragraph, and a trail column holding half of one
                // is worse than a trail that says the paragraph changed and points at the report.
                $events[] = ['event_type' => 'resolution'];
                $report->resolution = $resolution === '' ? null : $resolution;
            }
        }

        // A note on its own is a reply to the reporter, which is a legitimate thing to do with no
        // other change attached.
        if ($note !== '' && !$events) {
            $events[] = ['event_type' => 'note'];
        }

        if (!$events) {
            return new TriageOutcome(TriageOutcome::UNCHANGED, __d('feedback', 'Nothing changed.'));
        }

        $reports = $this->fetchTable('Feedback.FeedbackReports');
        if (!$reports->save($report)) {
            return new TriageOutcome(
                TriageOutcome::SAVE_FAILED,
                __d('feedback', 'That change could not be saved.'),
            );
        }

        $this->record($report, $events, $note, $internal, $actor);

        return new TriageOutcome(
            TriageOutcome::APPLIED,
            null,
            array_map(static fn(array $e): string => (string)$e['event_type'], $events),
        );
    }

    /** Statuses nobody may set without saying why. */
    public static function needsReason(string $status): bool
    {
        return in_array($status, FeedbackReportsTable::NEEDS_REASON_STATUSES, true);
    }

    /** The refusal, in the words the person setting the status will read. */
    public static function reasonRequired(): string
    {
        return __d('feedback', 'Say why. This is the answer the person who reported it will read.');
    }

    /**
     * Write the trail, then tell whoever is waiting.
     *
     * @param \Feedback\Model\Entity\FeedbackReport $report The report that changed.
     * @param list<array<string, mixed>> $events What changed about it.
     * @param string $note The sentence, or an empty string.
     * @param bool $internal True to keep the note from the reporter.
     * @param string|null $actor Who did it.
     * @return void
     */
    private function record(
        FeedbackReport $report,
        array $events,
        string $note,
        bool $internal,
        ?string $actor,
    ): void {
        $eventsTable = $this->fetchTable('Feedback.FeedbackReportEvents');
        foreach ($events as $index => $event) {
            $eventsTable->saveOrFail($eventsTable->newEntity($event + [
                'report_id' => $report->id,
                // The note rides on the first event rather than being repeated on each: three
                // events carrying the same sentence reads as three separate remarks.
                'note' => $index === 0 && $note !== '' ? $note : null,
                'is_visible_to_reporter' => !$internal,
                'created_by' => $actor,
            ]));
        }

        // The call sites for email, which does nothing until a mailer exists. They are here rather
        // than added later because these are the moments worth telling somebody about, and finding
        // them again afterwards is the expensive part.
        foreach ($events as $event) {
            if ($event['event_type'] === 'status') {
                Notifier::statusChanged(
                    $report,
                    (string)$event['from_value'],
                    (string)$event['to_value'],
                    $note ?: null,
                );
            } elseif ($event['event_type'] === 'note' && $note !== '') {
                Notifier::noteAdded($report, $note);
            }
        }
    }
}
