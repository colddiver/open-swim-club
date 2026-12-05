<?php
declare(strict_types=1);

namespace Feedback\Model\Entity;

use Cake\ORM\Entity;

/**
 * FeedbackReportOccurrence Entity
 *
 * @property int $id
 * @property int $report_id
 * @property string|null $user_id
 * @property string|null $user_roles
 * @property string|null $page_url
 * @property string|null $request_method
 * @property string|null $referer
 * @property \Cake\I18n\DateTime|null $occurred_at
 * @property \Cake\I18n\DateTime|null $created
 * @property \Feedback\Model\Entity\FeedbackReport $feedback_report
 */
class FeedbackReportOccurrence extends Entity
{
    // What a recorded occurrence carries (audit finding F14). The live capture path writes these
    // through raw SQL, not the ORM, so nothing mass-assigns them today; the explicit list is here
    // so it stays that way if a future path does go through an entity. No wildcard.
    protected array $_accessible = [
        'report_id' => true,
        'user_id' => true,
        'user_roles' => true,
        'page_url' => true,
        'request_method' => true,
        'referer' => true,
        'occurred_at' => true,
    ];
}
