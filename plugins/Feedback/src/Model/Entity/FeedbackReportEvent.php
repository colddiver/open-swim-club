<?php
declare(strict_types=1);

namespace Feedback\Model\Entity;

use Cake\ORM\Entity;

/**
 * FeedbackReportEvent Entity
 *
 * @property int $id
 * @property int $report_id
 * @property string $event_type
 * @property string|null $from_value
 * @property string|null $to_value
 * @property string|null $note
 * @property bool $is_visible_to_reporter
 * @property string|null $created_by
 * @property \Cake\I18n\DateTime|null $created
 * @property \Feedback\Model\Entity\FeedbackReport $feedback_report
 */
class FeedbackReportEvent extends Entity
{
    // The fields a triage action records on an event (audit finding F14); the id and created stamp
    // are the framework's. No wildcard, so nothing else can ride in on a save.
    protected array $_accessible = [
        'report_id' => true,
        'event_type' => true,
        'from_value' => true,
        'to_value' => true,
        'note' => true,
        'is_visible_to_reporter' => true,
        'created_by' => true,
    ];
}
