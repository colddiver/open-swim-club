<?php
declare(strict_types=1);

namespace App\Model\Entity;


/**
 * A club event that a group email announced.
 *
 * @property int $id
 * @property int $email_log_id
 * @property int $club_event_id
 * @property \Cake\I18n\DateTime|null $created
 * @property \App\Model\Entity\EmailLog $email_log
 * @property \App\Model\Entity\ClubEvent $club_event
 */
class EmailLogClubEvent extends AppEntity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'email_log_id' => true,
        'club_event_id' => true,
    ];
}
