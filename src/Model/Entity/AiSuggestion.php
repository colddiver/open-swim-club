<?php
declare(strict_types=1);

namespace App\Model\Entity;

/**
 * AiSuggestion Entity: something a model found, and what a person did with it.
 *
 * @property int $id
 * @property string $task
 * @property string $subject_source
 * @property int|null $subject_id
 * @property string|null $kind
 * @property array<string, mixed> $payload
 * @property string $status
 * @property string|null $reason
 * @property int|null $club_event_id
 * @property int|null $season_practice_id
 * @property int|null $ai_run_id
 * @property string|null $decided_by
 * @property \Cake\I18n\DateTime|null $decided_at
 * @property \Cake\I18n\DateTime|null $created
 *
 * @property \App\Model\Entity\ClubEvent $club_event
 * @property \App\Model\Entity\SeasonPractice $season_practice
 * @property \App\Model\Entity\EmailLog $email_log
 * @property \App\Model\Entity\AiRun $ai_run
 * @property \App\Model\Entity\User $decider
 */
class AiSuggestion extends AppEntity
{
    /**
     * Written only by code that names every field it sets (App\Service\Email\CampaignCheck).
     *
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'task' => true,
        'subject_source' => true,
        'subject_id' => true,
        'kind' => true,
        'payload' => true,
        'status' => true,
        'reason' => true,
        'club_event_id' => true,
        'season_practice_id' => true,
        'ai_run_id' => true,
        'decided_by' => true,
        'decided_at' => true,
    ];
}
