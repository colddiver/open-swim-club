<?php
declare(strict_types=1);

namespace Feedback\Model\Entity;

use Cake\ORM\Entity;
use Feedback\Model\Table\FeedbackReportsTable;

/**
 *
 * @property int $id
 * @property string $kind
 * @property string $source
 * @property string|null $auto_class
 * @property int|null $http_status
 * @property string $status
 * @property string|null $decline_reason
 * @property string|null $priority
 * @property string $title
 * @property string|null $public_title
 * @property bool $is_public
 * @property string|null $summary
 * @property string|null $expected
 * @property string|null $steps
 * @property string|null $current_text
 * @property string|null $suggested_text
 * @property string|null $benefit
 * @property string|null $page_url
 * @property string|null $page_route
 * @property string|null $page_title
 * @property string|null $referer
 * @property bool $url_is_relevant
 * @property string|null $locale
 * @property string|null $user_id
 * @property string|null $reporter_roles
 * @property string|null $user_agent
 * @property string|null $viewport
 * @property string|null $app_version
 * @property string|null $fingerprint
 * @property string|null $exception_class
 * @property string|null $exception_message
 * @property string|null $exception_file
 * @property int|null $exception_line
 * @property string|null $stack_trace
 * @property string|null $browser_log
 * @property int $occurrence_count
 * @property int $affected_users
 * @property \Cake\I18n\DateTime|null $first_seen_at
 * @property \Cake\I18n\DateTime|null $last_seen_at
 * @property string|null $assigned_to
 * @property string|null $resolution
 * @property int|null $duplicate_of_id
 * @property \Cake\I18n\DateTime|null $created
 * @property \Cake\I18n\DateTime|null $modified
 * @property string|null $created_by
 * @property string|null $modified_by
 * @property \Cake\I18n\DateTime|null $notified_at
 * @property \Feedback\Model\Entity\FeedbackReportOccurrence[] $feedback_report_occurrences
 * @property \Feedback\Model\Entity\FeedbackReportEvent[] $feedback_report_events
 * @property \Feedback\Model\Entity\FeedbackScreenshot[] $feedback_screenshots
 * @property \Feedback\Model\Entity\FeedbackReport $duplicate_of
 * @property-read string $reference
 * @property-read string $display_title
 * @property-read bool $is_closed
 */
class FeedbackReport extends Entity
{
    // Only what a reporter's form legitimately supplies is mass-assignable (audit finding F14).
    // Everything else -- the id, the timestamps, the crash-capture columns, the context observed
    // from the request, and everything triage moves (status, priority, public_title, is_public,
    // resolution, assignment) -- is set by the code that owns it, through direct assignment or raw
    // SQL, never from posted data. The wildcard is gone so a future controller cannot inherit a
    // hole the current one happens to close.
    protected array $_accessible = [
        'kind' => true,
        'status' => true,
        'title' => true,
        'summary' => true,
        'expected' => true,
        'steps' => true,
        'current_text' => true,
        'suggested_text' => true,
        'benefit' => true,
        'url_is_relevant' => true,
    ];

    protected array $_virtual = ['reference', 'display_title', 'is_closed'];

    /**
     * `FB-412`. What people quote to each other, so it is zero-padded to stay sortable in a list
     * and recognisable in a sentence.
     */
    protected function _getReference(): string
    {
        return 'FB-' . str_pad((string)($this->id ?? 0), 4, '0', STR_PAD_LEFT);
    }

    /**
     * What the board shows: triage's rewrite when there is one, otherwise the reporter's own words.
     *
     * The original always survives in `title` — the point of `public_title` is to publish the
     * substance of a sharp complaint without publishing the sting, not to edit what someone wrote.
     */
    protected function _getDisplayTitle(): string
    {
        $public = trim((string)($this->public_title ?? ''));

        return $public !== '' ? $public : (string)$this->title;
    }

    protected function _getIsClosed(): bool
    {
        return in_array($this->status, FeedbackReportsTable::CLOSED_STATUSES, true);
    }

    /** True when this row filed itself rather than a person filing it. */
    public function isAutomatic(): bool
    {
        return $this->source === 'auto';
    }
}
