<?php
declare(strict_types=1);

namespace App\Model\Entity;


/**
 * EmailLog Entity
 *
 * @property int $id
 * @property int|null $email_template_id
 * @property string|null $template_slug
 * @property string|null $recipient_group
 * @property string|null $recipient_filter
 * @property string $subject
 * @property string $body_html_sent
 * @property int $sent_to_count
 * @property \Cake\I18n\DateTime $sent_at
 * @property string|null $sent_by
 * @property string $status
 * @property string|null $error_message
 * @property \Cake\I18n\Date|null $period_start
 * @property \Cake\I18n\Date|null $period_end
 * @property \Cake\I18n\DateTime|null $created
 * @property \App\Model\Entity\EmailTemplate $email_template
 * @property \App\Model\Entity\User $sent_by_user
 * @property \App\Model\Entity\EmailLogClubEvent[] $email_log_club_events
 */
class EmailLog extends AppEntity
{
    protected array $_accessible = [
        'email_template_id' => true,
        'template_slug'     => true,
        'recipient_group'   => true,
        'recipient_filter'  => true,
        'subject'           => true,
        'body_html_sent'    => true,
        'sent_to_count'     => true,
        'sent_at'           => true,
        'sent_by'           => true,
        'status'            => true,
        'error_message'     => true,
        'period_start'      => true,
        'period_end'        => true,
    ];
}
