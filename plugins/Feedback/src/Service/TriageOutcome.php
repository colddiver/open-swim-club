<?php
declare(strict_types=1);

namespace Feedback\Service;

/**
 * What happened when a change was applied to a report.
 *
 * A plain value rather than an exception, because every one of these is an ordinary answer the
 * caller has to render: the triage form flashes it, the queue's inline select returns it as JSON,
 * and the API turns it into a status code. Exceptions would make the two refusals that are not
 * errors — "nothing changed" and "say why" — look like faults.
 */
class TriageOutcome
{
    /** The change was made and the trail written. */
    public const APPLIED = 'applied';

    /** Everything asked for was already true. Not a failure: a retry that arrives twice says this. */
    public const UNCHANGED = 'unchanged';

    /** A status this tool does not know. */
    public const UNKNOWN_STATUS = 'unknown_status';

    /** A decline reason that is not one of `FeedbackReportsTable::DECLINE_REASONS`. */
    public const UNKNOWN_DECLINE_REASON = 'unknown_decline_reason';

    /** A closing status with no sentence to go with it. */
    public const NEEDS_REASON = 'needs_reason';

    /** The report would not save. */
    public const SAVE_FAILED = 'save_failed';

    /**
     * @param string $code One of the constants above.
     * @param string|null $message Something to show a person, already translated.
     * @param list<string> $events The event types actually written, in order.
     */
    public function __construct(
        public readonly string $code,
        public readonly ?string $message = null,
        public readonly array $events = [],
    ) {
    }

    public function ok(): bool
    {
        return $this->code === self::APPLIED;
    }

    /**
     * Did this leave the report in the state the caller asked for?
     *
     * True for a change that was made *and* for one that did not need making. The difference
     * matters to a person watching a form; it does not matter to a caller that just wants the
     * report to say `released`, and treating a repeat as a failure is how a retried deployment
     * step turns a pipeline red for succeeding twice.
     */
    public function settled(): bool
    {
        return $this->code === self::APPLIED || $this->code === self::UNCHANGED;
    }
}
