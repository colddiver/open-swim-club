<?php
declare(strict_types=1);

namespace Feedback\Service;

/**
 * What happens when an automatic report's fingerprint is seen again -- decided in one place.
 *
 * Two paths write automatic reports: `Error\CrashCapture`, live, on the connection, inside
 * exception handling; and `Command\FeedbackIngestCommand`, later, through the Tables, replaying what
 * the capture had to log instead. They cannot share their I/O -- the reasons the capture avoids the
 * Table layer are the whole of its design, and none of them apply to a CLI replay -- but they must
 * share their rules. They used not to: the replay folded every line into the newest report whatever
 * its status, so a fix that came undone during an outage was counted onto the closed report instead
 * of reopened, and `affected_users` never moved.
 *
 * So the decisions live here, with no I/O at all, and each path asks.
 */
final class AutoReportRules
{
    /** No report has this fingerprint yet: open one. */
    public const OPEN = 'open';

    /** An open report has it: one more occurrence. */
    public const FOLD = 'fold';

    /** A closed report has it: a new report, linked to the old one. */
    public const REGRESSION = 'regression';

    /** An observation somebody declined: that was the answer, so nothing is recorded. */
    public const SILENCED = 'silenced';

    /**
     * Classes that report something the application *does* rather than a failure.
     *
     * Declining one is an answer -- "that is how it should be" -- so it silences the observation
     * instead of reopening it as a regression the next time it is seen. Resolving one still does
     * reopen it: the fix came undone.
     */
    public const OBSERVATIONS = [Classifier::LONG_LIST];

    /**
     * Statuses after which a new sighting is a regression rather than an occurrence: a fix that
     * came undone is the most interesting thing that could have happened, and folding it into a
     * closed row would hide it.
     */
    public const CLOSED = ['resolved', 'released', 'declined', 'duplicate', 'cannot_reproduce'];

    /** One occurrence per report per user within this much of the last one. */
    public const OCCURRENCE_WINDOW = '-1 minute';

    /**
     * Every column an automatic report is written with, and its type -- the shape of a row
     * CrashCapture writes or logs, and so the shape of a capture-log line.
     *
     * @var array<string, string>
     */
    public const REPORT_COLUMNS = [
        'kind' => 'string',
        'source' => 'string',
        'auto_class' => 'string',
        'http_status' => 'integer',
        'status' => 'string',
        'title' => 'string',
        'summary' => 'string',
        'is_public' => 'boolean',
        'url_is_relevant' => 'boolean',
        'page_url' => 'string',
        'page_route' => 'string',
        'referer' => 'string',
        'locale' => 'string',
        'user_id' => 'string',
        'reporter_roles' => 'string',
        'user_agent' => 'string',
        'app_version' => 'string',
        'fingerprint' => 'string',
        'exception_class' => 'string',
        'exception_message' => 'string',
        'exception_file' => 'string',
        'exception_line' => 'integer',
        'stack_trace' => 'string',
        'occurrence_count' => 'integer',
        'affected_users' => 'integer',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'created' => 'datetime',
        'modified' => 'datetime',
        'duplicate_of_id' => 'integer',
    ];

    /**
     * The same, for an occurrence.
     *
     * @var array<string, string>
     */
    public const OCCURRENCE_COLUMNS = [
        'report_id' => 'integer',
        'user_id' => 'string',
        'user_roles' => 'string',
        'page_url' => 'string',
        'request_method' => 'string',
        'referer' => 'string',
        'occurred_at' => 'datetime',
        'created' => 'datetime',
    ];

    /**
     * What to do with a sighting, given the newest report with its fingerprint.
     *
     * @param string|null $existingStatus That report's status, or null when there is none.
     * @param string|null $class The sighting's `auto_class`.
     * @return string One of the constants above.
     */
    public static function decide(?string $existingStatus, ?string $class): string
    {
        if ($existingStatus === null) {
            return self::OPEN;
        }
        if (
            in_array($class, self::OBSERVATIONS, true)
            && in_array($existingStatus, ['declined', 'duplicate'], true)
        ) {
            return self::SILENCED;
        }

        return in_array($existingStatus, self::CLOSED, true) ? self::REGRESSION : self::FOLD;
    }

    /**
     * `affected_users` after one more occurrence. Only a user not already counted moves it, so it
     * stays "how many people" rather than becoming a second copy of `occurrence_count`.
     */
    public static function affectedUsers(int $current, bool $userSeenBefore): int
    {
        return $current + ($userSeenBefore ? 0 : 1);
    }

    /** The title a regression is opened with. */
    public static function regressionTitle(string $title): string
    {
        return '[' . __d('feedback', 'regression') . '] ' . $title;
    }
}
